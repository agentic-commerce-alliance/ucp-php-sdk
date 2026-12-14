<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\Checkout;

use Ucp\Sdk\Domain\Checkout\Checkout;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Module\CheckoutModule;
use Ucp\Sdk\Protocol\Version\Shared\AbstractCommonCodec;
use Ucp\Sdk\Protocol\WireDecoderInterface;
use Ucp\Sdk\Protocol\WireEncoderInterface;

/**
 * Shared checkout wire codec. Concrete version codecs only pass their {@see CheckoutWireStyle} and
 * their common codec.
 *
 * `get_checkout` and `cancel_checkout` have no request body: they decode to an empty object and
 * the module reads the id from the call.
 */
abstract class AbstractCheckoutCodec implements WireDecoderInterface, WireEncoderInterface
{
    private readonly CheckoutRequestReader $reader;

    private readonly CheckoutResponseWriter $writer;

    public function __construct(CheckoutWireStyle $style, AbstractCommonCodec $common)
    {
        $this->reader = new CheckoutRequestReader($style, $common);
        $this->writer = new CheckoutResponseWriter($style, $common);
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
