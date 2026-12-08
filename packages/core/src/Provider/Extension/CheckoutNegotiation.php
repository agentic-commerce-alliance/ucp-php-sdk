<?php

declare(strict_types=1);

namespace Ucp\Sdk\Provider\Extension;

use Ucp\Sdk\Domain\Common\JsonObject;
use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * Whether a capability is in the negotiated intersection of the request in flight. Names are the
 * wire spelling of the bound protocol version, so the AP2 capability resolves to either id.
 */
final class CheckoutNegotiation
{
    public static function isNegotiated(RequestContext $context, UcpCapability $capability): bool
    {
        $negotiated = $context->attribute(RequestContext::ATTR_NEGOTIATED_CAPABILITIES);
        if ($negotiated instanceof JsonObject) {
            $negotiated = $negotiated->members;
        }

        return is_array($negotiated)
            && array_key_exists($context->requirePack()->mapCapabilityName($capability), $negotiated);
    }
}
