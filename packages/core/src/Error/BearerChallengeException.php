<?php

declare(strict_types=1);

namespace Ucp\Sdk\Error;

/**
 * `identity_required` or `insufficient_scope` with the `WWW-Authenticate: Bearer` challenge UCP
 * identity linking requires on both (RFC 6750 section 3): `realm` is the business's issuer, and
 * `resource_metadata` points at the RFC 9728 protected resource metadata.
 *
 * The kernel raises it for the scopes it gates. A provider that gates a custom scope throws it too.
 */
final class BearerChallengeException extends UcpProtocolException
{
    private function __construct(
        ProtocolErrorCode $errorCode,
        string $message,
        public readonly string $challenge,
    ) {
        parent::__construct($errorCode, $message);
    }

    /**
     * `401 identity_required`. Without `$invalidTokenDescription` no token was presented, so the
     * challenge carries no `error` (RFC 6750 section 3.1); with it, the token was invalid, expired or
     * could not be verified, and the challenge carries `error="invalid_token"`.
     */
    public static function identityRequired(string $realm, string $resourceMetadata, ?string $invalidTokenDescription = null, string $message = ''): self
    {
        $params = ['realm' => $realm];

        if ($invalidTokenDescription !== null) {
            $params['error'] = 'invalid_token';
            $params['error_description'] = $invalidTokenDescription;
        }

        $params['resource_metadata'] = $resourceMetadata;

        return new self(ProtocolErrorCode::IdentityRequired, $message, self::challenge($params));
    }

    /**
     * `403 insufficient_scope`. `$requiredScopes` is the full set the operation requires, not only the
     * missing ones, so the platform can ask for exactly what it lacks.
     *
     * @param non-empty-list<string> $requiredScopes
     */
    public static function insufficientScope(string $realm, string $resourceMetadata, array $requiredScopes, string $message = ''): self
    {
        return new self(ProtocolErrorCode::InsufficientScope, $message !== '' ? $message : 'This operation requires scopes: ' . implode(', ', $requiredScopes), self::challenge([
            'realm' => $realm,
            'error' => 'insufficient_scope',
            'scope' => implode(' ', $requiredScopes),
            'resource_metadata' => $resourceMetadata,
        ]));
    }

    /**
     * @param array<string, string> $params
     */
    private static function challenge(array $params): string
    {
        $pairs = [];

        foreach ($params as $name => $value) {
            $pairs[] = sprintf('%s="%s"', $name, addcslashes($value, '"\\'));
        }

        return 'Bearer ' . implode(', ', $pairs);
    }
}
