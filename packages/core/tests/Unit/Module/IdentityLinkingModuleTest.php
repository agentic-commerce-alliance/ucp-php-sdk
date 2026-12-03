<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Module;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Capability\OAuthServerMetadata;
use Ucp\Sdk\Domain\Capability\ProtectedResourceMetadata;
use Ucp\Sdk\Domain\Common\JsonObject;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Module\IdentityLinkingModule;
use Ucp\Sdk\Protocol\ProtocolPackInterface;
use Ucp\Sdk\Provider\IdentityLinkingProviderInterface;
use Ucp\Sdk\Tests\Support\PinnedSchema;

#[CoversClass(IdentityLinkingModule::class)]
final class IdentityLinkingModuleTest extends TestCase
{
    private const SCHEMA = 'common/identity_linking.json#/$defs/dev.ucp.common.identity_linking/business_schema';

    private IdentityLinkingProviderInterface $provider;

    private IdentityLinkingModule $module;

    /**
     * @var array<string, array<string, mixed>>
     */
    private array $scopes = ['dev.ucp.shopping.order:read' => [], 'dev.ucp.shopping.checkout:write' => ['requires' => 'step_up']];

    /**
     * @var array<string, list<array<string, mixed>>>
     */
    private array $providers = ['com.example.idp' => [['type' => 'oauth2', 'auth_url' => 'https://idp.example/authorize']]];

    protected function setUp(): void
    {
        $this->provider = $this->createMock(IdentityLinkingProviderInterface::class);
        $this->provider->method('scopes')->willReturnCallback(fn (): array => $this->scopes);
        $this->provider->method('providers')->willReturnCallback(fn (): array => $this->providers);
        $this->provider->method('authorizationServerMetadata')->willReturn(new OAuthServerMetadata('https://shop.example', 'https://shop.example/oauth/authorize', 'https://shop.example/oauth/token', ['dev.ucp.shopping.order:read']));
        $this->provider->method('protectedResourceMetadata')->willReturn(new ProtectedResourceMetadata('https://shop.example/ucp/v1', ['https://shop.example']));
        $this->module = new IdentityLinkingModule($this->provider);
    }

    #[Test]
    public function itAdvertisesTheCapabilityButOffersNoJsonOperation(): void
    {
        self::assertSame(['dev.ucp.common.identity_linking'], $this->module->capabilities());
        self::assertSame([], $this->module->operations());
    }

    #[Test]
    public function itRefusesToExecuteAnOperationItDoesNotHave(): void
    {
        $this->expectException(\LogicException::class);

        $this->module->execute(new OperationCall('link'), [], $this->context(UcpProtocolVersion::V20260825));
    }

    #[Test]
    public function the20260825ConfigCarriesScopesAndProvidersAndValidatesAgainstThePinnedSchema(): void
    {
        $config = $this->module->capabilityConfig($this->context(UcpProtocolVersion::V20260825));

        self::assertInstanceOf(JsonObject::class, $config['scopes']);
        self::assertInstanceOf(JsonObject::class, $config['providers']);
        self::assertSame([], PinnedSchema::violations('2026-08-25', self::SCHEMA, $this->declaration('2026-08-25', $config)));
    }

    #[Test]
    public function the20260408ConfigNeverCarriesProvidersBecauseItsSchemaDoesNotDefineThem(): void
    {
        $config = $this->module->capabilityConfig($this->context(UcpProtocolVersion::V20260408));

        self::assertSame(['scopes'], array_keys($config));
        self::assertSame([], PinnedSchema::violations('2026-04-08', self::SCHEMA, $this->declaration('2026-04-08', $config)));
    }

    #[Test]
    public function aBusinessWithoutScopesOrProvidersStillDeclaresAScopesObject(): void
    {
        $this->scopes = [];
        $this->providers = [];

        $config = $this->module->capabilityConfig($this->context(UcpProtocolVersion::V20260825));

        self::assertSame(['scopes'], array_keys($config));
        self::assertSame('{"scopes":{}}', json_encode($config, \JSON_THROW_ON_ERROR));
        self::assertSame([], PinnedSchema::violations('2026-08-25', self::SCHEMA, $this->declaration('2026-08-25', $config)));
    }

    #[Test]
    public function aScopeWithoutPolicyEncodesAnEmptyObjectNotAnEmptyArray(): void
    {
        $config = $this->module->capabilityConfig($this->context(UcpProtocolVersion::V20260825));

        self::assertStringContainsString('"dev.ucp.shopping.order:read":{}', json_encode($config, \JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function theSchemaRejectsADeclarationWithoutScopes(): void
    {
        // Negative control for the golden assertions above.
        self::assertNotSame([], PinnedSchema::violations('2026-08-25', self::SCHEMA, $this->declaration('2026-08-25', [])));
    }

    #[Test]
    public function itServesTheRfc8414AuthorizationServerMetadata(): void
    {
        $wire = $this->module->authorizationServerMetadata($this->context(UcpProtocolVersion::V20260825));

        self::assertSame('https://shop.example', $wire['issuer']);
        self::assertSame(['S256'], $wire['code_challenge_methods_supported']);
        self::assertTrue($wire['authorization_response_iss_parameter_supported']);
    }

    #[Test]
    public function theTokenEndpointServesTheAuthorizationServerTheProviderDescribes(): void
    {
        $server = $this->module->authorizationServer($this->context(UcpProtocolVersion::V20260825));

        self::assertSame(['client_secret_post', 'private_key_jwt'], $server->tokenEndpointAuthMethodsSupported);
        self::assertSame(['authorization_code'], $server->grantTypesSupported);
    }

    #[Test]
    public function itServesTheRfc9728ProtectedResourceMetadata(): void
    {
        $wire = $this->module->protectedResourceMetadata($this->context(UcpProtocolVersion::V20260825));

        self::assertSame('https://shop.example/ucp/v1', $wire['resource']);
        self::assertSame(['https://shop.example'], $wire['authorization_servers']);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function declaration(string $version, array $config): string
    {
        $declaration = ['version' => $version, 'config' => $config === [] ? new JsonObject() : $config];
        if ($version === '2026-08-25') {
            $declaration['schema'] = 'https://ucp.dev/schemas/common/identity_linking.json';
        }

        return json_encode($declaration, \JSON_THROW_ON_ERROR);
    }

    private function context(UcpProtocolVersion $version): RequestContext
    {
        $pack = $this->createMock(ProtocolPackInterface::class);
        $pack->method('version')->willReturn($version);

        return new RequestContext(Transport::Rest, new HttpRequest('GET', 'https://shop.example/.well-known/oauth-authorization-server'), RuntimeConfig::builder('https://shop.example')->build(), 'req-1', null, $pack);
    }
}
