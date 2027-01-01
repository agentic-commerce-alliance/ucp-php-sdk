<?php

declare(strict_types=1);

namespace Ucp\Sdk\Service;

use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Order\Order;
use Ucp\Sdk\Domain\Webhook\WebhookDispatchResult;
use Ucp\Sdk\Enum\UcpProtocolVersion;

/**
 * Sends the full order entity to the platform's `webhook_url` as a signed UCP order event.
 */
interface OrderWebhookPublisherInterface
{
    /**
     * @param string                    $targetUrl     the platform's `webhook_url` from its order capability config
     * @param string|null               $eventId       a UUID to use as `Webhook-Id`; generated when null
     * @param UcpProtocolVersion|null   $targetVersion the version to encode for; the primary version when null
     * @param \DateTimeImmutable|null   $occurredAt    when the event happened, sent as `Webhook-Timestamp`; now when null.
     *                                                 Pass the original `$eventId` and `$occurredAt` to send the
     *                                                 same event again: platforms deduplicate and order by them
     *
     * @throws \Ucp\Sdk\Security\Exception\SecurityException when the URL is not a safe target
     * @throws \Ucp\Sdk\Error\UcpProtocolException           when no active signing key exists or the document violates its schema
     */
    public function publish(Order $order, string $targetUrl, RuntimeConfig $config, ?string $eventId = null, ?UcpProtocolVersion $targetVersion = null, ?\DateTimeImmutable $occurredAt = null): WebhookDispatchResult;
}
