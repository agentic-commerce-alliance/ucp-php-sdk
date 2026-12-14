<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel\Operation;

/**
 * An operation invocation after a transport binding has parsed the wire request: which operation,
 * with which payload and resource id. Transport-neutral.
 */
final class OperationCall
{
    /**
     * @param array<array-key, mixed> $payload     the payload as associative arrays, for wire decoders
     * @param array<string, string>   $pathParams
     * @param \stdClass|null          $wirePayload the same payload as decoded with JSON objects kept as
     *                                             objects; schema validation reads it when present so an
     *                                             empty `{}` member stays an object
     */
    public function __construct(
        public readonly string $operation,
        public readonly array $payload = [],
        public readonly ?string $resourceId = null,
        public readonly array $pathParams = [],
        public readonly ?\stdClass $wirePayload = null,
    ) {
    }
}
