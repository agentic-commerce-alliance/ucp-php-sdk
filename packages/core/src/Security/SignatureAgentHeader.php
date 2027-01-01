<?php

declare(strict_types=1);

namespace Ucp\Sdk\Security;

use Ucp\Sdk\Security\Exception\SignatureInvalidException;

/**
 * Reads the `Signature-Agent` dictionary a Web Bot Auth or UCP agent sends:
 * `sig1="https://agent.example/.well-known/jwks.json";type=jwks_uri`.
 *
 * The member key is the label of the signature it belongs to. This only parses; deciding
 * whether the URL may be fetched is the job of {@see UrlSafetyValidator}.
 */
final class SignatureAgentHeader
{
    /**
     * @return array<string, array{url: string, type: ?string}> label to the URL and `type` parameter
     *
     * @throws SignatureInvalidException when the header is not a dictionary of strings
     */
    public static function parse(string $header): array
    {
        $entries = [];
        foreach (StructuredFields::splitDictionary($header) as $member) {
            if (preg_match('/^([a-z*][a-z0-9_.*-]*)=("(?:[^"\\\\]|\\\\.)*")(.*)$/s', $member, $matches) !== 1) {
                throw new SignatureInvalidException('Signature-Agent must be a dictionary of strings.');
            }

            $parameters = StructuredFields::parseParameters(trim($matches[3]));
            $type = $parameters['type'] ?? null;

            $entries[$matches[1]] = [
                'url' => (string) StructuredFields::unquote($matches[2]),
                'type' => is_string($type) ? (StructuredFields::unquote($type) ?? $type) : null,
            ];
        }

        return $entries;
    }
}
