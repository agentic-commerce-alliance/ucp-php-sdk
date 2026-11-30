<?php

declare(strict_types=1);

namespace Ucp\Sdk\Security;

use Ucp\Sdk\Security\Exception\MissingSignatureException;
use Ucp\Sdk\Security\Exception\SignatureInvalidException;

/**
 * Reads `Signature-Input` and `Signature` (RFC 9421 section 4) into labelled signatures.
 *
 * @internal
 */
final class SignatureHeaderParser
{
    private const LABEL = '[a-z*][a-z0-9_.*-]*';

    /**
     * @param array<string, string> $headers lowercased header names
     *
     * @return non-empty-list<ParsedSignature>
     *
     * @throws MissingSignatureException  when `Signature-Input` is absent
     * @throws SignatureInvalidException  when a header is structurally malformed
     */
    public function parse(array $headers): array
    {
        $input = $headers['signature-input'] ?? null;
        if ($input === null || trim($input) === '') {
            throw new MissingSignatureException('The request carries no Signature-Input header.');
        }

        $signatures = $this->parseSignatures($headers['signature'] ?? '');

        $parsed = [];
        foreach (StructuredFields::splitDictionary($input) as $member) {
            $parsed[] = $this->parseMember($member, $signatures);
        }

        if ($parsed === []) {
            throw new MissingSignatureException('The request carries no Signature-Input header.');
        }

        return $parsed;
    }

    public static function parseComponent(string $item): CoveredComponent
    {
        $pattern = '/^"((?:[^"\\\\]|\\\\.)*)"((?:;[a-z*][a-z0-9_.*-]*(?:=(?:"(?:[^"\\\\]|\\\\.)*"|[^;\s"]+))?)*)$/';
        if (preg_match($pattern, $item, $matches) !== 1) {
            throw new SignatureInvalidException(sprintf('Malformed covered component %s.', $item));
        }

        return new CoveredComponent($matches[1], StructuredFields::parseParameters($matches[2]), $item);
    }

    /**
     * @return array<string, string> label to raw signature bytes
     */
    private function parseSignatures(string $header): array
    {
        if (trim($header) === '') {
            return [];
        }

        $signatures = [];
        foreach (StructuredFields::splitDictionary($header) as $member) {
            if (preg_match('/^(' . self::LABEL . ')=:([A-Za-z0-9+\/]*={0,2}):$/', $member, $matches) !== 1) {
                throw new SignatureInvalidException('The Signature header is not a dictionary of byte sequences.');
            }

            $bytes = base64_decode($matches[2], true);
            if ($bytes === false) {
                throw new SignatureInvalidException('The Signature header carries invalid base64.');
            }

            $signatures[$matches[1]] = $bytes;
        }

        return $signatures;
    }

    /**
     * @param array<string, string> $signatures
     */
    private function parseMember(string $member, array $signatures): ParsedSignature
    {
        if (preg_match('/^(' . self::LABEL . ')=(\(.*)$/s', $member, $matches) !== 1) {
            throw new SignatureInvalidException('Signature-Input must be a dictionary of inner lists.');
        }

        [, $label, $value] = $matches;
        $close = $this->closingParenthesis($value);
        $components = [];
        foreach (StructuredFields::splitInnerList(substr($value, 1, $close - 1)) as $item) {
            $components[] = self::parseComponent($item);
        }

        $parameters = StructuredFields::parseParameters(substr($value, $close + 1));

        return new ParsedSignature(
            $label,
            $components,
            $value,
            $signatures[$label] ?? null,
            $this->integer($parameters, 'created'),
            $this->integer($parameters, 'expires'),
            $this->string($parameters, 'keyid'),
            $this->string($parameters, 'alg'),
            $this->string($parameters, 'nonce'),
            $this->string($parameters, 'tag'),
        );
    }

    private function closingParenthesis(string $value): int
    {
        $quoted = false;
        $length = strlen($value);
        for ($i = 1; $i < $length; ++$i) {
            if ($quoted) {
                if ($value[$i] === '\\') {
                    ++$i;
                } elseif ($value[$i] === '"') {
                    $quoted = false;
                }
            } elseif ($value[$i] === '"') {
                $quoted = true;
            } elseif ($value[$i] === ')') {
                return $i;
            }
        }

        throw new SignatureInvalidException('Signature-Input has an unterminated covered component list.');
    }

    /**
     * @param array<string, string|true> $parameters
     */
    private function integer(array $parameters, string $name): ?int
    {
        $value = $parameters[$name] ?? null;
        if ($value === null) {
            return null;
        }

        if (! is_string($value) || preg_match('/^\d{1,15}$/', $value) !== 1) {
            throw new SignatureInvalidException(sprintf('Signature parameter "%s" must be an integer.', $name));
        }

        return (int) $value;
    }

    /**
     * @param array<string, string|true> $parameters
     */
    private function string(array $parameters, string $name): ?string
    {
        $value = $parameters[$name] ?? null;
        if ($value === null) {
            return null;
        }

        $string = is_string($value) ? StructuredFields::unquote($value) : null;
        if ($string === null) {
            throw new SignatureInvalidException(sprintf('Signature parameter "%s" must be a string.', $name));
        }

        return $string;
    }
}
