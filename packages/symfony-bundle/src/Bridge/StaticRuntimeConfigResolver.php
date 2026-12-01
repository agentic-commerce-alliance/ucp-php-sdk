<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Bridge;

use Ucp\Sdk\Config\ProtocolConfig;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Service\PublicRequestUriResolverInterface;
use Ucp\Sdk\Service\RuntimeConfigResolverInterface;

/**
 * Default single-tenant resolver returning the bundle's configured {@see RuntimeConfig}.
 *
 * When `$deriveBaseUriFromRequest` is true, derives `protocol.baseUri` from the incoming public
 * request's scheme and authority via {@see PublicRequestUriResolverInterface}.
 */
final class StaticRuntimeConfigResolver implements RuntimeConfigResolverInterface
{
    public function __construct(
        private readonly RuntimeConfig $config,
        private readonly PublicRequestUriResolverInterface $uriResolver,
        private readonly bool $deriveBaseUriFromRequest = false,
    ) {
    }

    public function resolve(HttpRequest $request): RuntimeConfig
    {
        if (! $this->deriveBaseUriFromRequest) {
            return $this->config;
        }

        $resolved = $this->uriResolver->resolve($request);
        $parts = parse_url($resolved);
        $scheme = is_array($parts) && isset($parts['scheme']) ? (string) $parts['scheme'] : 'https';
        $host = is_array($parts) && isset($parts['host']) ? (string) $parts['host'] : 'localhost';
        $port = is_array($parts) && isset($parts['port']) ? ':' . (string) $parts['port'] : '';
        $baseUri = sprintf('%s://%s%s', $scheme, $host, $port);

        $p = $this->config->protocol;

        return new RuntimeConfig(
            new ProtocolConfig(
                $baseUri,
                $p->primaryVersion,
                $p->enabledVersions,
                $p->enabledCapabilities,
                $p->externalSupportedVersions,
            ),
            $this->config->security,
            $this->config->transport,
            $this->config->discovery,
            $this->config->idempotency,
            $this->config->webhooks,
            $this->config->signingKeys,
            $this->config->oauth,
            $this->config->tenantId,
        );
    }
}
