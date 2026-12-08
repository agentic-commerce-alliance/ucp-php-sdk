<?php

declare(strict_types=1);

namespace Ucp\Sdk\Security;

use Ucp\Sdk\Config\SecurityConfig;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Domain\Security\AgentKeyDirectory;
use Ucp\Sdk\Domain\Security\PublicSigningKey;
use Ucp\Sdk\Domain\Security\SignatureVerificationResult;
use Ucp\Sdk\Enum\SignaturePolicy;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Repository\SignatureNonceRepositoryInterface;
use Ucp\Sdk\Security\Exception\SecurityException;
use Ucp\Sdk\Security\Exception\SignatureNonceReplayedException;
use Ucp\Sdk\Service\ClockInterface;
use Ucp\Sdk\Service\DiagnosticLoggerInterface;

/**
 * Applies the configured {@see SignaturePolicy} around {@see Rfc9421RequestVerifier}.
 *
 * - `Strict` raises the typed exception.
 * - `Log` writes a structured warning and lets the request through unverified, with the fields
 *   `error_code`, `reason`, `keyid`, `profile_uri` and `request_id`.
 * - `Off` does not look at the signature.
 *
 * A replay nonce is consumed only when the signature carries a `nonce` parameter. A signature
 * without one has no value to remember, and inventing a surrogate, such as a hash of the
 * signature bytes, rejected legitimate retries of a request (#220). A nonce seen before is
 * {@see SignatureNonceReplayedException}, answered with 429 so the agent re-signs.
 */
final class SignatureVerificationService
{
    public function __construct(
        private readonly Rfc9421RequestVerifier $verifier,
        private readonly SecurityConfig $config,
        private readonly ClockInterface $clock,
        private readonly DiagnosticLoggerInterface $logger,
        private readonly ?SignatureNonceRepositoryInterface $nonces = null,
        private readonly ?string $tenantId = null,
    ) {
    }

    /**
     * @param list<PublicSigningKey> $keys
     * @param list<string>           $unsupportedKeyIds
     *
     * @throws SecurityException under {@see SignaturePolicy::Strict} when verification fails
     */
    public function verify(
        HttpRequest $request,
        array $keys,
        array $unsupportedKeyIds = [],
        ?string $keyUri = null,
        ?string $requestId = null,
    ): SignatureVerificationResult {
        return $this->verifyResolving(
            $request,
            static fn (): AgentKeyDirectory => new AgentKeyDirectory($keyUri ?? '', $keys, $unsupportedKeyIds),
            $requestId,
        );
    }

    /**
     * Verifies against keys the closure resolves, under the same policy as the signature itself.
     *
     * Fetching a `Signature-Agent` key directory, or reading a malformed `Signature-Agent` header,
     * can fail before any signature is checked. Under {@see SignaturePolicy::Log} that failure is
     * logged and the request goes through unverified, exactly like a signature that does not
     * verify; only {@see SignaturePolicy::Strict} turns it into an error.
     *
     * @param \Closure(): AgentKeyDirectory $resolveKeys
     *
     * @throws SecurityException|UcpProtocolException under {@see SignaturePolicy::Strict} when verification fails
     */
    public function verifyResolving(HttpRequest $request, \Closure $resolveKeys, ?string $requestId = null): SignatureVerificationResult
    {
        if ($this->config->signaturePolicy === SignaturePolicy::Off) {
            return new SignatureVerificationResult(false, failureReason: 'Signature verification is disabled.');
        }

        $keyUri = null;

        try {
            $directory = $resolveKeys();
            $keyUri = $directory->uri !== '' ? $directory->uri : null;
            $result = $this->verifier->verify($request, $directory->keys, $directory->unsupportedKeyIds, $keyUri);

            return $this->consumeNonce($result);
        } catch (SecurityException|UcpProtocolException $failure) {
            if ($this->config->signaturePolicy === SignaturePolicy::Strict) {
                throw $failure;
            }

            $keyId = $this->keyIdOf($request);
            $this->logger->log('warning', 'UCP request signature verification failed.', [
                'error_code' => $failure->ucpErrorCode(),
                'reason' => $failure->getMessage(),
                'keyid' => $keyId,
                'profile_uri' => $keyUri,
                'request_id' => $requestId,
            ]);

            return new SignatureVerificationResult(
                false,
                $keyId,
                failureCode: $failure->ucpErrorCode(),
                failureReason: $failure->getMessage(),
            );
        }
    }

    private function consumeNonce(SignatureVerificationResult $result): SignatureVerificationResult
    {
        if ($result->nonce === null || $this->nonces === null) {
            return $result;
        }

        $now = $this->clock->now();
        $until = $result->expires ?? ($result->created ?? $now->getTimestamp()) + $this->config->signatureMaxLifetimeSeconds;
        $expiresAt = (new \DateTimeImmutable('@' . ($until + $this->verifier->clockSkewSeconds)));

        if (! $this->nonces->consume($result->keyUri ?? '', (string) $result->kid, $result->nonce, $expiresAt, $this->tenantId)) {
            throw new SignatureNonceReplayedException('The signature nonce was already used; sign the request again with a fresh nonce.');
        }

        return new SignatureVerificationResult(
            true,
            $result->kid,
            $result->algorithm,
            $result->label,
            $result->tag,
            $result->keyUri,
            $result->created,
            $result->expires,
            $result->nonce,
            $result->contentDigestVerified,
            true,
        );
    }

    private function keyIdOf(HttpRequest $request): ?string
    {
        try {
            foreach ($this->verifier->signatures($request) as $signature) {
                if ($signature->keyId !== null) {
                    return $signature->keyId;
                }
            }
        } catch (SecurityException) {
            return null;
        }

        return null;
    }
}
