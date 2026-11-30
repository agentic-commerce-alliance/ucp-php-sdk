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
final readonly class ParsedSignature
{
    /**
     * @param list<CoveredComponent> $components
     */
    public function __construct(
        public string $label,
        public array $components,
        public string $signatureParams,
        public ?string $signature,
        public ?int $created,
        public ?int $expires,
        public ?string $keyId,
        public ?string $algorithm,
        public ?string $nonce,
        public ?string $tag,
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
