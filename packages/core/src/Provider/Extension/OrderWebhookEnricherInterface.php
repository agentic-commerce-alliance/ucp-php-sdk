<?php

declare(strict_types=1);

namespace Ucp\Sdk\Provider\Extension;

use Ucp\Sdk\Domain\Order\Order;
use Ucp\Sdk\Enum\UcpProtocolVersion;

/**
 * Adds platform-specific members to an outgoing order webhook, tagged by the integration.
 *
 * The publisher merges the result underneath the SDK's own members: a key the order document
 * already has, and the reserved `ucp` key, are never overwritten.
 */
interface OrderWebhookEnricherInterface
{
    /**
     * @return array<string, mixed> extra top-level members of the order document
     */
    public function extend(Order $order, UcpProtocolVersion $version): array;
}
