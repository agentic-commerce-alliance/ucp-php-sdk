<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Domain\Capability;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Domain\Capability\OAuthServerMetadata;
use Ucp\Sdk\Domain\Capability\ProtectedResourceMetadata;

#[CoversClass(OAuthServerMetadata::class)]
#[CoversClass(ProtectedResourceMetadata::class)]
final class OAuthMetadataTest extends TestCase
{
    #[Test]
    public function theServerMetadataCarriesEveryMemberRfc8414Requires(): void
    {
        $wire = (new OAuthServerMetadata('https://shop.example', 'https://shop.example/authorize', 'https://shop.example/token'))->toWire();

        // RFC 8414 section 2: issuer, authorization_endpoint, token_endpoint and response_types_supported are REQUIRED.
        foreach (['issuer', 'authorization_endpoint', 'token_endpoint', 'response_types_supported'] as $required) {
            self::assertArrayHasKey($required, $wire);
        }

        self::assertSame(['code'], $wire['response_types_supported']);
    }

    #[Test]
    public function itOnlyEverAdvertisesTheS256ChallengeMethod(): void
    {
        $wire = (new OAuthServerMetadata('https://shop.example', 'https://shop.example/authorize', 'https://shop.example/token'))->toWire();

        self::assertSame(['S256'], $wire['code_challenge_methods_supported']);
    }

    #[Test]
    public function itAdvertisesTheRfc9207IssuerParameterByDefaultAndCanTurnItOff(): void
    {
        $on = new OAuthServerMetadata('https://shop.example', 'https://shop.example/authorize', 'https://shop.example/token');
        $off = new OAuthServerMetadata('https://shop.example', 'https://shop.example/authorize', 'https://shop.example/token', authorizationResponseIssParameterSupported: false);

        self::assertTrue($on->toWire()['authorization_response_iss_parameter_supported']);
        self::assertFalse($off->toWire()['authorization_response_iss_parameter_supported']);
    }

    #[Test]
    public function itOmitsScopesSupportedUntilThereAreScopes(): void
    {
        $without = (new OAuthServerMetadata('https://shop.example', 'https://shop.example/authorize', 'https://shop.example/token'))->toWire();
        $with = (new OAuthServerMetadata('https://shop.example', 'https://shop.example/authorize', 'https://shop.example/token', ['dev.ucp.shopping.order:read']))->toWire();

        self::assertArrayNotHasKey('scopes_supported', $without);
        self::assertSame(['dev.ucp.shopping.order:read'], $with['scopes_supported']);
    }

    /**
     * @return iterable<string, array{string, string, string}>
     */
    public static function insecureEndpoints(): iterable
    {
        yield 'http issuer' => ['http://shop.example', 'https://shop.example/a', 'https://shop.example/t'];
        yield 'issuer with query' => ['https://shop.example?x=1', 'https://shop.example/a', 'https://shop.example/t'];
        yield 'issuer with fragment' => ['https://shop.example#x', 'https://shop.example/a', 'https://shop.example/t'];
        yield 'http authorization endpoint' => ['https://shop.example', 'http://shop.example/a', 'https://shop.example/t'];
        yield 'http token endpoint' => ['https://shop.example', 'https://shop.example/a', 'http://shop.example/t'];
    }

    #[Test]
    #[DataProvider('insecureEndpoints')]
    public function itRefusesAnIssuerOrEndpointThatIsNotAnHttpsUrl(string $issuer, string $authorize, string $token): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new OAuthServerMetadata($issuer, $authorize, $token);
    }

    #[Test]
    public function itAdvertisesTheRevocationEndpointWithTheTokenEndpointAuthMethods(): void
    {
        $without = (new OAuthServerMetadata('https://shop.example', 'https://shop.example/authorize', 'https://shop.example/token'))->toWire();
        self::assertArrayNotHasKey('revocation_endpoint', $without);
        self::assertArrayNotHasKey('revocation_endpoint_auth_methods_supported', $without);

        $with = (new OAuthServerMetadata(
            'https://shop.example',
            'https://shop.example/authorize',
            'https://shop.example/token',
            tokenEndpointAuthMethodsSupported: ['private_key_jwt', 'none'],
            revocationEndpoint: 'https://shop.example/revoke',
        ))->toWire();

        self::assertSame('https://shop.example/revoke', $with['revocation_endpoint']);
        // RFC 8414 reads an omitted list as client_secret_basic alone; UCP requires the token endpoint's credentials.
        self::assertSame(['private_key_jwt', 'none'], $with['revocation_endpoint_auth_methods_supported']);
    }

    #[Test]
    public function itRefusesARevocationEndpointThatIsNotAnHttpsUrl(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new OAuthServerMetadata('https://shop.example', 'https://shop.example/authorize', 'https://shop.example/token', revocationEndpoint: 'http://shop.example/revoke');
    }

    #[Test]
    public function itRefusesEmptyResponseTypes(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new OAuthServerMetadata('https://shop.example', 'https://shop.example/a', 'https://shop.example/t', responseTypesSupported: []);
    }

    #[Test]
    public function theProtectedResourceMetadataNamesTheResourceItsServersAndTheHeaderMethod(): void
    {
        $wire = (new ProtectedResourceMetadata('https://shop.example/ucp/v1', ['https://shop.example'], ['dev.ucp.shopping.order:read']))->toWire();

        // RFC 9728 section 2: resource is REQUIRED; bearer_methods_supported uses the registered value "header".
        self::assertSame('https://shop.example/ucp/v1', $wire['resource']);
        self::assertSame(['https://shop.example'], $wire['authorization_servers']);
        self::assertSame(['header'], $wire['bearer_methods_supported']);
        self::assertSame(['dev.ucp.shopping.order:read'], $wire['scopes_supported']);
    }

    #[Test]
    public function theProtectedResourceMetadataOmitsEmptyScopes(): void
    {
        $wire = (new ProtectedResourceMetadata('https://shop.example', ['https://shop.example']))->toWire();

        self::assertArrayNotHasKey('scopes_supported', $wire);
    }

    #[Test]
    public function aProtectedResourceMustBeAnHttpsUrlWithoutQueryOrFragment(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ProtectedResourceMetadata('https://shop.example/?x=1', ['https://shop.example']);
    }

    #[Test]
    public function aProtectedResourceMustNameAnAuthorizationServer(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        new ProtectedResourceMetadata('https://shop.example', []);
    }
}
