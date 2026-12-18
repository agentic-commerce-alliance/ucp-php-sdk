<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Checkout;

/**
 * One entry of `ucp.payment_handlers[<name>]` on a response (`payment_handler.json#/$defs/response_schema`).
 */
final class PaymentHandlerDescriptor
{
    /**
     * @param string                    $name                reverse-DNS name the descriptor is keyed under
     * @param string                    $id                  handler instance id that `payment.instruments[*].handler_id` refers to
     * @param array<string, mixed>      $config              handler configuration
     * @param list<AvailablePaymentInstrument> $availableInstruments empty when every instrument is available
     */
    public function __construct(
        public readonly string $name,
        public readonly string $id,
        public readonly string $version,
        public readonly ?string $spec = null,
        public readonly ?string $schema = null,
        public readonly array $config = [],
        public readonly array $availableInstruments = [],
    ) {
        if (trim($name) === '' || trim($id) === '') {
            throw new \InvalidArgumentException('A payment handler descriptor needs a name and an id.');
        }
    }

    /**
     * @return array<string, mixed>
     */
    public function toWire(): array
    {
        $wire = ['id' => $this->id, 'version' => $this->version];
        foreach (['spec' => $this->spec, 'schema' => $this->schema] as $key => $value) {
            if ($value !== null) {
                $wire[$key] = $value;
            }
        }
        if ($this->config !== []) {
            $wire['config'] = $this->config;
        }
        if ($this->availableInstruments !== []) {
            $wire['available_instruments'] = array_map(static fn (AvailablePaymentInstrument $instrument): array => $instrument->toWire(), $this->availableInstruments);
        }

        return $wire;
    }
}
