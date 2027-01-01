<?php

declare(strict_types=1);

namespace Ucp\Sdk\Module;

use Ucp\Sdk\Domain\Capability\OAuthServerMetadata;
use Ucp\Sdk\Domain\Common\JsonObject;
use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Kernel\Operation\ConfiguredCapabilityModuleInterface;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Provider\IdentityLinkingProviderInterface;

/**
 * `dev.ucp.common.identity_linking`. The pinned spec defines only the capability declaration
 * (`config.scopes`, and `config.providers` from 2026-08-25). The OAuth 2.0 endpoints themselves are
 * not UCP operations: discovery is RFC 8414 and RFC 9728 documents served from `/.well-known/`,
 * so the module offers no JSON operation and exposes the documents for the HTTP edge to serve.
 */
final class IdentityLinkingModule implements ConfiguredCapabilityModuleInterface
{
    public function __construct(private readonly IdentityLinkingProviderInterface $provider)
    {
    }

    public function capabilities(): array
    {
        return [UcpCapability::IdentityLinking->value];
    }

    public function operations(): array
    {
        return [];
    }

    public function execute(OperationCall $call, object|array $command, RequestContext $context): object|array
    {
        throw new \LogicException(sprintf('The identity linking capability has no JSON operation; "%s" cannot be executed.', $call->operation));
    }

    /**
     * The `config` object of the Business capability declaration. `providers` is omitted before
     * 2026-08-25, whose schema does not define it, and when the Business trusts no external provider.
     *
     * @return array<string, mixed>
     */
    public function capabilityConfig(RequestContext $context): array
    {
        $scopes = [];
        foreach ($this->provider->scopes($context) as $scope => $policy) {
            $scopes[$scope] = $policy === [] ? JsonObject::empty() : $policy;
        }

        $config = ['scopes' => new JsonObject($scopes)];

        $providers = $this->provider->providers($context);
        if ($providers !== [] && $context->version() === UcpProtocolVersion::V20260825) {
            $config['providers'] = new JsonObject($providers);
        }

        return $config;
    }

    /**
     * The RFC 8414 authorization-server metadata document.
     *
     * @return array<string, mixed>
     */
    public function authorizationServerMetadata(RequestContext $context): array
    {
        return $this->provider->authorizationServerMetadata($context)->toWire();
    }

    /**
     * The authorization server the token endpoint serves: the client authentication methods and
     * grant types it accepts are the ones its metadata advertises.
     */
    public function authorizationServer(RequestContext $context): OAuthServerMetadata
    {
        return $this->provider->authorizationServerMetadata($context);
    }

    /**
     * The scopes in `config.scopes` that gate `$operation`, which the kernel enforces with a bearer
     * token. Each capability's specification names its well-known scopes: `cart:manage` and
     * `checkout:manage` cover every operation, `catalog.search:read` and `catalog.lookup:read` the
     * catalog, `order:read` reading an order and `order:manage` everything else on it. A scope the
     * business does not list gates nothing (identity linking index.md, "Scopes"). Custom scopes are
     * the host's to enforce, with {@see \Ucp\Sdk\Error\BearerChallengeException}.
     *
     * @return list<string>
     */
    public function requiredScopes(OperationDefinition $operation, RequestContext $context): array
    {
        $scope = self::wellKnownScope($operation);

        return $scope !== null && array_key_exists($scope, $this->provider->scopes($context)) ? [$scope] : [];
    }

    /**
     * `realm` of a bearer challenge: the issuer in the RFC 8414 metadata.
     */
    public function challengeRealm(RequestContext $context): string
    {
        return $this->provider->authorizationServerMetadata($context)->issuer;
    }

    /**
     * `resource_metadata` of a bearer challenge (RFC 9728 section 5.1): where the bundle serves the
     * protected resource metadata.
     */
    public function resourceMetadataUrl(RequestContext $context): string
    {
        return rtrim($context->config->protocol->baseUri, '/') . '/.well-known/oauth-protected-resource';
    }

    /**
     * The RFC 9728 protected-resource metadata document.
     *
     * @return array<string, mixed>
     */
    public function protectedResourceMetadata(RequestContext $context): array
    {
        return $this->provider->protectedResourceMetadata($context)->toWire();
    }

    private static function wellKnownScope(OperationDefinition $operation): ?string
    {
        return match ($operation->capability) {
            UcpCapability::Cart->value, UcpCapability::Checkout->value => $operation->capability . ':manage',
            UcpCapability::CatalogSearch->value, UcpCapability::CatalogLookup->value => $operation->capability . ':read',
            UcpCapability::Order->value => $operation->capability . ($operation->httpMethod === 'GET' ? ':read' : ':manage'),
            default => null,
        };
    }
}
