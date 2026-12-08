<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\V20260408;

use Ucp\Sdk\Internal\Profile\ProfileDocumentCodec;
use Ucp\Sdk\Protocol\ProfileWireCodecInterface;

/**
 * Profile documents of UCP 2026-04-08: keys published as `signing_keys` (a `keys` member is
 * still read), and the origin of both `spec` and `schema` of every capability bound to its namespace
 * (overview, "Spec URL Binding").
 */
final class ProfileCodec implements ProfileWireCodecInterface
{
    private readonly ProfileDocumentCodec $codec;

    public function __construct()
    {
        $this->codec = new ProfileDocumentCodec('signing_keys', true, true, true);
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
