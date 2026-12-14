<?php

declare(strict_types=1);

namespace Ucp\Sdk\Module;

use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Kernel\Operation\CapabilityModuleInterface;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * The loyalty seam for modules this package does not own. It decorates the module that serves
 * catalog, cart or checkout and, for the operations loyalty extends, adds the `loyalty` map to the
 * wire response after the inner module ran. Nothing in the kernel or in the decorated module
 * changes; wiring this class in place of the inner one in the registry is the whole integration.
 *
 * It works on the wire payload, not on the inner module's types: an object result is encoded with
 * the bound protocol pack's own encoder first, so every version's response shape is respected.
 */
final class LoyaltyEnrichingModule implements CapabilityModuleInterface
{
    /**
     * Capabilities whose responses `dev.ucp.common.loyalty` extends.
     */
    private const EXTENDED = [
        UcpCapability::CatalogSearch,
        UcpCapability::CatalogLookup,
        UcpCapability::Cart,
        UcpCapability::Checkout,
    ];

    /**
     * @var array<string, OperationDefinition>
     */
    private array $definitions = [];

    public function __construct(
        private readonly CapabilityModuleInterface $inner,
        private readonly LoyaltyModule $loyalty,
    ) {
        foreach ($inner->operations() as $definition) {
            $this->definitions[$definition->name] = $definition;
        }
    }

    public function capabilities(): array
    {
        return array_values(array_unique([...$this->inner->capabilities(), ...$this->loyalty->capabilities()]));
    }

    public function operations(): array
    {
        return $this->inner->operations();
    }

    public function execute(OperationCall $call, object|array $command, RequestContext $context): object|array
    {
        $result = $this->inner->execute($call, $command, $context);

        $definition = $this->definitions[$call->operation] ?? null;
        if ($definition === null || ! $this->isExtended($definition) || ! $this->isEnabled($context)) {
            return $result;
        }

        if (is_object($result)) {
            $pack = $context->requirePack();
            $encoder = $pack->wireEncoder();
            if (! $encoder->supports($definition)) {
                return $result;
            }

            $result = $encoder->encode($definition, $result);
        }

        return $this->loyalty->enrich($call, $result, $context);
    }

    private function isExtended(OperationDefinition $definition): bool
    {
        foreach (self::EXTENDED as $capability) {
            if ($definition->capability === $capability->value) {
                return true;
            }
        }

        return false;
    }

    private function isEnabled(RequestContext $context): bool
    {
        $enabled = $context->config->protocol->enabledCapabilities;

        return $enabled === [] || in_array(UcpCapability::Loyalty->value, $enabled, true);
    }
}
