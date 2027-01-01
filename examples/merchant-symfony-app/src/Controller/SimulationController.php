<?php

declare(strict_types=1);

namespace Ucp\Example\Merchant\Controller;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Ucp\Example\Merchant\Env;
use Ucp\Example\Merchant\Provider\DemoOrderProvider;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Internal\Json;
use Ucp\Sdk\Service\OrderWebhookPublisherInterface;

/**
 * Conformance helper endpoint (`POST /simulation/orders/{id}/advance`) to advance an order's
 * fulfillment status and optionally publish a live signed RFC 9421 order webhook.
 */
final class SimulationController
{
    public function __construct(
        private readonly DemoOrderProvider $orders,
        private readonly OrderWebhookPublisherInterface $webhookPublisher,
        private readonly RuntimeConfig $config,
    ) {
    }

    public function advanceOrder(Request $request, string $id): Response
    {
        $expectedSecret = Env::get('SIMULATION_SECRET');
        $providedSecret = (string) $request->headers->get('X-Simulation-Secret', '');

        // Fails closed: without a configured secret anyone could fabricate order events and make
        // the merchant sign webhooks to a URL of their choosing.
        if ($expectedSecret === null || ! hash_equals($expectedSecret, $providedSecret)) {
            return new Response(Json::encode(['error' => 'forbidden']), Response::HTTP_FORBIDDEN, ['Content-Type' => 'application/json']);
        }

        $payload = json_decode($request->getContent(), true);
        $eventType = is_array($payload) && is_string($payload['event_type'] ?? null) ? $payload['event_type'] : 'shipped';
        $webhookUrl = is_array($payload) && is_string($payload['webhook_url'] ?? null) ? $payload['webhook_url'] : null;
        $specVersion = is_array($payload) && is_string($payload['spec_version'] ?? null) ? UcpProtocolVersion::tryFrom($payload['spec_version']) : null;

        $order = $this->orders->advanceFulfillment($id, $eventType);

        if ($order === null) {
            return new Response(Json::encode(['error' => 'order_not_found']), Response::HTTP_NOT_FOUND, ['Content-Type' => 'application/json']);
        }

        $result = [
            'order_id' => $order->id,
            'event_type' => $eventType,
            'events_count' => count($order->events),
        ];

        if ($webhookUrl !== null && $webhookUrl !== '') {
            $dispatch = $this->webhookPublisher->publish($order, $webhookUrl, $this->config, null, $specVersion);
            $result['webhook'] = [
                'event_id' => $dispatch->webhookId,
                'status_code' => $dispatch->statusCode,
                'delivered' => $dispatch->delivered,
                'attempts' => $dispatch->attempts,
            ];
        }

        return new Response(Json::encode($result), Response::HTTP_OK, ['Content-Type' => 'application/json']);
    }
}
