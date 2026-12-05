<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Webhook;

/**
 * What became of one order webhook publish.
 */
final class WebhookDispatchResult
{
    /**
     * @param string   $webhookId   the `Webhook-Id` every attempt of this publish carried
     * @param int      $attempts    deliveries tried, the first included
     * @param int|null $statusCode  the receiver's last HTTP status; null when no response arrived
     * @param string   $failure     why the last attempt failed; empty when delivered
     */
    public function __construct(
        public readonly string $webhookId,
        public readonly string $endpoint,
        public readonly bool $delivered,
        public readonly int $attempts,
        public readonly ?int $statusCode = null,
        public readonly string $failure = '',
    ) {
    }
}
