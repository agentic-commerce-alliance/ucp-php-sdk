<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

/**
 * A verified authorization code exchange: the subject and scope the host granted at authorize, for
 * the client that redeemed the code.
 */
final class OAuthGrant
{
    public function __construct(
        public readonly string $subject,
        public readonly string $clientId,
        public readonly string $scope = '',
    ) {
    }
}
