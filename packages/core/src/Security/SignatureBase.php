<?php

declare(strict_types=1);

namespace Ucp\Sdk\Security;

/**
 * Renders the RFC 9421 section 2.5 signature base.
 *
 * @internal
 */
final class SignatureBase
{
    /**
     * @param list<array{string, string}> $lines            component identifier and resolved value, in covered order
     * @param string                      $signatureParams  the `@signature-params` value, verbatim
     */
    public static function render(array $lines, string $signatureParams): string
    {
        $base = '';
        foreach ($lines as [$identifier, $value]) {
            $base .= $identifier . ': ' . $value . "\n";
        }

        return $base . '"@signature-params": ' . $signatureParams;
    }
}
