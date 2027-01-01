<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol;

/**
 * Reads and writes profile documents (`/.well-known/ucp`) in one spec version's wire shape.
 */
interface ProfileWireCodecInterface
{
    /**
     * @param array<array-key, mixed> $document
     */
    public function decode(array $document): object;

    /**
     * @return array<array-key, mixed>
     */
    public function encode(object $profile): array;
}
