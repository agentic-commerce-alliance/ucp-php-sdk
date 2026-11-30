<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Security;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\SecurityConfig;
use Ucp\Sdk\Enum\PlatformPolicy;
use Ucp\Sdk\Security\Exception\InvalidProfileUrlException;
use Ucp\Sdk\Security\Exception\UnsafeUrlException;
use Ucp\Sdk\Security\UrlSafetyValidator;

final class UrlSafetyValidatorTest extends TestCase
{
    /** @var array<string, list<string>> */
    private array $dns = ['agent.test' => ['93.184.216.34']];

    /** @var list<string> */
    private array $allowedHosts = ['agent.test'];

    private PlatformPolicy $policy = PlatformPolicy::Listed;

    private bool $development = false;

    public function testListedHttpsHostIsAcceptedAndItsAddressIsPinned(): void
    {
        $validated = $this->validator()->validate('https://agent.test/.well-known/ucp');

        self::assertSame('agent.test', $validated->host);
        self::assertSame(443, $validated->port);
        self::assertSame('93.184.216.34', $validated->resolvedIp);
        self::assertTrue($validated->usesDnsResolution);
        self::assertSame(['agent.test' => '93.184.216.34'], $validated->resolveMap());
    }

    public function testHostIsLowercasedAndSubdomainsOfAnAllowedHostAreAccepted(): void
    {
        $this->dns['a.agent.test'] = ['93.184.216.34'];

        self::assertSame('a.agent.test', $this->validator()->validate('https://A.Agent.TEST/p')->host);
    }

    public function testSuffixThatIsNotASubdomainIsRejected(): void
    {
        $this->dns['evilagent.test'] = ['93.184.216.34'];

        $this->expectException(UnsafeUrlException::class);
        $this->expectExceptionMessage('not allowed');

        $this->validator()->validate('https://evilagent.test/p');
    }

    public function testAllowedHostsArgumentOverridesTheConfiguredList(): void
    {
        $this->dns['other.test'] = ['93.184.216.34'];

        self::assertSame('other.test', $this->validator()->validate('https://other.test/p', ['other.test'])->host);
    }

    public function testAllPolicyAcceptsAnyPublicHost(): void
    {
        $this->policy = PlatformPolicy::All;
        $this->dns['anyone.test'] = ['93.184.216.34'];

        self::assertSame('anyone.test', $this->validator()->validate('https://anyone.test/p')->host);
    }

    public function testPolicyArgumentOverridesTheConfiguredPolicy(): void
    {
        $this->dns['anyone.test'] = ['93.184.216.34'];

        self::assertSame('anyone.test', $this->validator()->validate('https://anyone.test/p', null, PlatformPolicy::All)->host);
    }

    public function testAllPolicyStillRejectsLocalhostOutsideDevelopmentMode(): void
    {
        $this->policy = PlatformPolicy::All;
        $this->dns['localhost'] = ['127.0.0.1'];

        $this->expectException(UnsafeUrlException::class);

        $this->validator()->validate('https://localhost/p');
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function malformed(): iterable
    {
        yield 'ftp scheme' => ['ftp://agent.test/p', 'http or https'];
        yield 'no scheme' => ['agent.test/p', 'http or https'];
        yield 'unparseable authority' => ['https:///p', 'http or https'];
        yield 'scheme without authority' => ['https:/p', 'must contain a host'];
        yield 'empty brackets' => ['https://[]/p', 'must contain a host'];
        yield 'userinfo' => ['https://user:pw@agent.test/p', 'userinfo'];
        yield 'username only' => ['https://user@agent.test/p', 'userinfo'];
    }

    #[DataProvider('malformed')]
    public function testMalformedUriIsRejectedAsInvalid(string $uri, string $message): void
    {
        $this->expectException(InvalidProfileUrlException::class);
        $this->expectExceptionMessage($message);

        $this->validator()->validate($uri);
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function blockedHosts(): iterable
    {
        yield 'aws metadata' => ['https://169.254.169.254/latest'];
        yield 'gcp metadata' => ['https://metadata.google.internal/'];
        yield 'bare metadata' => ['https://metadata/'];
        yield 'uppercase metadata' => ['https://METADATA.GOOGLE.INTERNAL/'];
    }

    #[DataProvider('blockedHosts')]
    public function testMetadataHostsAreBlockedEvenWhenListed(string $uri): void
    {
        $this->allowedHosts = ['169.254.169.254', 'metadata.google.internal', 'metadata'];

        $this->expectException(UnsafeUrlException::class);
        $this->expectExceptionMessage('is blocked');

        $this->validator()->validate($uri);
    }

    public function testPlainHttpIsRejectedForRemoteHosts(): void
    {
        $this->expectException(UnsafeUrlException::class);
        $this->expectExceptionMessage('Plain http');

        $this->validator()->validate('http://agent.test/p');
    }

    public function testPlainHttpIsRejectedForLocalhostOutsideDevelopmentMode(): void
    {
        $this->allowedHosts = ['localhost'];
        $this->dns['localhost'] = ['127.0.0.1'];

        $this->expectException(UnsafeUrlException::class);
        $this->expectExceptionMessage('Plain http');

        $this->validator()->validate('http://localhost/p');
    }

    public function testPlainHttpIsRejectedForRemoteHostsEvenInDevelopmentMode(): void
    {
        $this->development = true;

        $this->expectException(UnsafeUrlException::class);
        $this->expectExceptionMessage('Plain http');

        $this->validator()->validate('http://agent.test/p');
    }

    public function testDevelopmentModeAllowsPlainHttpLocalhostOnAnyPort(): void
    {
        $this->development = true;
        $this->allowedHosts = [];
        $this->dns['localhost'] = ['127.0.0.1'];

        $validated = $this->validator()->validate('http://localhost:8080/p');

        self::assertSame(8080, $validated->port);
    }

    public function testDevelopmentModeAllowsALoopbackIpLiteral(): void
    {
        $this->development = true;
        $this->allowedHosts = [];

        $validated = $this->validator()->validate('http://127.0.0.1:3000/p');

        self::assertFalse($validated->usesDnsResolution);
        self::assertNull($validated->resolvedIp);
        self::assertSame([], $validated->resolveMap());
    }

    public function testDevelopmentModeAllowsBracketedIpv6Loopback(): void
    {
        $this->development = true;
        $this->allowedHosts = [];

        self::assertSame('::1', $this->validator()->validate('http://[::1]:3000/p')->host);
    }

    public function testLocalhostIsNotImplicitlyAllowedWhenAHostListExistsAndDoesNotNameIt(): void
    {
        $this->development = true;
        $this->dns['localhost'] = ['127.0.0.1'];

        $this->expectException(UnsafeUrlException::class);
        $this->expectExceptionMessage('not allowed');

        $this->validator()->validate('http://localhost/p');
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function disallowedPorts(): iterable
    {
        yield 'http alt' => ['https://agent.test:8080/p'];
        yield 'ssh' => ['https://agent.test:22/p'];
        yield 'one below 8443' => ['https://agent.test:8442/p'];
        yield 'one above 8443' => ['https://agent.test:8444/p'];
    }

    #[DataProvider('disallowedPorts')]
    public function testRemotePortOutsideTheAllowlistIsRejected(string $uri): void
    {
        $this->expectException(UnsafeUrlException::class);
        $this->expectExceptionMessage('port');

        $this->validator()->validate($uri);
    }

    public function testPort8443IsAllowedForRemoteHosts(): void
    {
        self::assertSame(8443, $this->validator()->validate('https://agent.test:8443/p')->port);
    }

    public function testIpLiteralInASpecialUseRangeIsRejected(): void
    {
        $this->allowedHosts = ['10.0.0.5'];

        $this->expectException(UnsafeUrlException::class);
        $this->expectExceptionMessage('blocked IP address');

        $this->validator()->validate('https://10.0.0.5/p');
    }

    public function testPublicIpLiteralIsAcceptedWhenListed(): void
    {
        $this->allowedHosts = ['93.184.216.34'];

        $validated = $this->validator()->validate('https://93.184.216.34/p');

        self::assertFalse($validated->usesDnsResolution);
    }

    public function testHostResolvingToAPrivateAddressIsRejected(): void
    {
        $this->dns['agent.test'] = ['93.184.216.34', '10.0.0.7'];

        $this->expectException(UnsafeUrlException::class);
        $this->expectExceptionMessage('resolves to a blocked IP address');

        $this->validator()->validate('https://agent.test/p');
    }

    public function testHostThatDoesNotResolveIsRejected(): void
    {
        $this->dns['agent.test'] = [];

        $this->expectException(UnsafeUrlException::class);
        $this->expectExceptionMessage('did not resolve');

        $this->validator()->validate('https://agent.test/p');
    }

    public function testEmptyAndDuplicateAnswersAreDroppedAndTheFirstAddressIsPinned(): void
    {
        $this->dns['agent.test'] = ['', '93.184.216.34', '93.184.216.34', '93.184.216.35'];

        self::assertSame('93.184.216.34', $this->validator()->validate('https://agent.test/p')->resolvedIp);
    }

    public function testLocalhostMayResolveToLoopbackInDevelopmentMode(): void
    {
        $this->development = true;
        $this->allowedHosts = [];
        $this->dns['localhost'] = ['127.0.0.1', '::1'];

        self::assertSame('127.0.0.1', $this->validator()->validate('https://localhost/p')->resolvedIp);
    }

    public function testLocalhostResolvingToANonLoopbackPrivateAddressIsRejected(): void
    {
        $this->development = true;
        $this->allowedHosts = [];
        $this->dns['localhost'] = ['10.0.0.1'];

        $this->expectException(UnsafeUrlException::class);

        $this->validator()->validate('https://localhost/p');
    }

    public function testExceptionsCarryTheirErrorContract(): void
    {
        try {
            $this->validator()->validate('https://169.254.169.254/');
            self::fail('Expected a rejection.');
        } catch (UnsafeUrlException $e) {
            self::assertSame('profile_not_trusted', $e->ucpErrorCode());
            self::assertSame(403, $e->httpStatus());
        }

        try {
            $this->validator()->validate('ftp://x/');
            self::fail('Expected a rejection.');
        } catch (InvalidProfileUrlException $e) {
            self::assertSame(422, $e->httpStatus());
        }
    }

    public function testSystemResolverResolvesLocalhostToALoopbackAddress(): void
    {
        $validator = new UrlSafetyValidator(new SecurityConfig(platformPolicy: PlatformPolicy::Listed), true);

        $validated = $validator->validate('http://localhost:8080/p');

        self::assertContains($validated->resolvedIp, ['127.0.0.1', '::1']);
        self::assertTrue($validated->usesDnsResolution);
    }

    public function testSystemResolverRejectsAHostThatDoesNotExist(): void
    {
        $validator = new UrlSafetyValidator(new SecurityConfig(platformPolicy: PlatformPolicy::All));

        $this->expectException(UnsafeUrlException::class);
        $this->expectExceptionMessage('Profile host "no-such-host.invalid" did not resolve to any IP address.');

        $validator->validate('https://no-such-host.invalid/p');
    }

    private function validator(): UrlSafetyValidator
    {
        return new UrlSafetyValidator(
            new SecurityConfig(platformPolicy: $this->policy, allowedProfileHosts: $this->allowedHosts),
            $this->development,
            fn (string $host): array => $this->dns[$host] ?? [],
        );
    }
}
