<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Checkout;

/**
 * One entry of `messages` (`common/types/message.json`): an error, warning or info message.
 */
final readonly class CheckoutMessage
{
    /**
     * @param string               $type  `error`, `warning` or `info`
     * @param array<string, mixed> $extra members only some message types carry (`presentation`, `url`, ...)
     */
    public function __construct(
        public string $type,
        public string $content,
        public ?string $code = null,
        public ?string $path = null,
        public ?string $contentType = null,
        public ?string $severity = null,
        public array $extra = [],
    ) {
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
        return new self('error', $content, 'field_required', $path, severity: 'recoverable');
    }
}
