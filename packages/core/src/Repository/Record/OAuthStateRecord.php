<?php

declare(strict_types=1);

namespace Ucp\Sdk\Repository\Record;

/**
 * An issued authorization code. `$code` and `$refreshToken` are plaintext here; the adapter
 * stores only a hash of the code and an encrypted refresh token.
 */
final readonly class OAuthStateRecord
{
    /**
     * @param int|null $expiresAt Unix timestamp; null lets the adapter apply its configured lifetime
     */
    public function __construct(
        public string $code,
        public string $clientId,
        public string $subject,
        public ?string $refreshToken = null,
        public ?int $expiresAt = null,
    ) {
    }
}
