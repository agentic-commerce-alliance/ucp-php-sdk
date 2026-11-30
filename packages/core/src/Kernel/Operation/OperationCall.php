<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel\Operation;

/**
 * An operation invocation after a transport binding has parsed the wire request: which operation,
 * with which payload and resource id. Transport-neutral.
 */
final readonly class OperationCall
{
    /**
     * @param array<array-key, mixed> $payload
     * @param array<string, string>   $pathParams
     */
    public function __construct(
        public string $operation,
        public array $payload = [],
        public ?string $resourceId = null,
        public array $pathParams = [],
    ) {
    }
}
