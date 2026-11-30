<?php

declare(strict_types=1);

namespace Ucp\Example\Bootstrap;

use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel as BaseKernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Ucp\Sdk\Symfony\UcpSdkBundle;

/**
 * Minimal plain-Symfony UCP integration (~60 lines total).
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

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => self::env('APP_SECRET', 'ucp-bootstrap-dev-secret'),
            'handle_all_throwables' => true,
        ]);

        $container->extension('ucp_sdk', [
            'protocol' => [
                'base_uri' => self::env('UCP_BASE_URI', 'http://127.0.0.1:8080'),
                'primary_version' => '2026-08-25',
                'enabled_versions' => ['2026-08-25'],
            ],
            'security' => [
                'signature_policy' => 'log',
                'platform_policy' => 'all',
            ],
            'discovery' => [
                'development_mode' => self::env('UCP_PROFILE_FETCHING_DEV_MODE', '0') === '1',
            ],
            'storage' => [
                'dsn' => 'sqlite:///' . $this->getProjectDir() . '/var/ucp.sqlite',
            ],
        ]);

        $services = $container->services()->defaults()->autowire()->autoconfigure();
        $services->set(MinimalCatalogProvider::class);
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->import('@UcpSdkBundle/Resources/config/routes.php');
    }

    public static function env(string $name, string $default): string
    {
        $value = getenv($name);

        if (is_string($value) && $value !== '') {
            return $value;
        }

        $fallback = $_ENV[$name] ?? $_SERVER[$name] ?? null;

        return is_string($fallback) && $fallback !== '' ? $fallback : $default;
    }
}
