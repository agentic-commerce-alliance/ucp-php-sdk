<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * A labelled URL such as a privacy policy, terms of service or support page.
 */
final class Link
{
    public function __construct(
        public readonly string $type,
        public readonly string $url,
        public readonly ?string $title = null,
    ) {
    }
}
