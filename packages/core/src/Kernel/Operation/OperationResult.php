<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel\Operation;

use Ucp\Sdk\Enum\UcpResponseStatus;

/**
 * The outcome of an operation: the full response body (envelope included) and its HTTP status.
 * A business error is a result with status `Error` and HTTP 200.
 */
final readonly class OperationResult
{
    /**
     * @param array<array-key, mixed> $body
     */
    public function __construct(
        public OperationDefinition $definition,
        public array $body,
        public int $httpStatus = 200,
        public UcpResponseStatus $status = UcpResponseStatus::Success,
    ) {
    }
}
