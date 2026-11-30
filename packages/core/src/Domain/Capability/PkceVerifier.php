<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

/**
 * Verifies an RFC 7636 `S256` code challenge at the token endpoint. `plain` is deliberately not
 * implemented: the metadata advertises `S256` only.
 */
final class PkceVerifier
{
    private function __construct()
    {
    }

    /**
     * RFC 7636 section 4.2: `code_challenge = BASE64URL-ENCODE(SHA256(ASCII(code_verifier)))`.
     */
    public static function challengeFor(string $codeVerifier): string
    {
        return rtrim(strtr(base64_encode(hash('sha256', $codeVerifier, true)), '+/', '-_'), '=');
    }

    /**
     * Whether the verifier presented at the token endpoint belongs to the challenge stored at the
     * authorization endpoint. A verifier outside the section 4.1 grammar (43 to 128 unreserved
     * characters) never matches.
     */
    public static function verifyS256(string $codeVerifier, string $codeChallenge): bool
    {
        if (preg_match('/^[A-Za-z0-9._~-]{43,128}$/', $codeVerifier) !== 1) {
            return false;
        }

        return hash_equals($codeChallenge, self::challengeFor($codeVerifier));
    }
}
