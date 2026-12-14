<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Internal\Negotiation;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Domain\Negotiation\NegotiationResult;
use Ucp\Sdk\Domain\Negotiation\VersionConstraint;
use Ucp\Sdk\Domain\Negotiation\VersionRequirements;
use Ucp\Sdk\Domain\Profile\BusinessProfile;
use Ucp\Sdk\Domain\Profile\PlatformProfile;
use Ucp\Sdk\Domain\Profile\ProfileEntity;
use Ucp\Sdk\Internal\Negotiation\DefaultCapabilityNegotiator;

#[CoversClass(DefaultCapabilityNegotiator::class)]
#[CoversClass(NegotiationResult::class)]
#[CoversClass(VersionRequirements::class)]
#[CoversClass(VersionConstraint::class)]
final class DefaultCapabilityNegotiatorTest extends TestCase
{
    private const CHECKOUT = 'dev.ucp.shopping.checkout';
    private const FULFILLMENT = 'dev.ucp.shopping.fulfillment';
    private const DISCOUNT = 'dev.ucp.shopping.discount';

    private DefaultCapabilityNegotiator $negotiator;

    protected function setUp(): void
    {
        $this->negotiator = new DefaultCapabilityNegotiator();
    }

    #[Test]
    public function aCapabilityBothSidesListAtTheSameVersionIsNegotiated(): void
    {
        $result = $this->negotiate([self::CHECKOUT => ['2026-08-25']], [self::CHECKOUT => ['2026-08-25']]);

        self::assertTrue($result->has(self::CHECKOUT));
        self::assertSame('2026-08-25', $result->capabilities[self::CHECKOUT]->version);
    }

    /**
     * @param list<string> $business
     * @param list<string> $platform
     */
    #[Test]
    #[DataProvider('versionsThatDoNotMeet')]
    public function aCapabilityWithoutAnExactSharedVersionIsExcluded(array $business, array $platform): void
    {
        self::assertTrue($this->negotiate([self::CHECKOUT => $business], [self::CHECKOUT => $platform])->isEmpty());
    }

    /**
     * @return iterable<string, array{list<string>, list<string>}>
     */
    public static function versionsThatDoNotMeet(): iterable
    {
        yield 'the platform is newer' => [['2026-04-08'], ['2026-08-25']];
        yield 'the platform is older' => [['2026-08-25'], ['2026-04-08']];
        yield 'the platform does not list it' => [['2026-08-25'], []];
    }

    #[Test]
    public function withSeveralSharedVersionsTheLatestWins(): void
    {
        $result = $this->negotiate([self::CHECKOUT => ['2026-04-08', '2026-08-25']], [self::CHECKOUT => ['2026-08-25', '2026-04-08']]);

        self::assertSame('2026-08-25', $result->capabilities[self::CHECKOUT]->version);
    }

    #[Test]
    public function anExtensionWhoseParentWasExcludedIsPruned(): void
    {
        $result = $this->negotiate(
            [self::CHECKOUT => ['2026-08-25'], self::FULFILLMENT => ['2026-08-25']],
            [self::CHECKOUT => ['2026-04-08'], self::FULFILLMENT => ['2026-08-25']],
            [self::FULFILLMENT => [self::CHECKOUT]],
        );

        self::assertTrue($result->isEmpty());
    }

    #[Test]
    public function pruningCascadesThroughAChainOfExtensions(): void
    {
        $result = $this->negotiate(
            [self::CHECKOUT => ['2026-08-25'], self::FULFILLMENT => ['2026-08-25'], self::DISCOUNT => ['2026-08-25']],
            [self::CHECKOUT => ['2026-04-08'], self::FULFILLMENT => ['2026-08-25'], self::DISCOUNT => ['2026-08-25']],
            [self::FULFILLMENT => [self::CHECKOUT], self::DISCOUNT => [self::FULFILLMENT]],
        );

        self::assertTrue($result->isEmpty());
    }

    #[Test]
    public function anExtensionStaysWhileAtLeastOneParentSurvives(): void
    {
        $result = $this->negotiate(
            [self::CHECKOUT => ['2026-08-25'], 'dev.ucp.shopping.catalog.search' => ['2026-08-25'], self::FULFILLMENT => ['2026-08-25']],
            [self::CHECKOUT => ['2026-08-25'], self::FULFILLMENT => ['2026-08-25']],
            [self::FULFILLMENT => [self::CHECKOUT, 'dev.ucp.shopping.catalog.search']],
        );

        self::assertTrue($result->has(self::FULFILLMENT));
    }

    #[Test]
    public function requiresVerifiesTheSelectedVersionsAndExcludesTheExtensionThatFails(): void
    {
        $result = $this->negotiate(
            [self::CHECKOUT => ['2026-08-25'], self::DISCOUNT => ['2026-08-25']],
            [self::CHECKOUT => ['2026-08-25'], self::DISCOUNT => ['2026-08-25']],
            [self::DISCOUNT => [self::CHECKOUT]],
            [self::DISCOUNT => new VersionRequirements(null, [self::CHECKOUT => new VersionConstraint('2026-09-01')])],
        );

        self::assertTrue($result->has(self::CHECKOUT));
        self::assertFalse($result->has(self::DISCOUNT));
    }

    #[Test]
    public function requiresThatIsMetKeepsTheExtension(): void
    {
        $result = $this->negotiate(
            [self::CHECKOUT => ['2026-08-25'], self::DISCOUNT => ['2026-08-25']],
            [self::CHECKOUT => ['2026-08-25'], self::DISCOUNT => ['2026-08-25']],
            [self::DISCOUNT => [self::CHECKOUT]],
            [self::DISCOUNT => new VersionRequirements(new VersionConstraint('2026-04-08', '2026-12-31'), [self::CHECKOUT => new VersionConstraint('2026-08-25', '2026-08-25')])],
        );

        self::assertTrue($result->has(self::DISCOUNT));
    }

    #[Test]
    public function aProtocolRequirementTheBusinessVersionMissesExcludesTheCapability(): void
    {
        $result = $this->negotiate(
            [self::CHECKOUT => ['2026-08-25']],
            [self::CHECKOUT => ['2026-08-25']],
            [],
            [self::CHECKOUT => new VersionRequirements(new VersionConstraint('2027-01-01'))],
        );

        self::assertTrue($result->isEmpty());
    }

    #[Test]
    public function aRequirementOnACapabilityThatIsNotSelectedExcludesTheExtension(): void
    {
        $result = $this->negotiate(
            [self::DISCOUNT => ['2026-08-25']],
            [self::DISCOUNT => ['2026-08-25']],
            [],
            [self::DISCOUNT => new VersionRequirements(null, [self::CHECKOUT => new VersionConstraint('2026-01-01')])],
        );

        self::assertTrue($result->isEmpty());
    }

    #[Test]
    public function theResponseNamesOnlyTheRootAndItsExtensionsWithTheirNegotiatedVersions(): void
    {
        $result = $this->negotiate(
            [self::CHECKOUT => ['2026-08-25'], self::FULFILLMENT => ['2026-08-25'], 'dev.ucp.shopping.order' => ['2026-08-25']],
            [self::CHECKOUT => ['2026-08-25'], self::FULFILLMENT => ['2026-08-25'], 'dev.ucp.shopping.order' => ['2026-08-25']],
            [self::FULFILLMENT => [self::CHECKOUT]],
        );

        self::assertSame(
            [self::CHECKOUT => [['version' => '2026-08-25']], self::FULFILLMENT => [['version' => '2026-08-25']]],
            $result->responseCapabilities(self::CHECKOUT),
        );
        self::assertCount(3, $result->responseCapabilities());
    }

    #[Test]
    public function paymentHandlersAreKeptWhenThePlatformListsTheSameVersion(): void
    {
        $business = new BusinessProfile('2026-08-25', [], [], ['com.example.pay' => [new ProfileEntity('com.example.pay', '2026-08-25', 'pay_1'), new ProfileEntity('com.example.pay', '2026-04-08', 'pay_old')], 'com.example.other' => [new ProfileEntity('com.example.other', '2026-08-25', 'o1')]]);
        $platform = new PlatformProfile('https://agent.example/p', '2026-08-25', [], [], ['com.example.pay' => [new ProfileEntity('com.example.pay', '2026-08-25')]]);

        $result = $this->negotiator->negotiate($business, $platform);

        self::assertSame(['com.example.pay'], array_keys($result->paymentHandlers));
        self::assertSame(['pay_1'], array_map(static fn (ProfileEntity $entity): ?string => $entity->id, $result->paymentHandlers['com.example.pay']));
    }

    #[Test]
    public function theResultRecordsTheBusinessProtocolVersion(): void
    {
        self::assertSame('2026-04-08', $this->negotiate([], [], [], [], '2026-04-08')->protocolVersion);
    }

    /**
     * @param array<string, list<string>>              $business     capability name to the versions it is listed at
     * @param array<string, list<string>>              $platform
     * @param array<string, list<string>>              $extends      extension name to its parents, on the business side
     * @param array<string, VersionRequirements>       $requirements
     */
    private function negotiate(array $business, array $platform, array $extends = [], array $requirements = [], string $version = '2026-08-25'): NegotiationResult
    {
        return $this->negotiator->negotiate(
            new BusinessProfile($version, [], $this->toRegistry($business, $extends)),
            new PlatformProfile('https://agent.example/profile', $version, [], $this->toRegistry($platform, [])),
            $requirements,
        );
    }

    /**
     * @param array<string, list<string>> $capabilities
     * @param array<string, list<string>> $extendsMap
     *
     * @return array<string, list<ProfileEntity>>
     */
    private function toRegistry(array $capabilities, array $extendsMap): array
    {
        $registry = [];

        foreach ($capabilities as $name => $versions) {
            foreach ($versions as $entryVersion) {
                $registry[$name][] = new ProfileEntity($name, $entryVersion, null, null, null, null, $extendsMap[$name] ?? []);
            }
        }

        return $registry;
    }
}
