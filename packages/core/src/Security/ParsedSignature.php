<?php

declare(strict_types=1);

namespace Ucp\Sdk\Security;

/**
 * One labelled signature from `Signature-Input` paired with its `Signature` bytes.
 *
 * `$signatureParams` is the member value exactly as the peer sent it, covered list and
 * parameters included. It is the last line of the signature base and is never rebuilt from the
 * parsed fields, because re-serialising could reorder or normalise a parameter and verify a
 * different message than the one that was signed.
 *
 * @internal
 */
final class ParsedSignature
{
    /**
     * @param list<CoveredComponent> $components
     */
    public function __construct(
        public readonly string $label,
        public readonly array $components,
        public readonly string $signatureParams,
        public readonly ?string $signature,
        public readonly ?int $created,
        public readonly ?int $expires,
        public readonly ?string $keyId,
        public readonly ?string $algorithm,
        public readonly ?string $nonce,
        public readonly ?string $tag,
    ) {
    }

    public function covers(string $identifier): bool
    {
        foreach ($this->components as $component) {
            if ($component->identifier === $identifier) {
                return true;
            }
        }

        return false;
    }
}
