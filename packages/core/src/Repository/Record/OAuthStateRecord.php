<?php

declare(strict_types=1);

namespace Ucp\Sdk\Repository\Record;

/**
 * An issued authorization code. `$code` and `$refreshToken` are plaintext here; the adapter
 * stores only a hash of the code and an encrypted refresh token.
 */
final class OAuthStateRecord
{
    /**
     * @param int|null $expiresAt Unix timestamp; null lets the adapter apply its configured lifetime
     */
    public function __construct(
        public readonly string $code,
        public readonly string $clientId,
        public readonly string $subject,
        public readonly ?string $refreshToken = null,
        public readonly ?int $expiresAt = null,
    ) {
    }
}
