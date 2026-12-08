<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel\Pipeline;

use Ucp\Sdk\Domain\Http\TransportResponse;
use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Error\BearerChallengeException;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\Operation\OperationRegistry;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Module\IdentityLinkingModule;
use Ucp\Sdk\Provider\IdentityLinkingTokenVerifierInterface;

/**
 * Verifies the user identity token (`Authorization: Bearer`) and enforces the scopes that gate the
 * operation, as UCP identity linking requires.
 *
 * - An operation gated by a scope in `config.scopes` needs a token: without one it is refused with
 *   `401 identity_required`, with one the host cannot verify (or without a verifier at all) with
 *   `401 identity_required` and `error="invalid_token"`, and with one that lacks the scope with
 *   `403 insufficient_scope`.
 * - A token on any other operation is verified as well and refused when invalid (RFC 6750
 *   section 3.1); a valid one is passed on as {@see RequestContext::buyerIdentity()}. Without a
 *   verifier such a token is ignored and the request stays agent-authenticated.
 *
 * Runs after resolution, so the operation is known, and before idempotency, so no refusal is stored.
 * Does nothing while identity linking is not registered or not served.
 */
final class IdentityStage implements PipelineStageInterface
{
    public function __construct(
        private readonly OperationDispatchStage $dispatch,
        private readonly OperationRegistry $operations,
        private readonly ?IdentityLinkingModule $identityLinking = null,
        private readonly ?IdentityLinkingTokenVerifierInterface $verifier = null,
    ) {
    }

    public function order(): int
    {
        return StageOrder::IDENTITY;
    }

    public function process(RequestContext $context, \Closure $next): TransportResponse
    {
        $module = $this->identityLinking;

        if ($module === null || ! self::served($context)) {
            return $next($context);
        }

        $required = $this->requiredScopes($module, $context);
        $token = self::bearerToken($context);

        if ($token === null) {
            if ($required !== []) {
                throw BearerChallengeException::identityRequired($module->challengeRealm($context), $module->resourceMetadataUrl($context));
            }

            return $next($context);
        }

        if ($this->verifier === null && $required === []) {
            return $next($context);
        }

        $identity = $this->verifier?->verifyAccessToken($token, $context);

        if ($identity === null) {
            throw BearerChallengeException::identityRequired($module->challengeRealm($context), $module->resourceMetadataUrl($context), 'The access token is invalid, expired, or cannot be verified.');
        }

        if ($required !== [] && array_diff($required, $identity->scopes) !== []) {
            throw BearerChallengeException::insufficientScope($module->challengeRealm($context), $module->resourceMetadataUrl($context), $required);
        }

        return $next($context->withAttribute(RequestContext::ATTR_BUYER_IDENTITY, $identity));
    }

    /**
     * @return list<string>
     */
    private function requiredScopes(IdentityLinkingModule $module, RequestContext $context): array
    {
        $call = $this->dispatch->resolve($context);
        $definition = $call instanceof OperationCall ? $this->operations->get($call->operation) : null;

        return $definition !== null ? $module->requiredScopes($definition, $context) : [];
    }

    /**
     * The token of an `Authorization: Bearer` header (RFC 6750 section 2.1; the scheme is
     * case-insensitive), or `null` when the request carries none. The value is not checked against
     * the `b64token` syntax here: a malformed one reaches the verifier and is refused as invalid.
     */
    private static function bearerToken(RequestContext $context): ?string
    {
        $header = trim((string) $context->header('Authorization'));

        return preg_match('/^Bearer\s+(\S+)$/i', $header, $match) === 1 ? $match[1] : null;
    }

    private static function served(RequestContext $context): bool
    {
        $enabled = $context->config->protocol->enabledCapabilities;

        return $enabled === [] || in_array(UcpCapability::IdentityLinking->value, $enabled, true);
    }
}
