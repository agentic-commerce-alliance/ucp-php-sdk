<?php

declare(strict_types=1);

namespace Ucp\Sdk\Error;

/**
 * A resolved failure ready to render: the descriptor plus what this occurrence has to say.
 *
 * `$path` is the RFC 9535 JSONPath of the offending component for business messages. `$details`
 * lists further messages (schema violations) as `path`/`content` pairs.
 */
final readonly class ProtocolError
{
    /**
     * @param list<array{path: string|null, content: string}> $details
     */
    public function __construct(
        public ProtocolErrorDescriptor $descriptor,
        public string $content,
        public ?string $continueUrl = null,
        public ?string $path = null,
        public array $details = [],
    ) {
    }
}
