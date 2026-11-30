<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Bridge;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Domain\Http\HttpResponse;

/**
 * Converts between Symfony HTTP foundation objects and the framework-free SDK HTTP value objects.
 */
final class SymfonyHttpBridge
{
    public static function toSdkRequest(Request $request, bool $includeBody = true): HttpRequest
    {
        $headers = [];

        foreach ($request->headers->all() as $name => $values) {
            $filtered = array_values(array_filter($values, static fn (?string $value): bool => $value !== null));

            if ($filtered !== []) {
                $headers[(string) $name] = implode(', ', $filtered);
            }
        }

        $query = [];

        foreach ($request->query->all() as $key => $value) {
            if (is_string($value) || is_int($value) || is_float($value)) {
                $query[(string) $key] = (string) $value;
            }
        }

        return new HttpRequest(
            strtoupper($request->getMethod()),
            SymfonyPublicRequestUriResolver::rawRequestUri($request),
            $headers,
            $query,
            $includeBody ? $request->getContent() : '',
        );
    }

    public static function toSymfonyResponse(HttpResponse $response): Response
    {
        return new Response($response->body, $response->statusCode, $response->headers);
    }
}
