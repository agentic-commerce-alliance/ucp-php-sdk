<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

/**
 * What the host answers to an authorization request: the buyer granted it, the buyer has to log in
 * or consent first, or the request is denied.
 */
final class OAuthAuthorizationDecision
{
    private function __construct(
        public readonly ?string $subject,
        public readonly ?string $scope,
        public readonly ?string $interactionUri,
        public readonly ?string $error,
        public readonly ?string $errorDescription,
    ) {
    }

    /**
     * @param string      $subject the buyer the tokens will act for, as the host identifies them
     * @param string|null $scope   the granted scope; null grants the requested scope
     */
    public static function granted(string $subject, ?string $scope = null): self
    {
        if ($subject === '') {
            throw new \InvalidArgumentException('A granted authorization needs a subject.');
        }

        return new self($subject, $scope, null, null, null);
    }

    /**
     * Sends the buyer to `$uri`, the host's login or consent page.
     */
    public static function interactionRequired(string $uri): self
    {
        if ($uri === '' || preg_match('/[\x00-\x1f\x7f]/', $uri) === 1) {
            throw new \InvalidArgumentException('An interaction redirect needs a destination without control characters.');
        }

        return new self(null, null, $uri, null, null);
    }

    /**
     * Returns `$error` to the client's `redirect_uri` (RFC 6749 section 4.1.2.1).
     */
    public static function denied(string $error = 'access_denied', ?string $description = null): self
    {
        if (preg_match('/^[\x20-\x21\x23-\x5b\x5d-\x7e]+$/', $error) !== 1) {
            throw new \InvalidArgumentException('An OAuth error code is a non-empty string of printable ASCII without quote or backslash.');
        }

        return new self(null, null, null, $error, $description);
    }

    public function isGranted(): bool
    {
        return $this->subject !== null;
    }

    public function requiresInteraction(): bool
    {
        return $this->interactionUri !== null;
    }
}
