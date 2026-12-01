<?php

declare(strict_types=1);

namespace Ucp\Sdk\Security;

use Ucp\Sdk\Domain\Security\ManagedSigningKey;
use Ucp\Sdk\Domain\Security\MandateVerificationResult;
use Ucp\Sdk\Domain\Security\PublicSigningKey;
use Ucp\Sdk\Enum\SignatureAlgorithm;

/**
 * Signs and verifies `ap2.merchant_authorization`, a JWS with detached content.
 *
 * The payload is the checkout without its `ap2` member, canonicalised with JCS (RFC 8785); the
 * signing input is `base64url(header) . "." . base64url(payload)` and the value sent is
 * `header..signature`. The header is part of the signing input so that an attacker cannot swap
 * `alg` without invalidating the signature.
 */
final class DetachedJwsSigner
{
    public function __construct(
        private readonly JcsCanonicalizer $jcs = new JcsCanonicalizer(),
        private readonly HttpMessageSigner $signer = new HttpMessageSigner(),
    ) {
    }

    /**
     * @param \stdClass|array<array-key, mixed>|string $checkout the checkout as an object, array or JSON text
     */
    public function sign(\stdClass|array|string $checkout, ManagedSigningKey $key): string
    {
        $header = Base64Url::encode(json_encode(
            ['alg' => $key->algorithm->value, 'kid' => $key->kid],
            JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
        ));

        $signingInput = $header . '.' . Base64Url::encode($this->payload($checkout));

        return $header . '..' . Base64Url::encode($this->signer->sign($signingInput, $key));
    }

    /**
     * @param \stdClass|array<array-key, mixed>|string $checkout
     * @param list<PublicSigningKey>                   $keys
     */
    public function verify(string $jws, \stdClass|array|string $checkout, array $keys): MandateVerificationResult
    {
        $fail = static fn (string $reason): MandateVerificationResult => MandateVerificationResult::failed('merchant_authorization_invalid', $reason);

        $parts = explode('.', $jws);
        $header = $this->parseHeader($parts);
        if (is_string($header)) {
            return $fail($header);
        }

        [$algorithm, $kid] = $header;
        $signature = Base64Url::decode($parts[2]);
        if ($signature === null) {
            return $fail('The JWS header or signature is not valid base64url JSON.');
        }

        foreach ($keys as $key) {
            if ($key->kid !== $kid || ! $key->canVerify()) {
                continue;
            }

            if ($key->algorithm !== $algorithm) {
                return $fail('The JWS algorithm does not match the key.');
            }

            $signingInput = $parts[0] . '.' . Base64Url::encode($this->payload($checkout));
            if (! $this->signer->verify($signingInput, $signature, $key->publicKeyPem, $algorithm)) {
                return $fail('The JWS signature does not verify.');
            }

            return new MandateVerificationResult(true, [], $key->kid);
        }

        return $fail(sprintf('No key "%s" is available to verify the authorization.', $kid));
    }

    /**
     * @param list<string> $parts
     *
     * @return array{SignatureAlgorithm, string}|string the algorithm and key id, or the reason it is unusable
     */
    private function parseHeader(array $parts): array|string
    {
        if (count($parts) !== 3 || $parts[1] !== '' || $parts[0] === '' || $parts[2] === '') {
            return 'The value is not a detached JWS of the form header..signature.';
        }

        $headerJson = Base64Url::decode($parts[0]);
        $header = $headerJson === null ? null : json_decode($headerJson, true);
        if (! is_array($header)) {
            return 'The JWS header or signature is not valid base64url JSON.';
        }

        return $this->algorithmAndKeyId($header);
    }

    /**
     * @param array<array-key, mixed> $header
     *
     * @return array{SignatureAlgorithm, string}|string the algorithm and key id, or the reason it is unusable
     */
    private function algorithmAndKeyId(array $header): array|string
    {
        $alg = $header['alg'] ?? null;
        $kid = $header['kid'] ?? null;
        if (! is_string($alg) || ! is_string($kid) || $kid === '') {
            return 'The JWS header must carry string alg and kid members.';
        }

        if (isset($header['crit']) || isset($header['b64'])) {
            return 'The JWS header uses an extension this verifier does not implement.';
        }

        // A JWS names its algorithm by the JWA name only, never by the RFC 9421 identifier.
        $algorithm = SignatureAlgorithm::tryFrom($alg);
        if ($algorithm === null) {
            return sprintf('The JWS algorithm "%s" is not supported.', $alg);
        }

        return [$algorithm, $kid];
    }

    /**
     * @param \stdClass|array<array-key, mixed>|string $checkout
     */
    private function payload(\stdClass|array|string $checkout): string
    {
        if (is_string($checkout)) {
            $checkout = json_decode($checkout, false, 512, JSON_THROW_ON_ERROR);
        }

        if ($checkout instanceof \stdClass) {
            $checkout = clone $checkout;
            unset($checkout->ap2);
        } elseif (is_array($checkout)) {
            unset($checkout['ap2']);
        }

        return $this->jcs->canonicalize($checkout);
    }
}
