<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol;

use Ucp\Sdk\Kernel\Operation\OperationDefinition;

/**
 * Turns a capability module's result object into the JSON-ready response body, without the
 * `ucp` envelope (the response envelope assembler adds that).
 */
interface WireEncoderInterface
{
    public function supports(OperationDefinition $operation): bool;

    /**
     * @return array<array-key, mixed>
     */
    public function encode(OperationDefinition $operation, object $result): array;
}
