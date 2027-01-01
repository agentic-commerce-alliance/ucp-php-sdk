<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * A labelled URL such as a privacy policy, terms of service or support page.
 */
final class Link
{
    /**
     * @param string|null $id stable identifier of the link, sent from 2026-08-25 on; 2026-04-08 does not define it
     */
    public function __construct(
        public readonly string $type,
        public readonly string $url,
        public readonly ?string $title = null,
        public readonly ?string $id = null,
    ) {
    }
}
