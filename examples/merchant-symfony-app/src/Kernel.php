<?php

declare(strict_types=1);

namespace Ucp\Example\Merchant;

use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Ucp\Example\Merchant\Bridge\DemoAp2KeysProvider;
use Ucp\Example\Merchant\Bridge\DemoEmbeddedPageRenderer;
use Ucp\Example\Merchant\Catalog\DemoCatalogFixture;
use Ucp\Example\Merchant\Controller\ReferenceMcpController;
use Ucp\Example\Merchant\Controller\SimulationController;
use Ucp\Example\Merchant\Mcp\ReferenceMcpSessionStage;
use Ucp\Example\Merchant\Provider\DemoAskProvider;
use Ucp\Example\Merchant\Provider\DemoCardPaymentHandler;
use Ucp\Example\Merchant\Provider\DemoCartProvider;
use Ucp\Example\Merchant\Provider\DemoCatalogProvider;
use Ucp\Example\Merchant\Provider\DemoCheckoutProvider;
use Ucp\Example\Merchant\Provider\DemoDiscountProvider;
use Ucp\Example\Merchant\Provider\DemoIdentityLinkingAuthorization;
use Ucp\Example\Merchant\Provider\DemoIdentityLinkingProvider;
use Ucp\Example\Merchant\Provider\DemoIdentityLinkingTokenVerifier;
use Ucp\Example\Merchant\Provider\DemoLocationProvider;
use Ucp\Example\Merchant\Provider\DemoLoyaltyProvider;
use Ucp\Example\Merchant\Provider\DemoOrderProvider;
use Ucp\Example\Merchant\Provider\DemoPermalinkProvider;
use Ucp\Example\Merchant\Provider\DemoWalletPaymentHandler;
use Ucp\Example\Merchant\State\MerchantStateStore;
use Ucp\Sdk\Symfony\UcpSdkBundle;

/**
 * Plain-Symfony reference merchant application serving UCP 2026-08-25 (primary) and
 * UCP 2026-04-08 (N-1) simultaneously with zero version branches in domain providers.
 */
final class Kernel extends BaseKernel
{
    use MicroKernelTrait;

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new UcpSdkBundle();
    }

    public function getProjectDir(): string
    {
        return \dirname(__DIR__);
    }

    public function getCacheDir(): string
    {
        $override = Env::get('UCP_MERCHANT_CACHE_DIR');

        if ($override !== null) {
            return rtrim($override, '/') . '/' . $this->environment;
        }

        return $this->getProjectDir() . '/var/cache/' . $this->environment;
    }

    public function getLogDir(): string
    {
        $override = Env::get('UCP_MERCHANT_CACHE_DIR');

        if ($override !== null) {
            return rtrim($override, '/') . '/log';
        }

        return $this->getProjectDir() . '/var/log';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $stateDir = Env::string('UCP_MERCHANT_STATE_DIR', $this->getProjectDir() . '/var/state');
        $storageDsn = Env::string('UCP_STORAGE_DSN', 'sqlite:///' . rtrim($stateDir, '/') . '/ucp_sdk.sqlite');
        $baseUri = Env::string('UCP_MERCHANT_BASE_URI', 'https://merchant.ucp.test');
        $signaturePolicy = Env::string('UCP_SIGNATURE_POLICY', 'strict');
        $platformPolicy = Env::string('UCP_PLATFORM_POLICY', 'all');
        $allowedHosts = Env::csv('UCP_ALLOWED_PROFILE_HOSTS', ['agent.ucp.test']);
        $allowedEmbeddedOrigins = Env::csv('UCP_ALLOWED_EMBEDDED_ORIGINS', ['https://agent.ucp.test', 'https://host.ucp.test']);
        $devProfileFetch = Env::bool('UCP_PROFILE_FETCHING_DEV_MODE', false);
        $responseSigning = Env::bool('UCP_RESPONSE_SIGNING', true);
        $caBundle = Env::get('UCP_CA_BUNDLE');

        $frameworkConfig = [
            'secret' => Env::string('APP_SECRET', 'ucp-merchant-reference-secret'),
            'handle_all_throwables' => true,
            // No is_file() check: the container is compiled on the first request, which can come
            // before the private CA has issued its root, and the answer would be cached for good.
            'http_client' => $caBundle !== null
                ? ['default_options' => ['cafile' => $caBundle]]
                : [],
        ];

        // Forwarded headers count only from these proxies. They decide the `@target-uri` an
        // agent's signature is checked against, so a merchant behind a proxy must name it.
        $trustedProxies = Env::get('UCP_TRUSTED_PROXIES');

        if ($trustedProxies !== null) {
            $frameworkConfig['trusted_proxies'] = $trustedProxies;
            $frameworkConfig['trusted_headers'] = ['x-forwarded-for', 'x-forwarded-proto', 'x-forwarded-host', 'x-forwarded-port', 'x-forwarded-prefix'];
        }

        $container->extension('framework', $frameworkConfig);

        $container->extension('ucp_sdk', [
            'protocol' => [
                'base_uri' => $baseUri,
                'primary_version' => '2026-08-25',
                'enabled_versions' => ['2026-08-25', '2026-04-08'],
            ],
            'security' => [
                'signature_policy' => $signaturePolicy,
                'response_signing_enabled' => $responseSigning,
                'platform_policy' => $platformPolicy,
                'allowed_profile_hosts' => $allowedHosts,
                'ap2_enabled' => true,
            ],
            'transport' => [
                'enabled' => ['rest', 'a2a', 'embedded', 'mcp'],
                'endpoints' => [
                    'mcp' => rtrim($baseUri, '/') . '/ucp/mcp',
                ],
                'version_endpoints' => [
                    '2026-04-08' => ['mcp' => rtrim($baseUri, '/') . '/ucp/2026-04-08/mcp'],
                ],
                'allowed_embedded_origins' => $allowedEmbeddedOrigins,
            ],
            'discovery' => [
                'profile_cache_max_age' => 300,
                'development_mode' => $devProfileFetch,
            ],
            'idempotency' => [
                'required' => Env::bool('UCP_IDEMPOTENCY_REQUIRED', false),
            ],
            'storage' => [
                'dsn' => $storageDsn,
                'encryption_secret' => Env::string('UCP_ENCRYPTION_SECRET', 'ucp-merchant-reference-encryption-key'),
            ],
            'agent_card' => [
                'name' => 'Alpine Gear Reference Merchant',
                'description' => 'Plain Symfony reference merchant implementing UCP 2026-08-25 and 2026-04-08.',
            ],
        ]);

        $services = $container->services()->defaults()->autowire()->autoconfigure();
        $services->set(MerchantStateStore::class)->args([$stateDir]);
        $services->set(DemoCatalogFixture::class);
        $services->set(DemoCatalogProvider::class);
        $services->set(DemoDiscountProvider::class);
        $services->set(DemoCartProvider::class);
        $services->set(DemoCardPaymentHandler::class);
        $services->set(DemoWalletPaymentHandler::class);
        $services->set(DemoCheckoutProvider::class)
            ->arg('$paymentHandlers', \Symfony\Component\DependencyInjection\Loader\Configurator\tagged_iterator('ucp_sdk.payment_handler'));
        $services->set(DemoOrderProvider::class);
        $services->set(DemoPermalinkProvider::class);
        $services->set(DemoLocationProvider::class);
        $services->set(DemoAskProvider::class);
        $services->set(DemoLoyaltyProvider::class);
        $services->set(DemoIdentityLinkingProvider::class);
        $services->set(DemoIdentityLinkingAuthorization::class);
        $services->set(DemoIdentityLinkingTokenVerifier::class);
        $services->set(DemoEmbeddedPageRenderer::class);
        $services->set(DemoAp2KeysProvider::class);
        $services->set(ReferenceMcpSessionStage::class);
        $services->set(ReferenceMcpController::class)->public();
        $services->set(SimulationController::class)->public();
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('@UcpSdkBundle/Resources/config/routes.php');

        $routes->add('merchant_mcp_primary', '/ucp/mcp')
            ->controller([ReferenceMcpController::class, 'handle'])
            ->methods(['POST']);

        $routes->add('merchant_mcp_2026_04_08', '/ucp/2026-04-08/mcp')
            ->controller([ReferenceMcpController::class, 'handle'])
            ->defaults(['_ucp_version' => '2026-04-08'])
            ->methods(['POST']);

        $routes->add('merchant_simulation_advance_order', '/simulation/orders/{id}/advance')
            ->controller([SimulationController::class, 'advanceOrder'])
            ->methods(['POST']);
    }
}
