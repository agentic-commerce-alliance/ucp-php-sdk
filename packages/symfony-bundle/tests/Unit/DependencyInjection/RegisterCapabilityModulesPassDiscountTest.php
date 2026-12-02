<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Tests\Unit\DependencyInjection;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Kernel\Operation\OperationRegistry;
use Ucp\Sdk\Module\DiscountModule;
use Ucp\Sdk\Provider\CartProviderInterface;
use Ucp\Sdk\Symfony\DependencyInjection\RegisterCapabilityModulesPass;
use Ucp\Sdk\Symfony\DependencyInjection\UcpSdkExtension;
use Ucp\Sdk\Symfony\UcpSdkBundle;

#[CoversClass(RegisterCapabilityModulesPass::class)]
final class RegisterCapabilityModulesPassDiscountTest extends TestCase
{
    /**
     * A platform whose codes change the cart totals applies them in its cart provider, so it has
     * no discount provider and registers the module itself to advertise the capability.
     */
    #[Test]
    public function aHostRegisteredDiscountModuleAdvertisesTheCapabilityWithoutADiscountProvider(): void
    {
        $container = $this->container();
        $container->register(DiscountModule::class)->setAutoconfigured(true);

        self::assertContains(UcpCapability::Discount->value, $this->registry($container)->capabilityIds());
    }

    #[Test]
    public function withoutADiscountProviderOrModuleTheCapabilityIsNotAdvertised(): void
    {
        $capabilities = $this->registry($this->container())->capabilityIds();

        self::assertContains(UcpCapability::Cart->value, $capabilities);
        self::assertNotContains(UcpCapability::Discount->value, $capabilities);
    }

    private function container(): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.secret', 'installation-secret');
        $container->setParameter('kernel.debug', false);
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.project_dir', sys_get_temp_dir());
        $container->setParameter('kernel.cache_dir', sys_get_temp_dir());
        (new UcpSdkExtension())->load([[]], $container);
        (new UcpSdkBundle())->build($container);
        $container->register(CartProviderInterface::class)->setSynthetic(true);

        return $container;
    }

    private function registry(ContainerBuilder $container): OperationRegistry
    {
        $container->getDefinition(OperationRegistry::class)->setPublic(true);
        $container->compile();
        $container->set(CartProviderInterface::class, $this->createMock(CartProviderInterface::class));

        $registry = $container->get(OperationRegistry::class);
        self::assertInstanceOf(OperationRegistry::class, $registry);

        return $registry;
    }
}
