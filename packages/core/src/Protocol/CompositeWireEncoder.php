<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol;

use Ucp\Sdk\Kernel\Operation\OperationDefinition;

/**
 * Delegates wire encoding to the first version codec that supports the operation.
 */
final class CompositeWireEncoder implements WireEncoderInterface
{
    /**
     * @var list<WireEncoderInterface>
     */
    private readonly array $encoders;

    /**
     * @param iterable<WireEncoderInterface> $encoders
     */
    public function __construct(iterable $encoders)
    {
        $this->encoders = array_values([...$encoders]);
    }

    public function supports(OperationDefinition $operation): bool
    {
        foreach ($this->encoders as $encoder) {
            if ($encoder->supports($operation)) {
                return true;
            }
        }

        return false;
    }

    public function encode(OperationDefinition $operation, object $result): array
    {
        foreach ($this->encoders as $encoder) {
            if ($encoder->supports($operation)) {
                return $encoder->encode($operation, $result);
            }
        }

        throw new \LogicException(sprintf('No wire encoder supports operation "%s".', $operation->name));
    }
}
