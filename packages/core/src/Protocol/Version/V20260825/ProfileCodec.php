<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\V20260825;

use Ucp\Sdk\Internal\Profile\ProfileDocumentCodec;
use Ucp\Sdk\Protocol\ProfileWireCodecInterface;

/**
 * Profile documents of UCP 2026-08-25: keys under `keys`, and every entity `schema` URL bound to
 * the entity's namespace (overview, "Namespace Governance").
 */
final class ProfileCodec implements ProfileWireCodecInterface
{
    private readonly ProfileDocumentCodec $codec;

    public function __construct()
    {
        $this->codec = new ProfileDocumentCodec('keys', true);
    }

    public function decode(array $document): object
    {
        return $this->codec->decode($document);
    }

    public function encode(object $profile): array
    {
        return $this->codec->encode($profile);
    }
}
