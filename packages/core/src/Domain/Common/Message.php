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
final class Message
{
    public function __construct(
        public readonly MessageType $type,
        public readonly string $content,
        public readonly ?string $code = null,
        public readonly ?string $path = null,
        public readonly string $contentType = 'plain',
        public readonly ?MessageSeverity $severity = null,
        public readonly ?string $presentation = null,
        public readonly ?string $imageUrl = null,
        public readonly ?string $url = null,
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

    /**
     * The error a business returns while a field it needs is missing, in the shape of the checkout
     * specification's own example. The checkout stays `incomplete`; `recoverable` tells the platform
     * it can resolve this in band by sending the field on an update.
     *
     * @param string $path JSONPath of the missing field, for example `$.buyer.email`
     */
    public static function fieldRequired(string $path, string $content): self
    {
        return new self(MessageType::Error, $content, 'field_required', $path, severity: MessageSeverity::Recoverable);
    }
}
