<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Routing;

use Symfony\Component\Config\Loader\Loader;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;
use Ucp\Sdk\Protocol\ProtocolPackRegistry;
use Ucp\Sdk\Symfony\Controller\A2aController;
use Ucp\Sdk\Symfony\Controller\DiscoveryController;
use Ucp\Sdk\Symfony\Controller\EmbeddedController;
use Ucp\Sdk\Symfony\Controller\OAuthController;
use Ucp\Sdk\Symfony\Controller\PermalinkController;
use Ucp\Sdk\Symfony\Controller\RestFrontController;

/**
 * Registers the primary UCP routes and a versioned mount (`/ucp/{version}/...` and
 * `/.well-known/ucp/{version}`) for every version the SDK ships a protocol pack for.
 *
 * Routes are built once per container, so they cannot follow a per-request
 * `RuntimeConfigResolverInterface`. Whether a version is served is decided per request instead:
 * `ProtocolVersionStage` and the discovery, agent-card, embedded and permalink controllers answer
 * `404 endpoint_not_found` for a version the resolved `RuntimeConfig` does not serve.
 *
 * @internal
 */
final class DynamicVersionRouteLoader extends Loader
{
    public const ROUTE_TYPE = 'ucp_sdk';

    private const REST_METHODS = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'];

    private bool $loaded = false;

    public function __construct(private readonly ProtocolPackRegistry $packs)
    {
        parent::__construct();
    }

    public function load(mixed $resource, ?string $type = null): RouteCollection
    {
        if ($this->loaded) {
            throw new \RuntimeException('Do not load the "ucp_sdk" routes more than once.');
        }

        $this->loaded = true;
        $routes = new RouteCollection();

        $this->addPrimaryRoutes($routes);

        foreach ($this->packs->all() as $pack) {
            $this->addVersionedRoutes($routes, $pack->version()->value);
        }

        return $routes;
    }

    public function supports(mixed $resource, ?string $type = null): bool
    {
        return $type === self::ROUTE_TYPE;
    }

    private function addPrimaryRoutes(RouteCollection $routes): void
    {
        $routes->add('ucp_discovery_primary', self::route('/.well-known/ucp', ['_controller' => DiscoveryController::class . '::profile'], ['GET']));
        $routes->add('ucp_oauth_protected_resource', self::route('/.well-known/oauth-protected-resource', ['_controller' => OAuthController::class . '::protectedResourceMetadata'], ['GET']));
        $routes->add('ucp_oauth_authorization_server', self::route('/.well-known/oauth-authorization-server', ['_controller' => OAuthController::class . '::authorizationServerMetadata'], ['GET']));
        $routes->add('ucp_oauth_authorize', self::route('/ucp/v1/oauth/authorize', ['_controller' => OAuthController::class . '::authorize'], ['GET', 'POST']));
        $routes->add('ucp_oauth_token', self::route('/ucp/v1/oauth/token', ['_controller' => OAuthController::class . '::token'], ['POST']));
        $routes->add('ucp_oauth_revoke', self::route('/ucp/v1/oauth/revoke', ['_controller' => OAuthController::class . '::revoke'], ['POST']));
        $routes->add('ucp_permalink_primary', self::route('/ucp/v1/permalink/{items}', ['_controller' => PermalinkController::class . '::redirect', 'items' => ''], ['GET'], ['items' => '.*']));
        $routes->add('ucp_a2a_agent_card_primary', self::route('/.well-known/agent-card.json', ['_controller' => A2aController::class . '::agentCard'], ['GET']));
        $routes->add('ucp_a2a_rpc_primary', self::route('/ucp/a2a', ['_controller' => A2aController::class . '::rpc'], ['POST']));
        $routes->add('ucp_embedded_primary', self::route('/ucp/embedded/{type}/{id}', ['_controller' => EmbeddedController::class . '::handle'], ['GET', 'OPTIONS'], ['type' => 'cart|checkout|payment-action', 'id' => '[^/]+']));
        $routes->add('ucp_rest_primary', self::route('/ucp/v1/{path}', ['_controller' => RestFrontController::class . '::handle'], self::REST_METHODS, ['path' => '.+']));
    }

    private function addVersionedRoutes(RouteCollection $routes, string $version): void
    {
        $slug = str_replace('-', '_', $version);

        $routes->add('ucp_discovery_' . $slug, self::route('/.well-known/ucp/' . $version, ['_controller' => DiscoveryController::class . '::profile', '_ucp_version' => $version], ['GET']));
        $routes->add('ucp_permalink_' . $slug, self::route('/ucp/' . $version . '/v1/permalink/{items}', ['_controller' => PermalinkController::class . '::redirect', '_ucp_version' => $version, 'items' => ''], ['GET'], ['items' => '.*']));
        $routes->add('ucp_rest_' . $slug, self::route('/ucp/' . $version . '/v1/{path}', ['_controller' => RestFrontController::class . '::handle', '_ucp_version' => $version], self::REST_METHODS, ['path' => '.+']));
        $routes->add('ucp_a2a_agent_card_' . $slug, self::route('/ucp/' . $version . '/agent-card.json', ['_controller' => A2aController::class . '::agentCard', '_ucp_version' => $version], ['GET']));
        $routes->add('ucp_a2a_rpc_' . $slug, self::route('/ucp/' . $version . '/a2a', ['_controller' => A2aController::class . '::rpc', '_ucp_version' => $version], ['POST']));
        $routes->add('ucp_embedded_' . $slug, self::route('/ucp/' . $version . '/embedded/{type}/{id}', ['_controller' => EmbeddedController::class . '::handle', '_ucp_version' => $version], ['GET', 'OPTIONS'], ['type' => 'cart|checkout|payment-action', 'id' => '[^/]+']));
    }

    /**
     * @param array<string, mixed>  $defaults
     * @param list<string>          $methods
     * @param array<string, string> $requirements
     */
    private static function route(string $path, array $defaults, array $methods, array $requirements = []): Route
    {
        return new Route($path, $defaults, $requirements, [], '', [], $methods);
    }
}
