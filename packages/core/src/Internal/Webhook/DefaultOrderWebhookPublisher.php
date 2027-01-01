<?php

declare(strict_types=1);

namespace Ucp\Sdk\Internal\Webhook;

use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Domain\Order\Order;
use Ucp\Sdk\Domain\Webhook\WebhookDispatchResult;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Event\OrderWebhookDispatchedEvent;
use Ucp\Sdk\Internal\Json;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Kernel\ResponseEnvelopeAssembler;
use Ucp\Sdk\Module\OrderModule;
use Ucp\Sdk\Protocol\ProtocolPackRegistry;
use Ucp\Sdk\Protocol\SchemaDirection;
use Ucp\Sdk\Provider\Extension\OrderWebhookEnricherInterface;
use Ucp\Sdk\Service\EventDispatcherInterface;
use Ucp\Sdk\Service\NullEventDispatcher;
use Ucp\Sdk\Service\OrderWebhookPublisherInterface;
use Ucp\Sdk\Service\SchemaValidatorInterface;

/**
 * Publishes an order as the document `shopping/order.json` describes, the `ucp` envelope included.
 *
 * The body is what `get_order` would return: the pack's order codec encodes it, the shared envelope
 * assembler wraps it, and the pinned schema validates the exact bytes before anything is sent.
 */
final class DefaultOrderWebhookPublisher implements OrderWebhookPublisherInterface
{
    /**
     * @param iterable<OrderWebhookEnricherInterface> $enrichers
     */
    public function __construct(
        private readonly ProtocolPackRegistry $packs,
        private readonly SchemaValidatorInterface $validator,
        private readonly WebhookDeliverer $deliverer,
        private readonly EventDispatcherInterface $events = new NullEventDispatcher(),
        private readonly iterable $enrichers = [],
    ) {
    }

    public function publish(Order $order, string $targetUrl, RuntimeConfig $config, ?string $eventId = null, ?UcpProtocolVersion $targetVersion = null, ?\DateTimeImmutable $occurredAt = null): WebhookDispatchResult
    {
        $version = $targetVersion ?? $config->protocol->primaryVersion;
        $json = Json::encode($this->document($order, $targetUrl, $config, $version));
        $this->assertValid($version, $json);

        $result = $this->deliverer->deliver($targetUrl, $json, $eventId, $config, $occurredAt);
        $this->events->dispatch(new OrderWebhookDispatchedEvent($order->id, 'order.snapshot', $targetUrl, $result->delivered, $result->attempts));

        return $result;
    }

    /**
     * @return array<array-key, mixed>
     */
    private function document(Order $order, string $targetUrl, RuntimeConfig $config, UcpProtocolVersion $version): array
    {
        $pack = $this->packs->get($version);
        $definition = OrderModule::getOrderDefinition();
        $encoder = $pack->wireEncoder();

        if (! $encoder->supports($definition)) {
            throw new \LogicException(sprintf('Protocol pack %s cannot encode orders.', $version->value));
        }

        $body = $encoder->encode($definition, $order);

        foreach ($this->enrichers as $enricher) {
            foreach ($enricher->extend($order, $version) as $name => $value) {
                if ($name !== 'ucp' && ! array_key_exists($name, $body)) {
                    $body[$name] = $value;
                }
            }
        }

        $context = new RequestContext(Transport::Rest, new HttpRequest('POST', $targetUrl), $config, bin2hex(random_bytes(8)), $version, $pack, $definition->name);

        return (new ResponseEnvelopeAssembler())->assemble($definition, $body, $context);
    }

    private function assertValid(UcpProtocolVersion $version, string $json): void
    {
        $pack = $this->packs->get($version);
        $violations = $this->validator->validate(
            $version,
            $pack->resolveOperationSchema(OrderModule::GET_ORDER, SchemaDirection::Response),
            json_decode($json, false, 512, \JSON_THROW_ON_ERROR),
        );

        if ($violations === []) {
            return;
        }

        throw new UcpProtocolException(
            ProtocolErrorCode::InternalError,
            'The order webhook document violates shopping/order.json, so it was not sent.',
            null,
            null,
            array_map(static fn ($violation): array => ['path' => $violation->path, 'content' => $violation->message], $violations),
        );
    }
}
