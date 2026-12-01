<?php

declare(strict_types=1);

namespace Ucp\Sdk\Security;

use Ucp\Sdk\Domain\Security\MandateVerificationResult;
use Ucp\Sdk\Domain\Security\PublicSigningKey;
use Ucp\Sdk\Enum\SignatureAlgorithm;
use Ucp\Sdk\Security\Exception\InvalidKeyMaterialException;
use Ucp\Sdk\Service\ClockInterface;

/**
 * Verifies an AP2 mandate: an SD-JWT presentation with a Key Binding JWT
 * (`<issuer-jwt>~<disclosure>~...~<kb-jwt>`, RFC 9901).
 *
 * Checks, in order: the issuer signature against the keys supplied, `exp` and `nbf`, that every
 * disclosure is referenced by exactly one digest, the key binding signature against the key in
 * the issuer's `cnf` claim, `typ`, `sd_hash` over the presentation, and, when given, the
 * expected `aud` and `nonce`. The mandate's own claim structure (what the checkout mandate
 * contains) is AP2's business and is returned untouched in `claims`.
 *
 * Key binding is required: an SD-JWT without one proves who issued it, not who is presenting it.
 */
final class SdJwtMandateVerifier
{
    private const HASHES = ['sha-256' => 'sha256', 'sha-384' => 'sha384', 'sha-512' => 'sha512'];

    /**
     * @param int|null $keyBindingMaxAgeSeconds how old the key binding `iat` may be, null to skip the check
     */
    public function __construct(
        private readonly ClockInterface $clock,
        private readonly int $clockSkewSeconds = 60,
        private readonly ?int $keyBindingMaxAgeSeconds = 300,
        private readonly HttpMessageSigner $signer = new HttpMessageSigner(),
    ) {
    }

    /**
     * @param list<PublicSigningKey> $issuerKeys
     */
    public function verify(string $presentation, array $issuerKeys, ?string $expectedAudience = null, ?string $expectedNonce = null): MandateVerificationResult
    {
        try {
            return $this->doVerify($presentation, $issuerKeys, $expectedAudience, $expectedNonce);
        } catch (MandateRejected $rejected) {
            return MandateVerificationResult::failed($rejected->failureCode, $rejected->getMessage());
        }
    }

    /**
     * @param list<PublicSigningKey> $issuerKeys
     */
    private function doVerify(string $presentation, array $issuerKeys, ?string $expectedAudience, ?string $expectedNonce): MandateVerificationResult
    {
        $parts = explode('~', $presentation);
        if (count($parts) < 2) {
            throw MandateRejected::signature('The value is not an SD-JWT presentation.');
        }

        $keyBindingJwt = array_pop($parts);
        if ($keyBindingJwt === '') {
            throw MandateRejected::signature('The mandate carries no key binding JWT.');
        }

        $issuerJwt = array_shift($parts);
        $issuer = $this->parseJws($issuerJwt, 'issuer');
        $issuerKey = $this->verifyIssuer($issuer, $issuerKeys);
        $claims = $issuer['payload'];

        $hash = $this->hashAlgorithm($claims);
        $now = $this->clock->now()->getTimestamp();
        $this->assertLifetime($claims, $now);

        $revealed = $this->reveal($claims, $parts, $hash);
        unset($revealed['_sd_alg']);

        $holder = $this->holderKey($claims);
        $keyBinding = $this->parseJws($keyBindingJwt, 'key binding');
        if (($keyBinding['header']['typ'] ?? null) !== 'kb+jwt') {
            throw MandateRejected::signature('The key binding JWT must have typ "kb+jwt".');
        }

        $this->verifySignature($keyBinding, [$holder], 'key binding');
        $this->assertKeyBinding($keyBinding['payload'], $issuerJwt, $parts, $hash, $now, $expectedAudience, $expectedNonce);

        return new MandateVerificationResult(true, $revealed, $issuerKey->kid);
    }

    /**
     * @param array{header: array<string, mixed>, payload: array<string, mixed>, signingInput: string, signature: string} $jws
     * @param list<PublicSigningKey>                                                                                       $keys
     */
    private function verifySignature(array $jws, array $keys, string $subject): PublicSigningKey
    {
        $alg = $jws['header']['alg'] ?? null;
        // A JWT names its algorithm by the JWA name only, never by the RFC 9421 identifier.
        $algorithm = is_string($alg) ? SignatureAlgorithm::tryFrom($alg) : null;
        if ($algorithm === null) {
            throw MandateRejected::signature(sprintf('The %s JWT algorithm is not supported.', $subject));
        }

        $kid = $jws['header']['kid'] ?? null;
        foreach ($keys as $key) {
            if (($kid !== null && $key->kid !== $kid) || $key->algorithm !== $algorithm || ! $key->canVerify()) {
                continue;
            }

            if ($this->signer->verify($jws['signingInput'], $jws['signature'], $key->publicKeyPem, $algorithm)) {
                return $key;
            }
        }

        throw MandateRejected::signature(sprintf('The %s JWT signature does not verify against any available key.', $subject));
    }

    /**
     * @param array{header: array<string, mixed>, payload: array<string, mixed>, signingInput: string, signature: string} $issuer
     * @param list<PublicSigningKey>                                                                                       $keys
     */
    private function verifyIssuer(array $issuer, array $keys): PublicSigningKey
    {
        return $this->verifySignature($issuer, $keys, 'issuer');
    }

    /**
     * @return array{header: array<string, mixed>, payload: array<string, mixed>, signingInput: string, signature: string}
     */
    private function parseJws(string $jws, string $subject): array
    {
        $parts = explode('.', $jws);
        if (count($parts) !== 3) {
            throw MandateRejected::signature(sprintf('The %s JWT is not a compact JWS.', $subject));
        }

        $header = $this->json($parts[0]);
        $payload = $this->json($parts[1]);
        $signature = Base64Url::decode($parts[2]);
        if ($header === null || $payload === null || $signature === null || $signature === '') {
            throw MandateRejected::signature(sprintf('The %s JWT is not valid base64url JSON.', $subject));
        }

        return ['header' => $header, 'payload' => $payload, 'signingInput' => $parts[0] . '.' . $parts[1], 'signature' => $signature];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function json(string $encoded): ?array
    {
        $raw = Base64Url::decode($encoded);
        $decoded = $raw === null ? null : json_decode($raw, true);

        if (! is_array($decoded) || array_is_list($decoded)) {
            return null;
        }

        $object = [];
        foreach ($decoded as $name => $value) {
            $object[(string) $name] = $value;
        }

        return $object;
    }

    /**
     * @param array<string, mixed> $claims
     */
    private function hashAlgorithm(array $claims): string
    {
        $name = $claims['_sd_alg'] ?? 'sha-256';

        return is_string($name) && isset(self::HASHES[$name])
            ? self::HASHES[$name]
            : throw MandateRejected::signature('The mandate uses an unsupported _sd_alg.');
    }

    /**
     * @param array<string, mixed> $claims
     */
    private function assertLifetime(array $claims, int $now): void
    {
        $exp = $claims['exp'] ?? null;
        if ($exp !== null && ! is_int($exp)) {
            throw MandateRejected::signature('The mandate exp claim must be an integer.');
        }

        if ($exp !== null && $now > $exp + $this->clockSkewSeconds) {
            throw new MandateRejected('mandate_expired', 'The mandate has expired.');
        }

        $nbf = $claims['nbf'] ?? null;
        if ($nbf !== null && (! is_int($nbf) || $nbf > $now + $this->clockSkewSeconds)) {
            throw MandateRejected::signature('The mandate is not yet valid.');
        }
    }

    /**
     * @param array<string, mixed> $claims
     * @param list<string>         $disclosures
     *
     * @return array<string, mixed>
     */
    private function reveal(array $claims, array $disclosures, string $hash): array
    {
        $byDigest = [];
        foreach ($disclosures as $disclosure) {
            $decoded = Base64Url::decode($disclosure);
            $value = $decoded === null ? null : json_decode($decoded, true);
            if (! is_array($value) || ! array_is_list($value)) {
                throw MandateRejected::signature('A disclosure is not a JSON array.');
            }

            $digest = Base64Url::encode(hash($hash, $disclosure, true));
            if (isset($byDigest[$digest])) {
                throw MandateRejected::signature('The mandate repeats a disclosure.');
            }

            $byDigest[$digest] = $value;
        }

        $used = [];
        $revealed = $this->revealNode($claims, $byDigest, $used);
        if (count($used) !== count($byDigest)) {
            throw MandateRejected::signature('A disclosure is not referenced by any digest.');
        }

        $claimsOut = [];
        foreach ($revealed as $name => $value) {
            $claimsOut[(string) $name] = $value;
        }

        return $claimsOut;
    }

    /**
     * @param array<mixed>                $node
     * @param array<string, list<mixed>>  $byDigest
     * @param array<string, true>         $used
     *
     * @return array<mixed>
     */
    private function revealNode(array $node, array $byDigest, array &$used): array
    {
        return array_is_list($node)
            ? $this->revealList($node, $byDigest, $used)
            : $this->revealObject($node, $byDigest, $used);
    }

    /**
     * @param array<mixed>               $list
     * @param array<string, list<mixed>> $byDigest
     * @param array<string, true>        $used
     *
     * @return array<mixed>
     */
    private function revealList(array $list, array $byDigest, array &$used): array
    {
        $out = [];
        foreach ($list as $element) {
            $digest = is_array($element) && count($element) === 1 ? ($element['...'] ?? null) : null;
            if (is_string($digest)) {
                $disclosure = $this->take($digest, $byDigest, $used);
                if ($disclosure === null) {
                    continue;
                }

                if (count($disclosure) !== 2) {
                    throw MandateRejected::signature('An array element disclosure must have two members.');
                }

                $element = $disclosure[1];
            }

            $out[] = is_array($element) ? $this->revealNode($element, $byDigest, $used) : $element;
        }

        return $out;
    }

    /**
     * @param array<mixed>               $node
     * @param array<string, list<mixed>> $byDigest
     * @param array<string, true>        $used
     *
     * @return array<mixed>
     */
    private function revealObject(array $node, array $byDigest, array &$used): array
    {
        $digests = $node['_sd'] ?? [];
        unset($node['_sd']);
        if (! is_array($digests)) {
            throw MandateRejected::signature('The _sd claim must be an array of digests.');
        }

        foreach ($digests as $digest) {
            if (! is_string($digest)) {
                throw MandateRejected::signature('The _sd claim must be an array of digests.');
            }

            $disclosure = $this->take($digest, $byDigest, $used);
            if ($disclosure === null) {
                continue;
            }

            [$name, $value] = $this->objectDisclosure($disclosure);
            if (array_key_exists($name, $node)) {
                throw MandateRejected::signature('A disclosed claim collides with an existing claim.');
            }

            $node[$name] = $value;
        }

        foreach ($node as $name => $value) {
            if (is_array($value)) {
                $node[$name] = $this->revealNode($value, $byDigest, $used);
            }
        }

        return $node;
    }

    /**
     * @param list<mixed> $disclosure
     *
     * @return array{string, mixed}
     */
    private function objectDisclosure(array $disclosure): array
    {
        if (count($disclosure) !== 3 || ! is_string($disclosure[1]) || $disclosure[1] === '' || in_array($disclosure[1], ['_sd', '...'], true)) {
            throw MandateRejected::signature('An object disclosure must carry a salt, a claim name and a value.');
        }

        return [$disclosure[1], $disclosure[2]];
    }

    /**
     * @param array<string, list<mixed>> $byDigest
     * @param array<string, true>        $used
     *
     * @return list<mixed>|null
     */
    private function take(string $digest, array $byDigest, array &$used): ?array
    {
        if (isset($used[$digest])) {
            throw MandateRejected::signature('A digest is referenced more than once.');
        }

        if (! isset($byDigest[$digest])) {
            return null;
        }

        $used[$digest] = true;

        return $byDigest[$digest];
    }

    /**
     * @param array<string, mixed> $claims
     */
    private function holderKey(array $claims): PublicSigningKey
    {
        $cnf = $claims['cnf'] ?? null;
        $jwk = is_array($cnf) ? ($cnf['jwk'] ?? null) : null;
        try {
            $key = is_array($jwk) ? PublicSigningKey::tryFromJwk($jwk) : null;
        } catch (InvalidKeyMaterialException) {
            // The holder key is attacker-supplied. A key carrying private members is a rejected
            // mandate, not an internal error.
            $key = null;
        }

        return $key ?? throw MandateRejected::signature('The mandate has no usable cnf.jwk key binding key.');
    }

    /**
     * @param array<string, mixed> $payload
     * @param list<string>         $disclosures
     */
    private function assertKeyBinding(array $payload, string $issuerJwt, array $disclosures, string $hash, int $now, ?string $audience, ?string $nonce): void
    {
        $iat = $payload['iat'] ?? null;
        if (! is_int($iat) || $iat > $now + $this->clockSkewSeconds) {
            throw MandateRejected::signature('The key binding iat is missing or in the future.');
        }

        if ($this->keyBindingMaxAgeSeconds !== null && $now - $iat > $this->keyBindingMaxAgeSeconds) {
            throw MandateRejected::signature('The key binding JWT is too old.');
        }

        $signed = implode('~', [$issuerJwt, ...$disclosures]) . '~';
        $sdHash = $payload['sd_hash'] ?? null;
        if (! is_string($sdHash) || ! hash_equals(Base64Url::encode(hash($hash, $signed, true)), $sdHash)) {
            throw MandateRejected::signature('The key binding sd_hash does not match the presentation.');
        }

        if ($audience !== null && ($payload['aud'] ?? null) !== $audience) {
            throw new MandateRejected('mandate_scope_mismatch', 'The key binding audience is not this business.');
        }

        if ($nonce !== null && ($payload['nonce'] ?? null) !== $nonce) {
            throw new MandateRejected('mandate_scope_mismatch', 'The key binding nonce does not match this checkout.');
        }
    }
}
