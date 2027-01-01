<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * Rich text in up to three renderings. At least one must be present.
 */
final class Description
{
    public function __construct(
        public readonly ?string $plain = null,
        public readonly ?string $html = null,
        public readonly ?string $markdown = null,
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
