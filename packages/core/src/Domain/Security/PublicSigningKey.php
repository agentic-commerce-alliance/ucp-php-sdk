<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Security;

use Ucp\Sdk\Enum\SignatureAlgorithm;
use Ucp\Sdk\Security\EcPublicKeyPem;
use Ucp\Sdk\Security\Ed25519KeyCodec;
use Ucp\Sdk\Security\Exception\InvalidKeyMaterialException;
use Ucp\Sdk\Security\Exception\SecurityException;
use Ucp\Sdk\Security\Exception\UnsupportedAlgorithmException;
use Ucp\Sdk\Security\JwkThumbprint;

/**
 * A verification key as a peer publishes it, parsed from a JWK.
 *
 * Open vocabularies are tolerated: a `kty`, `crv` or `alg` this SDK has no implementation for
 * makes {@see self::tryFromJwk()} return null rather than invalidate the set around it.
 */
final class PublicSigningKey
{
    private const PRIVATE_JWK_MEMBERS = ['d', 'p', 'q', 'dp', 'dq', 'qi', 'oth', 'k'];

    /**
     * @param list<string>|null     $keyOps `key_ops` as published, null when absent
     * @param array<string, string> $jwk    the public members as published
     */
    public function __construct(
        public readonly string $kid,
        public readonly SignatureAlgorithm $algorithm,
        public readonly string $publicKeyPem,
        public readonly string $thumbprint,
        public readonly string $use = 'sig',
        public readonly ?array $keyOps = null,
        public readonly array $jwk = [],
    ) {
    }

    /**
     * Whether the key may be used to verify: `use` is not `enc`, and `key_ops`, when present,
     * lists `verify`.
     */
    public function canVerify(): bool
    {
        if ($this->use === 'enc') {
            return false;
        }

        return $this->keyOps === null || in_array('verify', $this->keyOps, true);
    }

    /**
     * @return array<string, string>
     */
    public function toJwk(): array
    {
        return $this->jwk;
    }

    /**
     * @param array<mixed> $entry
     */
    public static function tryFromJwk(array $entry): ?self
    {
        self::assertNoPrivateMaterial($entry);

        try {
            return self::fromJwk($entry);
        } catch (SecurityException) {
            return null;
        }
    }

    /**
     * @param array<mixed> $entry
     *
     * @throws UnsupportedAlgorithmException when the key type, curve or algorithm is not implemented
     * @throws InvalidKeyMaterialException   when the members are malformed or carry private material
     */
    public static function fromJwk(array $entry): self
    {
        self::assertNoPrivateMaterial($entry);

        $kty = self::member($entry, 'kty');
        $curve = self::member($entry, 'crv');
        $alg = self::optionalMember($entry, 'alg');

        $algorithm = self::resolveAlgorithm($kty, $curve, $alg);
        $x = self::member($entry, 'x');
        $y = $algorithm === SignatureAlgorithm::Ed25519 ? null : self::member($entry, 'y');

        $pem = $algorithm === SignatureAlgorithm::Ed25519
            ? (new Ed25519KeyCodec())->publicKeyToPem(self::decodeOkp($x))
            : EcPublicKeyPem::fromCoordinates($curve, $x, (string) $y);

        $public = ['kty' => $kty, 'crv' => $curve, 'x' => $x];
        if ($y !== null) {
            $public['y'] = $y;
        }

        $thumbprint = (new JwkThumbprint())->compute($public);
        $kid = self::optionalMember($entry, 'kid') ?? $thumbprint;
        $use = self::optionalMember($entry, 'use') ?? 'sig';
        $keyOps = self::keyOps($entry);

        $jwk = ['kid' => $kid] + $public + ['alg' => $algorithm->value, 'use' => $use];

        return new self($kid, $algorithm, $pem, $thumbprint, $use, $keyOps, $jwk);
    }

    private static function resolveAlgorithm(string $kty, string $curve, ?string $alg): SignatureAlgorithm
    {
        $byCurve = match ([$kty, $curve]) {
            ['EC', 'P-256'] => SignatureAlgorithm::Es256,
            ['EC', 'P-384'] => SignatureAlgorithm::Es384,
            ['OKP', 'Ed25519'] => SignatureAlgorithm::Ed25519,
            default => throw new UnsupportedAlgorithmException(sprintf('Key type "%s" on curve "%s" is not supported.', $kty, $curve)),
        };

        if ($alg === null) {
            return $byCurve;
        }

        $declared = SignatureAlgorithm::tryFromIdentifier($alg)
            ?? throw new UnsupportedAlgorithmException(sprintf('Key algorithm "%s" is not supported.', $alg));

        if ($declared !== $byCurve) {
            throw new InvalidKeyMaterialException(sprintf('Key algorithm "%s" does not match curve "%s".', $alg, $curve));
        }

        return $declared;
    }

    private static function decodeOkp(string $x): string
    {
        $decoded = base64_decode(strtr($x, '-_', '+/'), true);
        if ($decoded === false || strlen($decoded) !== 32) {
            throw new InvalidKeyMaterialException('An Ed25519 "x" member must be 32 base64url bytes.');
        }

        return $decoded;
    }

    /**
     * @param array<mixed> $entry
     */
    private static function assertNoPrivateMaterial(array $entry): void
    {
        foreach (self::PRIVATE_JWK_MEMBERS as $member) {
            if (array_key_exists($member, $entry)) {
                throw new InvalidKeyMaterialException(sprintf('A published key must not carry the private member "%s".', $member));
            }
        }
    }

    /**
     * @param array<mixed> $entry
     */
    private static function member(array $entry, string $name): string
    {
        return self::optionalMember($entry, $name)
            ?? throw new InvalidKeyMaterialException(sprintf('Key member "%s" is required.', $name));
    }

    /**
     * @param array<mixed> $entry
     */
    private static function optionalMember(array $entry, string $name): ?string
    {
        $value = $entry[$name] ?? null;
        if ($value === null) {
            return null;
        }

        if (! is_string($value) || trim($value) === '') {
            throw new InvalidKeyMaterialException(sprintf('Key member "%s" must be a non-empty string.', $name));
        }

        return $value;
    }

    /**
     * @param array<mixed> $entry
     *
     * @return list<string>|null
     */
    private static function keyOps(array $entry): ?array
    {
        if (! array_key_exists('key_ops', $entry)) {
            return null;
        }

        $ops = $entry['key_ops'];
        if (! is_array($ops)) {
            throw new InvalidKeyMaterialException('Key member "key_ops" must be an array.');
        }

        $list = [];
        foreach ($ops as $op) {
            if (is_string($op)) {
                $list[] = $op;
            }
        }

        return $list;
    }
}
