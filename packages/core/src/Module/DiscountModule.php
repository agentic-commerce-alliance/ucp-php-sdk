<?php

declare(strict_types=1);

namespace Ucp\Sdk\Module;

use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Kernel\Operation\CapabilityModuleInterface;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * Advertises the discount capability. The capability is an extension of the cart and checkout
 * schemas (`discounts.codes` in the request, `discounts.applied` in the response) and defines no
 * operation of its own, so this module registers none: the cart module resolves codes through
 * `DiscountProviderInterface` when a host provides one.
 */
final readonly class DiscountModule implements CapabilityModuleInterface
{
    public function capabilities(): array
    {
        return [UcpCapability::Discount->value];
    }

    public function operations(): array
    {
        return [];
    }

    public function execute(OperationCall $call, object|array $command, RequestContext $context): never
    {
        throw new \LogicException(sprintf('The discount capability has no operations, "%s" cannot be routed to it.', $call->operation));
    }
}
