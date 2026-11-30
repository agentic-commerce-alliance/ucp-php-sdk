<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol;

use Ucp\Sdk\Enum\UcpProtocolVersion;

/**
 * The facts that differ between spec releases and that code outside a pack has to branch on.
 *
 * Each field names a place where 2026-04-08 and 2026-08-25 disagree on the wire, so a stage never
 * has to ask "which version is this?" and hard-code the answer.
 */
final readonly class ProtocolSpecMetadata
{
    /**
     * @param string       $profileKeysField       the profile member that lists signing keys (`signing_keys` or `keys`)
     * @param string       $wbaSignatureShape      the web-bot-auth signature shape the version signs with
     * @param list<string> $optionalAlgorithms     algorithms the version permits beyond its required ones
     * @param string       $paymentExtensionPrefix prefix of payment-extension capability ids
     */
    public function __construct(
        public UcpProtocolVersion $version,
        public string $specUrl,
        public string $profileKeysField,
        public bool $cartUpdateIncludesId,
        public string $wbaSignatureShape,
        public array $optionalAlgorithms,
        public string $paymentExtensionPrefix,
    ) {
    }
}
