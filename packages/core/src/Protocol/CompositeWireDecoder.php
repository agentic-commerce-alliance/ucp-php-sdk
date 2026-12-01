<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol;

use Ucp\Sdk\Kernel\Operation\OperationDefinition;

/**
 * Delegates wire decoding to the first version codec that supports the operation.
 */
final class CompositeWireDecoder implements WireDecoderInterface
{
    /**
     * @var list<WireDecoderInterface>
     */
    private readonly array $decoders;

    /**
     * @param iterable<WireDecoderInterface> $decoders
     */
    public function __construct(iterable $decoders)
    {
        $this->decoders = array_values([...$decoders]);
    }

    public function supports(OperationDefinition $operation): bool
    {
        foreach ($this->decoders as $decoder) {
            if ($decoder->supports($operation)) {
                return true;
            }
        }

        return false;
    }

    public function decode(OperationDefinition $operation, array $payload): object
    {
        foreach ($this->decoders as $decoder) {
            if ($decoder->supports($operation)) {
                return $decoder->decode($operation, $payload);
            }
        }

        throw new \LogicException(sprintf('No wire decoder supports operation "%s".', $operation->name));
    }
}
