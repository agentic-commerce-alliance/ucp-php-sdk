<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Bridge;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Domain\Http\HttpResponse;

/**
 * Converts between Symfony HTTP foundation objects and the framework-free SDK HTTP value objects.
 *
 * The absolute URI comes from the {@see RequestUriExtractorInterface} service, so a host platform
 * that rewrites the request path decides which URI the SDK starts from.
 *
 * Inject this class as a service. Constructing it yourself falls back to
 * {@see RawRequestUriExtractor} and ignores an extractor the application has put in place of
 * {@see RequestUriExtractorInterface}.
 *
 * {@see toSdkRequest()} is an instance method because it needs that extractor;
 * {@see toSymfonyResponse()} needs no collaborator and stays static.
 */
final class SymfonyHttpBridge
{
    public function __construct(
        private readonly RequestUriExtractorInterface $uris = new RawRequestUriExtractor(),
    ) {
    }

    public function toSdkRequest(Request $request, bool $includeBody = true): HttpRequest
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
            $this->uris->extract($request),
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
