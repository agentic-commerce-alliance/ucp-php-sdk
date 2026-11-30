<?php

declare(strict_types=1);

namespace Ucp\Sdk\Event;

/**
 * An order webhook was delivered to, or given up on for, a platform endpoint.
 */
final readonly class OrderWebhookDispatchedEvent
{
    public function __construct(
        public string $orderId,
        public string $eventType,
        public string $endpoint,
        public bool $delivered,
        public int $attempts,
    ) {
    }
}
