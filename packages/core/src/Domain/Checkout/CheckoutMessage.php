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
}
