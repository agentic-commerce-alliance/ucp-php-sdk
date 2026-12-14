<?php

declare(strict_types=1);

namespace Ucp\Sdk\Security;

use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Security\Exception\SignatureInvalidException;

/**
 * Resolves one covered component to the value that goes into the signature base.
 *
 * A verifier has to rebuild the base from the components the peer said it covered, in the
 * order the peer listed them. This refuses whatever it cannot resolve rather than omitting it:
 * a base that drops a covered component still yields a signature that either matches or not,
 * and when it matches it confirms nothing about the dropped component.
 *
 * Supported component parameters are `key` (a Dictionary member, RFC 9421 section 2.1.2) and
 * `req` (the request a response answers, section 2.4). Anything else, `sf`, `bs`, `tr` or
 * `name`, changes what the value means and is refused rather than approximated.
 *
 * @internal
 */
final class SignatureComponentResolver
{
    /**
     * @param array<string, string> $headers lowercased names; when signing, the Content-Digest
     *                                       about to be sent is overlaid here
     */
    public function resolveRequest(HttpRequest $request, CoveredComponent $component, array $headers): string
    {
        $this->assertSupported($component);
        if ($component->isRequestBound()) {
            throw new SignatureInvalidException(sprintf('Component %s is only valid on a response.', $component->identifier));
        }

        return $this->resolve($request, $component, $headers);
    }

    /**
     * @param array<string, string> $responseHeaders lowercased names
     * @param array<string, string> $requestHeaders  lowercased names, used for `;req` components
     */
    public function resolveResponse(
        int $statusCode,
        array $responseHeaders,
        ?HttpRequest $request,
        array $requestHeaders,
        CoveredComponent $component,
    ): string {
        $this->assertSupported($component);

        if ($component->isRequestBound()) {
            if ($request === null) {
                throw new SignatureInvalidException(sprintf('Component %s needs the request this response answers.', $component->identifier));
            }

            return $this->resolve($request, $component, $requestHeaders);
        }

        if ($component->name === '@status') {
            return (string) $statusCode;
        }

        if (str_starts_with($component->name, '@')) {
            throw new SignatureInvalidException(sprintf('Component %s is a request component and cannot cover a response.', $component->identifier));
        }

        return $this->field($component, $responseHeaders);
    }

    private function assertSupported(CoveredComponent $component): void
    {
        if ($component->name === '' || $component->name !== strtolower($component->name)) {
            throw new SignatureInvalidException(sprintf('Component name in %s must be non-empty and lowercase.', $component->identifier));
        }

        foreach (array_keys($component->parameters) as $parameter) {
            if ($parameter !== 'req' && ! ($parameter === 'key' && ! str_starts_with($component->name, '@'))) {
                throw new SignatureInvalidException(sprintf('Component %s carries the unsupported parameter "%s".', $component->identifier, $parameter));
            }
        }

        if (array_key_exists('key', $component->parameters) && $component->key() === null) {
            throw new SignatureInvalidException(sprintf('The key parameter of %s must be a string.', $component->identifier));
        }
    }

    /**
     * @param array<string, string> $headers
     */
    private function resolve(HttpRequest $request, CoveredComponent $component, array $headers): string
    {
        if (! str_starts_with($component->name, '@')) {
            return $this->field($component, $headers);
        }

        return match ($component->name) {
            '@method' => strtoupper($request->method),
            '@target-uri' => $request->absoluteUri,
            '@authority' => $this->authority($request),
            '@scheme' => strtolower($this->uriPart($request, PHP_URL_SCHEME, '@scheme')),
            '@path' => $this->path($request),
            '@query' => '?' . (string) $this->rawQuery($request),
            '@request-target' => $this->path($request) . (($query = $this->rawQuery($request)) === null ? '' : '?' . $query),
            default => throw new SignatureInvalidException(sprintf('Unsupported signature component %s.', $component->identifier)),
        };
    }

    /**
     * @param array<string, string> $headers
     */
    private function field(CoveredComponent $component, array $headers): string
    {
        $value = $headers[$component->name] ?? null;
        if ($value === null) {
            throw new SignatureInvalidException(sprintf('Signature covers header "%s", which the message does not carry.', $component->name));
        }

        $value = trim($value);
        $key = $component->key();

        return $key === null ? $value : $this->dictionaryMember($component, $value, $key);
    }

    private function dictionaryMember(CoveredComponent $component, string $value, string $key): string
    {
        foreach (StructuredFields::splitDictionary($value) as $member) {
            // The key ends at the first "=" or ";": in `e; flag=1` the "=" belongs to the
            // parameter of the bare member `e`, not to a value of `e`.
            $end = strcspn($member, '=;');
            if (trim(substr($member, 0, $end)) !== $key) {
                continue;
            }

            // RFC 9421 section 2.1.2: the member's value serialised with its parameters, without
            // the dictionary key. A bare member is the boolean true, serialised as "?1".
            $rest = substr($member, $end);
            $serialised = str_starts_with($rest, '=') ? trim(substr($rest, 1)) : '?1' . $rest;

            return $this->normaliseParameters($serialised);
        }

        throw new SignatureInvalidException(sprintf('Dictionary member "%s" is not in header "%s".', $key, $component->name));
    }

    /**
     * Serialises a member value the strict way: whitespace runs inside an inner list collapse to
     * one space and disappear around `;`, `=` and the list brackets. Quoted strings are untouched.
     */
    private function normaliseParameters(string $value): string
    {
        $out = '';
        $quoted = false;
        $space = false;
        $length = strlen($value);
        for ($i = 0; $i < $length; ++$i) {
            $char = $value[$i];
            if ($quoted) {
                $out .= $char;
                if ($char === '\\' && $i + 1 < $length) {
                    $out .= $value[++$i];
                } elseif ($char === '"') {
                    $quoted = false;
                }

                continue;
            }

            if ($char === ' ' || $char === "\t") {
                $space = true;
                continue;
            }

            if ($space && $out !== '' && ! in_array($out[-1], ['(', ';', '='], true) && ! in_array($char, [')', ';', '='], true)) {
                $out .= ' ';
            }

            $space = false;
            $quoted = $char === '"';
            $out .= $char;
        }

        return $out;
    }

    private function authority(HttpRequest $request): string
    {
        $host = strtolower($this->uriPart($request, PHP_URL_HOST, '@authority'));
        $port = parse_url($request->absoluteUri, PHP_URL_PORT);
        $scheme = strtolower((string) parse_url($request->absoluteUri, PHP_URL_SCHEME));

        // A default port is not part of the authority: https://x:443/ and https://x/ are the
        // same origin, and a peer that omits it must produce the same base we do.
        if (! is_int($port) || ($scheme === 'https' && $port === 443) || ($scheme === 'http' && $port === 80)) {
            return $host;
        }

        return $host . ':' . $port;
    }

    private function path(HttpRequest $request): string
    {
        $path = parse_url($request->absoluteUri, PHP_URL_PATH);

        return is_string($path) && $path !== '' ? $path : '/';
    }

    private function rawQuery(HttpRequest $request): ?string
    {
        $query = parse_url($request->absoluteUri, PHP_URL_QUERY);

        return is_string($query) ? $query : null;
    }

    private function uriPart(HttpRequest $request, int $part, string $component): string
    {
        $value = parse_url($request->absoluteUri, $part);
        if (! is_string($value) || $value === '') {
            throw new SignatureInvalidException(sprintf('Signature covers "%s", but the request URI "%s" has no such part.', $component, $request->absoluteUri));
        }

        return $value;
    }
}
