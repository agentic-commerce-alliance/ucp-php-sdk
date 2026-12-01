<?php

declare(strict_types=1);

namespace Ucp\Sdk\Error;

/**
 * A resolved failure ready to render: the descriptor plus what this occurrence has to say.
 *
 * `$path` is the RFC 9535 JSONPath of the offending component for business messages. `$details`
 * lists further messages (schema violations) as `path`/`content` pairs.
 */
final class ProtocolError
{
    /**
     * @param list<array{path: string|null, content: string}> $details
     */
    public function __construct(
        public readonly ProtocolErrorDescriptor $descriptor,
        public readonly string $content,
        public readonly ?string $continueUrl = null,
        public readonly ?string $path = null,
        public readonly array $details = [],
    ) {
    }
}
