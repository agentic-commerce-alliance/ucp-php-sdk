<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\V20260825;

use Ucp\Sdk\Domain\Checkout\Checkout;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Module\CheckoutModule;
use Ucp\Sdk\Protocol\Version\Checkout\CheckoutRequestReader;
use Ucp\Sdk\Protocol\Version\Checkout\CheckoutResponseWriter;
use Ucp\Sdk\Protocol\Version\Checkout\CheckoutWireStyle;
use Ucp\Sdk\Protocol\WireDecoderInterface;
use Ucp\Sdk\Protocol\WireEncoderInterface;

/**
 * Checkout wire codec of UCP 2026-08-25. `get_checkout` and `cancel_checkout` have no request
 * body: they decode to an empty object and the module reads the id from the call.
 */
final readonly class CheckoutCodec implements WireDecoderInterface, WireEncoderInterface
{
    private CheckoutRequestReader $reader;

    private CheckoutResponseWriter $writer;

    public function __construct()
    {
        $style = CheckoutWireStyle::v20260825();
        $this->reader = new CheckoutRequestReader($style);
        $this->writer = new CheckoutResponseWriter($style);
    }

    public function supports(OperationDefinition $operation): bool
    {
        return in_array($operation->name, CheckoutModule::OPERATIONS, true);
    }

    public function decode(OperationDefinition $operation, array $payload): object
    {
        return match ($operation->name) {
            CheckoutModule::CREATE => $this->reader->create($payload),
            CheckoutModule::UPDATE => $this->reader->update($payload),
            CheckoutModule::COMPLETE => $this->reader->complete($payload),
            default => new \stdClass(),
        };
    }

    public function encode(OperationDefinition $operation, object $result): array
    {
        if (! $result instanceof Checkout) {
            throw new \LogicException(sprintf('Operation "%s" must return a Checkout, got %s.', $operation->name, $result::class));
        }

        return $this->writer->write($result);
    }
}
