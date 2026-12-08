<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Tests\Unit\DependencyInjection;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Checkout\PaymentHandlerDescriptor;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Kernel\PaymentHandlerSourceInterface;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Provider\PaymentHandlerInterface;
use Ucp\Sdk\Provider\PaymentProcessorInterface;
use Ucp\Sdk\Symfony\DependencyInjection\UcpSdkExtension;

#[CoversClass(UcpSdkExtension::class)]
final class UcpSdkExtensionPaymentHandlerTest extends TestCase
{
    #[Test]
    public function aDescriptorOnlyHandlerAndAProcessorAreBothPublished(): void
    {
        $wallet = $this->createMock(PaymentHandlerInterface::class);
        $wallet->method('descriptor')->willReturn(new PaymentHandlerDescriptor('com.example.wallet', 'wallet', '2026-08-25'));
        $card = $this->createMock(PaymentProcessorInterface::class);
        $card->method('descriptor')->willReturn(new PaymentHandlerDescriptor('com.example.card', 'card', '2026-08-25'));

        $container = new ContainerBuilder();
        $container->setParameter('kernel.secret', 'installation-secret');
        $container->setParameter('kernel.debug', false);
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.project_dir', sys_get_temp_dir());
        $container->setParameter('kernel.cache_dir', sys_get_temp_dir());
        (new UcpSdkExtension())->load([[]], $container);
        $container->setDefinition('wallet_handler', (new Definition(PaymentHandlerInterface::class))->setSynthetic(true)->setAutoconfigured(true));
        $container->setDefinition('card_handler', (new Definition(PaymentProcessorInterface::class))->setSynthetic(true)->setAutoconfigured(true));
        $container->getAlias(PaymentHandlerSourceInterface::class)->setPublic(true);
        $container->compile();
        $container->set('wallet_handler', $wallet);
        $container->set('card_handler', $card);

        $source = $container->get(PaymentHandlerSourceInterface::class);
        self::assertInstanceOf(PaymentHandlerSourceInterface::class, $source);

        $handlers = $source->handlersFor(new RequestContext(Transport::Rest, new HttpRequest('GET', 'https://shop.example/ucp/v1/checkout-sessions/c1'), RuntimeConfig::builder('https://shop.example')->build(), 'req-1'));

        self::assertSame(['com.example.wallet', 'com.example.card'], array_keys($handlers->toArray()));
    }
}
