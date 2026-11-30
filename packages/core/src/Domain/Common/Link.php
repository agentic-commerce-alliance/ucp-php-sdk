<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * A labelled URL such as a privacy policy, terms of service or support page.
 */
final readonly class Link
{
    public function __construct(
        public string $type,
        public string $url,
        public ?string $title = null,
    ) {
    }
}
