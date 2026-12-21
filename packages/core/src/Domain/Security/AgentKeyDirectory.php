<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Security;

/**
 * The verification keys one URL published.
 *
 * A key this SDK cannot verify with is not dropped silently: its identifiers are kept in
 * `$unsupportedKeyIds`, so a signature that names it is reported as `algorithm_unsupported`
 * instead of `key_not_found`, which is the distinction the spec's identity algorithm draws.
 */
final class AgentKeyDirectory
{
    /**
     * @param list<PublicSigningKey> $keys
     * @param list<string>           $unsupportedKeyIds
     */
    public function __construct(
        public readonly string $uri,
        public readonly array $keys = [],
        public readonly array $unsupportedKeyIds = [],
    ) {
    }

    /**
     * @return array{keys: list<array<string, string>>}
     */
    public function toArray(): array
    {
        return [
            'keys' => array_map(static fn (PublicSigningKey $key): array => $key->toJwk(), $this->keys),
        ];
    }

    /**
     * @param array<mixed> $payload a JWKS document
     */
    public static function fromArray(string $uri, array $payload): self
    {
        $entries = $payload['keys'] ?? null;
        $keys = [];
        $unsupported = [];
        foreach (is_array($entries) ? $entries : [] as $entry) {
            if (! is_array($entry)) {
                continue;
            }

            $key = PublicSigningKey::tryFromJwk($entry);
            if ($key !== null) {
                $keys[] = $key;
                continue;
            }

            foreach (['kid'] as $member) {
                if (isset($entry[$member]) && is_string($entry[$member]) && $entry[$member] !== '') {
                    $unsupported[] = $entry[$member];
                }
            }
        }

        return new self($uri, $keys, $unsupported);
    }
}
