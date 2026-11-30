<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

use Ucp\Sdk\Error\MessageSeverity;

/**
 * An error, warning or info message attached to a response.
 *
 * Errors need a `$code`, `$content` and `$severity`; warnings need `$code` and `$content` and may
 * carry a `$presentation`, `$imageUrl` and `$url`; infos need only `$content`.
 */
final readonly class Message
{
    public function __construct(
        public MessageType $type,
        public string $content,
        public ?string $code = null,
        public ?string $path = null,
        public string $contentType = 'plain',
        public ?MessageSeverity $severity = null,
        public ?string $presentation = null,
        public ?string $imageUrl = null,
        public ?string $url = null,
    ) {
        if ($type !== MessageType::Info && $code === null) {
            throw new \InvalidArgumentException('An error or warning message needs a code.');
        }

        if ($type === MessageType::Error && $severity === null) {
            throw new \InvalidArgumentException('An error message needs a severity.');
        }

        if (! in_array($contentType, ['plain', 'markdown'], true)) {
            throw new \InvalidArgumentException('A message content type is "plain" or "markdown".');
        }
    }
}
