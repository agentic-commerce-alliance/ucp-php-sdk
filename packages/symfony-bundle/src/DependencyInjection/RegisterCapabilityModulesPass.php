<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\DependencyInjection;

use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;
use Ucp\Sdk\Module\Ap2MandateModule;
use Ucp\Sdk\Module\AskModule;
use Ucp\Sdk\Module\CartModule;
use Ucp\Sdk\Module\CatalogModule;
use Ucp\Sdk\Module\CheckoutModule;
use Ucp\Sdk\Module\DiscountModule;
use Ucp\Sdk\Module\IdentityLinkingModule;
use Ucp\Sdk\Module\LocationModule;
use Ucp\Sdk\Module\LoyaltyEnrichingModule;
use Ucp\Sdk\Module\LoyaltyModule;
use Ucp\Sdk\Module\OrderModule;
use Ucp\Sdk\Module\PermalinkModule;
use Ucp\Sdk\Provider\AskProviderInterface;
use Ucp\Sdk\Provider\CartProviderInterface;
use Ucp\Sdk\Provider\CatalogProviderInterface;
use Ucp\Sdk\Provider\CheckoutProviderInterface;
use Ucp\Sdk\Provider\DiscountProviderInterface;
use Ucp\Sdk\Provider\Extension\CheckoutAp2KeysInterface;
use Ucp\Sdk\Provider\Extension\PaymentMandateVerifierInterface;
use Ucp\Sdk\Provider\IdentityLinkingAuthorizationInterface;
use Ucp\Sdk\Provider\IdentityLinkingProviderInterface;
use Ucp\Sdk\Provider\IdentityLinkingRefreshInterface;
use Ucp\Sdk\Provider\IdentityLinkingTokenVerifierInterface;
use Ucp\Sdk\Provider\LocationProviderInterface;
use Ucp\Sdk\Provider\LoyaltyProviderInterface;
use Ucp\Sdk\Provider\OrderProviderInterface;
use Ucp\Sdk\Provider\PermalinkProviderInterface;
use Ucp\Sdk\Repository\OAuthStateRepositoryInterface;
use Ucp\Sdk\Security\SdJwtMandateVerifier;
use Ucp\Sdk\Service\ClockInterface;
use Ucp\Sdk\Symfony\Bridge\OAuthAuthorizationFlow;

/**
 * Automatically wires core capability modules whenever the host application registers the
 * corresponding `Ucp\Sdk\Provider\*Interface` service, and the OAuth authorization code flow when it
 * registers an `IdentityLinkingAuthorizationInterface`. With a loyalty provider, the catalog, cart
 * and checkout modules are decorated by `LoyaltyEnrichingModule`.
 *
 * @internal
 */
final class RegisterCapabilityModulesPass implements CompilerPassInterface
{
    public const TAG_MODULE = 'ucp_sdk.capability_module';
    public const TAG_CHECKOUT_EXTENSION = 'ucp_sdk.checkout_extension';
    public const TAG_RESPONSE_SEALER = 'ucp_sdk.response_sealer';

    public function process(ContainerBuilder $container): void
    {
        $this->registerSimpleModule($container, CatalogProviderInterface::class, CatalogModule::class);
        $this->registerCartModules($container);
        $this->registerCheckoutModule($container);
        $this->registerSimpleModule($container, OrderProviderInterface::class, OrderModule::class);
        $this->registerSimpleModule($container, LocationProviderInterface::class, LocationModule::class);
        $this->registerSimpleModule($container, AskProviderInterface::class, AskModule::class);
        $this->registerSimpleModule($container, LoyaltyProviderInterface::class, LoyaltyModule::class);
        $this->registerSimpleModule($container, PermalinkProviderInterface::class, PermalinkModule::class);
        $this->registerSimpleModule($container, IdentityLinkingProviderInterface::class, IdentityLinkingModule::class);
        $this->registerAp2Module($container);
        $this->registerLoyaltyEnrichment($container);
        $this->registerOAuthAuthorizationFlow($container);
        // IdentityStage takes the verifier as an optional reference to the interface id. A service
        // that only implements the interface is found here and aliased to it.
        $this->hasService($container, IdentityLinkingTokenVerifierInterface::class);
    }

    private function registerSimpleModule(ContainerBuilder $container, string $providerInterface, string $moduleClass): void
    {
        if (! $this->hasService($container, $providerInterface) || $container->hasDefinition($moduleClass)) {
            return;
        }

        $definition = new Definition($moduleClass, [new Reference($providerInterface)]);
        $definition->addTag(self::TAG_MODULE);
        $container->setDefinition($moduleClass, $definition);
    }

    private function registerOAuthAuthorizationFlow(ContainerBuilder $container): void
    {
        if (! $this->hasService($container, IdentityLinkingAuthorizationInterface::class) || $container->hasDefinition(OAuthAuthorizationFlow::class)) {
            return;
        }

        $container->setDefinition(OAuthAuthorizationFlow::class, new Definition(OAuthAuthorizationFlow::class, [
            new Reference(IdentityLinkingAuthorizationInterface::class),
            new Reference(OAuthStateRepositoryInterface::class),
            new Reference(ClockInterface::class),
            $this->hasService($container, IdentityLinkingRefreshInterface::class) ? new Reference(IdentityLinkingRefreshInterface::class) : null,
        ]));
    }

    private function registerCartModules(ContainerBuilder $container): void
    {
        if ($this->hasService($container, DiscountProviderInterface::class) && ! $container->hasDefinition(DiscountModule::class)) {
            $discount = new Definition(DiscountModule::class);
            $discount->addTag(self::TAG_MODULE);
            $container->setDefinition(DiscountModule::class, $discount);
        }

        if (! $this->hasService($container, CartProviderInterface::class) || $container->hasDefinition(CartModule::class)) {
            return;
        }

        $args = [new Reference(CartProviderInterface::class)];

        if ($this->hasService($container, DiscountProviderInterface::class)) {
            $args[] = new Reference(DiscountProviderInterface::class);
        }

        $cart = new Definition(CartModule::class, $args);
        $cart->addTag(self::TAG_MODULE);
        $container->setDefinition(CartModule::class, $cart);
    }

    private function registerCheckoutModule(ContainerBuilder $container): void
    {
        if (! $this->hasService($container, CheckoutProviderInterface::class) || $container->hasDefinition(CheckoutModule::class)) {
            return;
        }

        $checkout = new Definition(CheckoutModule::class, [
            new Reference(CheckoutProviderInterface::class),
            new TaggedIteratorArgument(self::TAG_CHECKOUT_EXTENSION),
        ]);
        $checkout->addTag(self::TAG_MODULE);
        $container->setDefinition(CheckoutModule::class, $checkout);
    }

    private function registerAp2Module(ContainerBuilder $container): void
    {
        if (! $this->hasService($container, CheckoutAp2KeysInterface::class) || $container->hasDefinition(Ap2MandateModule::class)) {
            return;
        }

        $args = [
            new Reference(CheckoutAp2KeysInterface::class),
            new Reference(SdJwtMandateVerifier::class),
        ];

        if ($this->hasService($container, PaymentMandateVerifierInterface::class)) {
            $args['$paymentMandates'] = new Reference(PaymentMandateVerifierInterface::class);
        }

        $ap2 = new Definition(Ap2MandateModule::class, $args);
        $ap2->addTag(self::TAG_MODULE);
        $ap2->addTag(self::TAG_CHECKOUT_EXTENSION);
        $ap2->addTag(self::TAG_RESPONSE_SEALER);
        $container->setDefinition(Ap2MandateModule::class, $ap2);
    }

    /**
     * Loyalty has no endpoint of its own: it extends the catalog search and lookup, cart and checkout
     * responses. Each of those modules is decorated, so the decorator takes over its tag.
     */
    private function registerLoyaltyEnrichment(ContainerBuilder $container): void
    {
        if (! $container->hasDefinition(LoyaltyModule::class)) {
            return;
        }

        foreach ([CatalogModule::class, CartModule::class, CheckoutModule::class] as $moduleId) {
            $decoratorId = $moduleId . '.loyalty_enriching';
            if (! $container->hasDefinition($moduleId) || $container->hasDefinition($decoratorId)) {
                continue;
            }

            $decorator = new Definition(LoyaltyEnrichingModule::class, [
                new Reference($decoratorId . '.inner'),
                new Reference(LoyaltyModule::class),
            ]);
            $decorator->setDecoratedService($moduleId);
            $container->setDefinition($decoratorId, $decorator);
        }
    }

    private function hasService(ContainerBuilder $container, string $id): bool
    {
        if ($container->hasDefinition($id) || $container->hasAlias($id)) {
            return true;
        }

        foreach ($container->getDefinitions() as $serviceId => $definition) {
            if ($definition->isAbstract()) {
                continue;
            }

            // getReflectionClass() returns null for a class whose parent is not installed, such as
            // FrameworkBundle's translation extractor visitors without nikic/php-parser. class_exists()
            // would autoload it, and a missing parent is a fatal error there, not a false.
            $reflection = $container->getReflectionClass($definition->getClass() ?? $serviceId, false);

            if ($reflection !== null && $reflection->isSubclassOf($id)) {
                $container->setAlias($id, $serviceId);

                return true;
            }
        }

        return false;
    }
}
