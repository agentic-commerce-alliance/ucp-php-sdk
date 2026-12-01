<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

/**
 * A verified authorization code exchange: the subject and scope the host granted at authorize, for
 * the client that redeemed the code.
 */
final readonly class OAuthGrant
{
    public function __construct(
        public string $subject,
        public string $clientId,
        public string $scope = '',
    ) {
    }
}
