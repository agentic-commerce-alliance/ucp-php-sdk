<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * A finer-grained consent within a purpose (`shopping/buyer_consent.json`, `$defs/consent_segment`,
 * 2026-08-25 only), keyed by reverse-DNS name.
 */
final class ConsentSegment
{
    /**
     * @param string|null $source      `business` or `platform`
     * @param list<Link>  $links
     */
    public function __construct(
        public readonly string $key,
        public readonly bool $granted,
        public readonly ?string $source = null,
        public readonly ?string $description = null,
        public readonly array $links = [],
    ) {
        if (trim($key) === '') {
            throw new \InvalidArgumentException('A consent segment needs a key.');
        }
    }
}
