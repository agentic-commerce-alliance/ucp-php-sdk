<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

/**
 * A `grant_type=refresh_token` request (RFC 6749 section 6) from a client the bundle has already
 * authenticated.
 */
final class OAuthRefreshRequest
{
    /**
     * @param string|null $scope the scope the client asked for, or `null` for the scope originally
     *                            granted. It may only narrow that scope.
     */
    public function __construct(
        #[\SensitiveParameter]
        public readonly string $refreshToken,
        public readonly string $clientId,
        public readonly ?string $scope = null,
    ) {
    }
}
