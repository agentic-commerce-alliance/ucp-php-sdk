<?php

declare(strict_types=1);

namespace Ucp\Sdk\Security;

/**
 * Unpadded base64url (RFC 4648 section 5), as JWS, JWK and SD-JWT use it.
 *
 * @internal
 */
final class Base64Url
{
    public static function encode(string $raw): string
    {
        return rtrim(strtr(base64_encode($raw), '+/', '-_'), '=');
    }

    /**
     * @return string|null null when the input is not strictly valid unpadded base64url
     */
    public static function decode(string $encoded): ?string
    {
        if (preg_match('/^[A-Za-z0-9_-]*$/', $encoded) !== 1 || strlen($encoded) % 4 === 1) {
            return null;
        }

        $decoded = base64_decode(strtr($encoded, '-_', '+/'), true);

        return $decoded === false ? null : $decoded;
    }
}
