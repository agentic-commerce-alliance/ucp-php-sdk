<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

/**
 * The token endpoint's success response (RFC 6749 section 5.1).
 */
final class OAuthTokenResponse
{
    public function __construct(
        public readonly string $accessToken,
        public readonly int $expiresIn,
        public readonly ?string $refreshToken = null,
        public readonly ?string $scope = null,
        public readonly string $tokenType = 'Bearer',
    ) {
        if ($accessToken === '' || $expiresIn < 1) {
            throw new \InvalidArgumentException('A token response needs an access token and a positive lifetime.');
        }
    }

    /**
     * @return array<string, string|int>
     */
    public function toWire(): array
    {
        return array_filter([
            'access_token' => $this->accessToken,
            'token_type' => $this->tokenType,
            'expires_in' => $this->expiresIn,
            'refresh_token' => $this->refreshToken,
            'scope' => $this->scope === '' ? null : $this->scope,
        ], static fn (string|int|null $value): bool => $value !== null);
    }
}
