<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Protocol\Version;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Domain\Capability\EarningBreakdown;
use Ucp\Sdk\Domain\Capability\EarningForecast;
use Ucp\Sdk\Domain\Capability\LoyaltyMembership;
use Ucp\Sdk\Domain\Capability\MembershipReward;
use Ucp\Sdk\Domain\Capability\MembershipTier;
use Ucp\Sdk\Domain\Capability\MembershipTierBenefit;
use Ucp\Sdk\Domain\Capability\RewardCurrency;
use Ucp\Sdk\Domain\Common\JsonObject;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Protocol\Version\Shared\AbstractLoyaltyCodec;
use Ucp\Sdk\Protocol\Version\V20260408\LoyaltyCodec as LoyaltyCodec20260408;
use Ucp\Sdk\Protocol\Version\V20260825\LoyaltyCodec as LoyaltyCodec20260825;
use Ucp\Sdk\Tests\Support\PinnedSchema;
use Ucp\Sdk\Tests\Support\WireJson;

#[CoversClass(AbstractLoyaltyCodec::class)]
#[CoversClass(LoyaltyCodec20260825::class)]
#[CoversClass(LoyaltyCodec20260408::class)]
final class LoyaltyCodecTest extends TestCase
{
    private const CLAIM = 'com.example.club';

    /**
     * @return iterable<string, array{AbstractLoyaltyCodec, string}>
     */
    public static function codecs(): iterable
    {
        yield '2026-08-25' => [new LoyaltyCodec20260825(), '2026-08-25'];
        yield '2026-04-08' => [new LoyaltyCodec20260408(), '2026-04-08'];
    }

    #[Test]
    public function eachCodecNamesItsOwnVersion(): void
    {
        self::assertSame(UcpProtocolVersion::V20260825, (new LoyaltyCodec20260825())->version());
        self::assertSame(UcpProtocolVersion::V20260408, (new LoyaltyCodec20260408())->version());
    }

    #[Test]
    #[DataProvider('codecs')]
    public function theLoyaltyMapValidatesAgainstThePinnedSchemaOfEveryVersion(AbstractLoyaltyCodec $codec, string $version): void
    {
        $body = $codec->attach(['products' => []], [self::CLAIM => $this->fullMembership(), 'com.example.partner' => new LoyaltyMembership('p1', 'Partner', true)]);

        self::assertSame([], PinnedSchema::violations($version, 'common/loyalty.json#/$defs/loyalty', json_encode($body['loyalty'], \JSON_THROW_ON_ERROR)));
        self::assertSame([], PinnedSchema::violations($version, 'common/loyalty.json#/$defs/dev.ucp.shopping.catalog.search', json_encode(['ucp' => ['version' => $version, 'status' => 'success'], ...$body], \JSON_THROW_ON_ERROR)));
    }

    #[Test]
    #[DataProvider('codecs')]
    public function theLoyaltySchemaRejectsAClaimThatIsNotAReverseDomainName(AbstractLoyaltyCodec $codec, string $version): void
    {
        // Negative control: proves the golden assertion above can fail.
        $violations = PinnedSchema::violations($version, 'common/loyalty.json#/$defs/loyalty', '{"NotReverseDomain":{"id":"m","name":"n","provisional":false}}');

        self::assertNotSame([], $violations);
    }

    #[Test]
    public function aKnownMembershipEncodesEveryOptionalMember(): void
    {
        $body = (new LoyaltyCodec20260825())->attach([], [self::CLAIM => $this->fullMembership()]);

        self::assertSame(
            [
                'id' => 'm1',
                'name' => 'Gold member',
                'provisional' => false,
                'display_id' => '1234',
                'tiers' => [['id' => 'gold', 'name' => 'Gold', 'benefits' => [['id' => 'ship', 'description' => 'Free shipping']]]],
                'rewards' => [[
                    'currency' => ['name' => 'Points', 'code' => 'PTS', 'decimal_places' => 2],
                    'earning_forecast' => ['amount' => 150, 'breakdown' => [
                        ['id' => 'base', 'amount' => 100, 'description' => 'Base points'],
                        ['id' => 'tier', 'amount' => 50, 'description' => 'Gold bonus', 'benefit_id' => 'ship'],
                    ]],
                ]],
            ],
            $this->membership($body),
        );
    }

    #[Test]
    public function aBareMembershipEncodesOnlyItsRequiredMembers(): void
    {
        $body = (new LoyaltyCodec20260825())->attach([], [self::CLAIM => new LoyaltyMembership('m1', 'Guest', true)]);

        self::assertSame(['id' => 'm1', 'name' => 'Guest', 'provisional' => true], $this->membership($body));
    }

    #[Test]
    public function aRewardWithoutAForecastEncodesOnlyItsCurrency(): void
    {
        $membership = new LoyaltyMembership('m1', 'Gold', false, rewards: [new MembershipReward(new RewardCurrency('Points', 'PTS'))]);

        $body = (new LoyaltyCodec20260825())->attach([], [self::CLAIM => $membership]);

        self::assertSame([['currency' => ['name' => 'Points', 'code' => 'PTS', 'decimal_places' => 0]]], $this->membership($body)['rewards']);
    }

    #[Test]
    public function aForecastWithoutABreakdownEncodesOnlyTheAmount(): void
    {
        $membership = new LoyaltyMembership('m1', 'Gold', false, rewards: [new MembershipReward(new RewardCurrency('Points', 'PTS'), new EarningForecast(7))]);

        $body = (new LoyaltyCodec20260825())->attach([], [self::CLAIM => $membership]);

        self::assertSame(['amount' => 7], WireJson::at($this->membership($body), 'rewards', 0, 'earning_forecast'));
    }

    #[Test]
    public function aTierWithoutBenefitsEncodesOnlyItsIdAndName(): void
    {
        $membership = new LoyaltyMembership('m1', 'Gold', false, tiers: [new MembershipTier('gold', 'Gold')]);

        $body = (new LoyaltyCodec20260825())->attach([], [self::CLAIM => $membership]);

        self::assertSame([['id' => 'gold', 'name' => 'Gold']], $this->membership($body)['tiers']);
    }

    #[Test]
    public function aBodyWithoutMembershipsIsReturnedUnchanged(): void
    {
        self::assertSame(['products' => []], (new LoyaltyCodec20260825())->attach(['products' => []], []));
    }

    #[Test]
    public function aMembershipKeyedByAnInvalidClaimIsAProgrammingError(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        (new LoyaltyCodec20260825())->attach([], ['NotReverseDomain' => new LoyaltyMembership('m1', 'Gold', false)]);
    }

    /**
     * @return iterable<string, array{array<array-key, mixed>, list<string>}>
     */
    public static function eligibilityPayloads(): iterable
    {
        yield 'no context' => [[], []];
        yield 'context without eligibility' => [['context' => ['address_country' => 'DE']], []];
        yield 'eligibility that is not a list' => [['context' => ['eligibility' => 'com.example.club']], []];
        yield 'context that is not an object' => [['context' => 'x'], []];
        yield 'recognised claims' => [['context' => ['eligibility' => ['com.example.club', 'com.example.vip']]], ['com.example.club', 'com.example.vip']];
        yield 'duplicates collapse' => [['context' => ['eligibility' => ['com.example.club', 'com.example.club']]], ['com.example.club']];
        yield 'unrecognised values are dropped' => [['context' => ['eligibility' => ['com.example.club', 'NotReverse', 5, 'single', '.leading.dot']]], ['com.example.club']];
    }

    /**
     * @param array<array-key, mixed> $payload
     * @param list<string>            $expected
     */
    #[Test]
    #[DataProvider('eligibilityPayloads')]
    public function itReadsTheBuyersClaimsFromContextEligibility(array $payload, array $expected): void
    {
        self::assertSame($expected, (new LoyaltyCodec20260825())->eligibilityClaims($payload));
    }

    /**
     * @param array<array-key, mixed> $body
     *
     * @return array<array-key, mixed>
     */
    private function membership(array $body, string $claim = self::CLAIM): array
    {
        self::assertInstanceOf(JsonObject::class, $body['loyalty']);
        $membership = $body['loyalty']->toArray()[$claim];
        self::assertIsArray($membership);

        return $membership;
    }

    private function fullMembership(): LoyaltyMembership
    {
        return new LoyaltyMembership(
            'm1',
            'Gold member',
            false,
            '1234',
            [new MembershipTier('gold', 'Gold', [new MembershipTierBenefit('ship', 'Free shipping')])],
            [new MembershipReward(
                new RewardCurrency('Points', 'PTS', 2),
                new EarningForecast(150, [new EarningBreakdown('base', 100, 'Base points'), new EarningBreakdown('tier', 50, 'Gold bonus', 'ship')]),
            )],
        );
    }
}
