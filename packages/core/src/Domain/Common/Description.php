<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * Rich text in up to three renderings. At least one must be present.
 */
final readonly class Description
{
    public function __construct(
        public ?string $plain = null,
        public ?string $html = null,
        public ?string $markdown = null,
    ) {
        if ($plain === null && $html === null && $markdown === null) {
            throw new \InvalidArgumentException('A description needs a plain, html or markdown rendering.');
        }
    }

    public static function plain(string $text): self
    {
        return new self($text);
    }
}
