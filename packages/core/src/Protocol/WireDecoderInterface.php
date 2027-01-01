<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol;

use Ucp\Sdk\Kernel\Operation\OperationDefinition;

/**
 * Turns a decoded JSON request payload into the command object a capability module executes.
 */
interface WireDecoderInterface
{
    public function supports(OperationDefinition $operation): bool;

    /**
     * @param array<array-key, mixed> $payload
     */
    public function decode(OperationDefinition $operation, array $payload): object;
}
