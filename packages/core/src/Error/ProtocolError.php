<?php

declare(strict_types=1);

namespace Ucp\Sdk\Error;

use Ucp\Sdk\Domain\Common\Message;

/**
 * A resolved failure ready to render: the descriptor plus what this occurrence has to say.
 *
 * `$path` is the RFC 9535 JSONPath of the offending component for business messages. `$details`
 * lists further messages (schema violations) as `path`/`content` pairs. `$messages` carries a
 * business outcome's own error messages when it refused for several reasons; they replace the single
 * message built from `$content` and `$path`. `$headers` are HTTP response headers the occurrence
 * needs, such as the `WWW-Authenticate` challenge of `identity_required`.
 */
final class ProtocolError
{
    /**
     * @param list<array{path: string|null, content: string}> $details
     * @param list<Message> $messages
     * @param array<string, string> $headers
     */
    public function __construct(
        public readonly ProtocolErrorDescriptor $descriptor,
        public readonly string $content,
        public readonly ?string $continueUrl = null,
        public readonly ?string $path = null,
        public readonly array $details = [],
        public readonly array $messages = [],
        public readonly array $headers = [],
    ) {
    }
}
