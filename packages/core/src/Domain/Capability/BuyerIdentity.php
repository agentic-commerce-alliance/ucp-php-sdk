<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

/**
 * The buyer a verified user identity token stands for, as the host's
 * {@see \Ucp\Sdk\Provider\IdentityLinkingTokenVerifierInterface} reports it. Providers read it from
 * {@see \Ucp\Sdk\Kernel\RequestContext::buyerIdentity()} to act on behalf of that buyer.
 */
final class BuyerIdentity
{
    /**
     * @param string       $subject  the buyer, as the host names them in `sub`
     * @param string       $clientId the platform client the token was issued to
     * @param list<string> $scopes   the granted scopes whose per-scope policy the token satisfies
     */
    public function __construct(
        public readonly string $subject,
        public readonly string $clientId,
        public readonly array $scopes,
    ) {
    }

    public function hasScope(string $scope): bool
    {
        return in_array($scope, $this->scopes, true);
    }
}
