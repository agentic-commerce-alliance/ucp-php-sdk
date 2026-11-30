<?php

declare(strict_types=1);

namespace Ucp\Sdk\Security;

use Ucp\Sdk\Security\Exception\DigestMismatchException;

/**
 * Computes and verifies `Content-Digest` (RFC 9530).
 *
 * The header is a Structured Fields dictionary of byte sequences, `sha-256=:<base64>:`. A sender
 * may list several algorithms; a recipient verifies the ones it knows and ignores the rest
 * (RFC 9530 section 2), but must not accept a header from which it verified nothing.
 *
 * @internal
 */
final class ContentDigestService
{
    private const ALGORITHMS = [
        'sha-256' => 'sha256',
        'sha-512' => 'sha512',
    ];

    public function compute(string $body, string $algorithm = 'sha-256'): string
    {
        $hash = self::ALGORITHMS[$algorithm] ?? throw new \InvalidArgumentException(sprintf('Unsupported digest algorithm "%s".', $algorithm));

        return sprintf('%s=:%s:', $algorithm, base64_encode(hash($hash, $body, true)));
    }

    /**
     * @throws DigestMismatchException when a supported digest differs, or none is supported
     */
    public function verify(string $header, string $body): void
    {
        $verified = 0;
        foreach (explode(',', $header) as $member) {
            if (preg_match('/^\s*([a-z][a-z0-9_.*-]*)\s*=\s*:([A-Za-z0-9+\/]*={0,2}):\s*$/', $member, $matches) !== 1) {
                throw new DigestMismatchException('Content-Digest is not a dictionary of byte sequences.');
            }

            $hash = self::ALGORITHMS[$matches[1]] ?? null;
            if ($hash === null) {
                continue;
            }

            $expected = base64_decode($matches[2], true);
            if ($expected === false || ! hash_equals(hash($hash, $body, true), $expected)) {
                throw new DigestMismatchException(sprintf('Content-Digest %s does not match the request body.', $matches[1]));
            }

            ++$verified;
        }

        if ($verified === 0) {
            throw new DigestMismatchException('Content-Digest carries no algorithm this implementation can verify.');
        }
    }
}
