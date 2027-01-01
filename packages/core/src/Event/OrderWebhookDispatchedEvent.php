<?php

declare(strict_types=1);

namespace Ucp\Sdk\Event;

/**
 * An order webhook was delivered to, or given up on for, a platform endpoint.
 */
final class OrderWebhookDispatchedEvent
{
    public function __construct(
        public readonly string $orderId,
        public readonly string $eventType,
        public readonly string $endpoint,
        public readonly bool $delivered,
        public readonly int $attempts,
    ) {
    }
}
