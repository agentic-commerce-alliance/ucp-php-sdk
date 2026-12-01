<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

/**
 * An authorization request whose client and `redirect_uri` the host has accepted.
 */
final readonly class OAuthAuthorizationRequest
{
    /**
     * @param string      $scope the requested scope, space-separated; empty when none was requested
     * @param string|null $state the client's `state`, returned to it unchanged
     */
    public function __construct(
        public string $clientId,
        public string $redirectUri,
        public string $scope = '',
        public ?string $state = null,
    ) {
    }
}
