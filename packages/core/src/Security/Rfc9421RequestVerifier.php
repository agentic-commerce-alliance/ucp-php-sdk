<?php

declare(strict_types=1);

namespace Ucp\Sdk\Security;

use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Domain\Security\PublicSigningKey;
use Ucp\Sdk\Domain\Security\SignatureVerificationResult;
use Ucp\Sdk\Enum\SignatureAlgorithm;
use Ucp\Sdk\Security\Exception\DigestMismatchException;
use Ucp\Sdk\Security\Exception\KeyNotFoundException;
use Ucp\Sdk\Security\Exception\MissingSignatureException;
use Ucp\Sdk\Security\Exception\SecurityException;
use Ucp\Sdk\Security\Exception\SignatureInvalidException;
use Ucp\Sdk\Security\Exception\UnsupportedAlgorithmException;
use Ucp\Sdk\Service\ClockInterface;

/**
 * Verifies the RFC 9421 signatures on an incoming request against keys the caller supplies.
 *
 * Follows the UCP Identity Resolution Algorithm: every labelled signature is tried on its own,
 * a signature that cannot be used is skipped rather than failing the request, and the request
 * is rejected only when none authenticates. When nothing does, the typed exception of the first
 * signature that was skipped is raised, so the peer learns the first reason it can act on.
 *
 * The signature base is rebuilt strictly from the peer's covered component list and
 * `@signature-params` is taken verbatim. The ECDSA encoding accepted is fixed-width `r || s`
 * only. `created` and `expires` are optional; freshness is enforced for whichever is present.
 *
 * Fetching the key set is not done here.
 * {@see \Ucp\Sdk\Kernel\Pipeline\SignatureVerificationStage} passes the `keys[]` of the
 * `UCP-Agent` profile; {@see self::signatures()} and {@see SignatureAgentHeader::parse()} stay for
 * a caller that resolves keys some other way.
 */
final class Rfc9421RequestVerifier
{
    public const WEB_BOT_AUTH_TAG = 'web-bot-auth';

    /**
     * @param bool $enforceUcpCoverage require the component set the UCP spec mandates; turned
     *                                 off only to verify the published RFC 9421 vectors, whose
     *                                 covered lists predate UCP
     */
    public function __construct(
        private readonly ClockInterface $clock,
        private readonly int $maxLifetimeSeconds = 300,
        public readonly int $clockSkewSeconds = 60,
        private readonly bool $enforceUcpCoverage = true,
        private readonly SignatureHeaderParser $parser = new SignatureHeaderParser(),
        private readonly SignatureComponentResolver $resolver = new SignatureComponentResolver(),
        private readonly HttpMessageSigner $signer = new HttpMessageSigner(),
        private readonly ContentDigestService $digests = new ContentDigestService(),
    ) {
    }

    /**
     * @return non-empty-list<ParsedSignature>
     *
     * @throws MissingSignatureException when the request carries no signature at all
     */
    public function signatures(HttpRequest $request): array
    {
        return $this->parser->parse(self::lowercaseHeaders($request->headers));
    }

    /**
     * @param list<PublicSigningKey> $keys              keys published at {@see $keyUri}
     * @param list<string>           $unsupportedKeyIds identifiers of keys that were published but cannot be used
     *
     * @throws SecurityException when no signature authenticates the request
     */
    public function verify(HttpRequest $request, array $keys, array $unsupportedKeyIds = [], ?string $keyUri = null): SignatureVerificationResult
    {
        $headers = self::lowercaseHeaders($request->headers);
        $first = null;

        foreach ($this->parser->parse($headers) as $signature) {
            try {
                return $this->verifyOne($request, $headers, $signature, $keys, $unsupportedKeyIds, $keyUri);
            } catch (SecurityException $skipped) {
                $first ??= $skipped;
            }
        }

        throw $first;
    }

    /**
     * @param array<string, string>  $headers
     * @param list<PublicSigningKey> $keys
     * @param list<string>           $unsupportedKeyIds
     */
    private function verifyOne(
        HttpRequest $request,
        array $headers,
        ParsedSignature $signature,
        array $keys,
        array $unsupportedKeyIds,
        ?string $keyUri,
    ): SignatureVerificationResult {
        if ($signature->tag !== null && $signature->tag !== self::WEB_BOT_AUTH_TAG) {
            throw new MissingSignatureException(sprintf('Signature "%s" carries the tag "%s", which this verifier does not handle.', $signature->label, $signature->tag));
        }

        if ($signature->signature === null) {
            throw new MissingSignatureException(sprintf('Signature-Input names "%s" but the Signature header has no such member.', $signature->label));
        }

        $this->assertWebBotAuthParameters($signature);
        if ($this->enforceUcpCoverage) {
            $this->assertCoverage($request, $headers, $signature);
        }

        $key = $this->resolveKey($signature, $keys, $unsupportedKeyIds);
        $algorithm = $this->assertAlgorithm($signature, $key);
        $this->assertFresh($signature);
        $digestVerified = $this->verifyContentDigest($request, $headers, $signature);

        $lines = [];
        foreach ($signature->components as $component) {
            $lines[] = [$component->identifier, $this->resolver->resolveRequest($request, $component, $headers)];
        }

        $base = SignatureBase::render($lines, $signature->signatureParams);
        if (! $this->signer->verify($base, $signature->signature, $key->publicKeyPem, $algorithm)) {
            throw new SignatureInvalidException(sprintf('Signature "%s" does not verify against key "%s".', $signature->label, $key->kid));
        }

        return new SignatureVerificationResult(
            true,
            $key->kid,
            $algorithm,
            $signature->label,
            $signature->tag,
            $keyUri,
            $signature->created,
            $signature->expires,
            $signature->nonce,
            $digestVerified,
        );
    }

    private function assertWebBotAuthParameters(ParsedSignature $signature): void
    {
        if ($signature->tag !== self::WEB_BOT_AUTH_TAG) {
            return;
        }

        if ($signature->created === null || $signature->expires === null) {
            throw new SignatureInvalidException('A web-bot-auth signature must carry both created and expires.');
        }
    }

    /**
     * @param array<string, string> $headers
     */
    private function assertCoverage(HttpRequest $request, array $headers, ParsedSignature $signature): void
    {
        $required = ['"@method"', '"@authority"', '"@path"'];

        if (parse_url($request->absoluteUri, PHP_URL_QUERY) !== null) {
            $required[] = '"@query"';
        }

        foreach (['ucp-agent', 'idempotency-key'] as $header) {
            if (isset($headers[$header])) {
                $required[] = '"' . $header . '"';
            }
        }

        if (isset($headers['signature-agent'])) {
            $required[] = sprintf('"signature-agent";key="%s"', $signature->label);
        }

        if ($request->body !== '') {
            $required[] = '"content-digest"';
            $required[] = '"content-type"';
        }

        foreach ($required as $identifier) {
            if (! $signature->covers($identifier)) {
                throw new SignatureInvalidException(sprintf('coverage_insufficient: signature "%s" does not cover %s.', $signature->label, $identifier));
            }
        }
    }

    /**
     * @param list<PublicSigningKey> $keys
     * @param list<string>           $unsupportedKeyIds
     */
    private function resolveKey(ParsedSignature $signature, array $keys, array $unsupportedKeyIds): PublicSigningKey
    {
        $keyId = $signature->keyId ?? throw new SignatureInvalidException('The signature carries no keyid.');
        $webBotAuth = $signature->tag === self::WEB_BOT_AUTH_TAG;

        $matched = null;
        foreach ($keys as $key) {
            if ($key->thumbprint === $keyId || (! $webBotAuth && $key->kid === $keyId)) {
                $matched = $key;
                break;
            }
        }

        if ($matched === null) {
            if (in_array($keyId, $unsupportedKeyIds, true)) {
                throw new UnsupportedAlgorithmException(sprintf('Key "%s" uses an algorithm this implementation does not support.', $keyId));
            }

            throw new KeyNotFoundException(sprintf('Key "%s" is not in the key set.', $keyId));
        }

        if (! $matched->canVerify()) {
            throw new KeyNotFoundException(sprintf('Key "%s" is not usable for verification.', $keyId));
        }

        return $matched;
    }

    private function assertAlgorithm(ParsedSignature $signature, PublicSigningKey $key): SignatureAlgorithm
    {
        if ($signature->algorithm === null) {
            return $key->algorithm;
        }

        $declared = SignatureAlgorithm::tryFromIdentifier($signature->algorithm)
            ?? throw new UnsupportedAlgorithmException(sprintf('Signature algorithm "%s" is not supported.', $signature->algorithm));

        if ($declared !== $key->algorithm) {
            throw new SignatureInvalidException(sprintf('Signature algorithm "%s" does not match key "%s".', $signature->algorithm, $key->kid));
        }

        return $declared;
    }

    private function assertFresh(ParsedSignature $signature): void
    {
        $now = $this->clock->now()->getTimestamp();

        if ($signature->created !== null && $signature->created > $now + $this->clockSkewSeconds) {
            throw new SignatureInvalidException('The signature was created in the future.');
        }

        if ($signature->expires !== null) {
            if ($now > $signature->expires + $this->clockSkewSeconds) {
                throw new SignatureInvalidException('The signature has expired.');
            }

            if ($signature->created !== null && $signature->expires - $signature->created > $this->maxLifetimeSeconds) {
                throw new SignatureInvalidException('The signature lifetime exceeds the configured maximum.');
            }

            return;
        }

        if ($signature->created !== null && $now - $signature->created > $this->maxLifetimeSeconds) {
            throw new SignatureInvalidException('The signature is older than the configured maximum lifetime.');
        }
    }

    /**
     * @param array<string, string> $headers
     */
    private function verifyContentDigest(HttpRequest $request, array $headers, ParsedSignature $signature): bool
    {
        $covered = $signature->covers('"content-digest"');

        if ($request->body !== '' && ! $covered) {
            throw new DigestMismatchException('The request has a body but the signature does not cover content-digest.');
        }

        if (! $covered) {
            return false;
        }

        $this->digests->verify($headers['content-digest'] ?? '', $request->body);

        return true;
    }

    /**
     * @param array<string, string> $headers
     *
     * @return array<string, string>
     */
    private static function lowercaseHeaders(array $headers): array
    {
        $lowered = [];
        foreach ($headers as $name => $value) {
            $lowered[strtolower($name)] = $value;
        }

        return $lowered;
    }
}
