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
     * @param array<array-key, mixed> $payload     the payload as associative arrays, for wire decoders
     * @param array<string, string>   $pathParams
     * @param \stdClass|null          $wirePayload the same payload as decoded with JSON objects kept as
     *                                             objects; schema validation reads it when present so an
     *                                             empty `{}` member stays an object
     */
    public function __construct(
        public string $operation,
        public array $payload = [],
        public ?string $resourceId = null,
        public array $pathParams = [],
        public ?\stdClass $wirePayload = null,
    ) {
    }
}
