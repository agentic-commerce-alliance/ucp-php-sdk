<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Controller;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Ucp\Sdk\Error\RestErrorRenderer;
use Ucp\Sdk\Internal\Json;
use Ucp\Sdk\Protocol\ProtocolPackRegistry;
use Ucp\Sdk\Service\ProfileBuilderInterface;
use Ucp\Sdk\Service\RuntimeConfigResolverInterface;
use Ucp\Sdk\Symfony\Bridge\PublishedSigningKeysResolver;
use Ucp\Sdk\Symfony\Bridge\SymfonyHttpBridge;

/**
 * Serves `/.well-known/ucp` (primary version) and `/.well-known/ucp/{version}` (N-1 leaf profile).
 *
 * Discovery is a raw profile document — never wrapped in a normal API response envelope.
 */
final class DiscoveryController
{
    public function __construct(
        private readonly RuntimeConfigResolverInterface $configs,
        private readonly ProtocolPackRegistry $packs,
        private readonly ProfileBuilderInterface $profiles,
        private readonly PublishedSigningKeysResolver $publishedKeys,
        private readonly RestErrorRenderer $restErrors,
        private readonly SymfonyHttpBridge $bridge,
    ) {
    }

    public function profile(Request $request, ?string $_ucp_version = null): Response
    {
        $resolved = ResolvedRequest::resolve($request, $_ucp_version, null, $this->bridge, $this->configs);

        if (! $resolved instanceof ResolvedRequest) {
            return ResolvedRequest::error($this->restErrors, $resolved);
        }

        [$config, $version] = [$resolved->config, $resolved->version];

        $pack = $this->packs->get($version);
        $keyDirectory = $this->publishedKeys->resolve($config->protocol->baseUri, $config->tenantId);
        $profile = $this->profiles->build($config, $pack, $keyDirectory);
        $document = $pack->profileCodec()->encode($profile);

        return new Response(
            Json::encode($document),
            Response::HTTP_OK,
            [
                'Content-Type' => 'application/json',
                'Cache-Control' => 'public, max-age=' . $config->discovery->profileCacheMaxAge,
            ],
        );
    }
}
