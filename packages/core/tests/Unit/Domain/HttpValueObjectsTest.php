<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Domain;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Domain\Http\HttpResponse;
use Ucp\Sdk\Domain\Http\TransportRequest;
use Ucp\Sdk\Domain\Http\TransportResponse;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpProtocolVersion;

#[CoversClass(HttpRequest::class)]
#[CoversClass(HttpResponse::class)]
#[CoversClass(TransportRequest::class)]
#[CoversClass(TransportResponse::class)]
final class HttpValueObjectsTest extends TestCase
{
    #[Test]
    public function itCarriesARequestWithEmptyDefaults(): void
    {
        $request = new HttpRequest('GET', 'https://shop.example/.well-known/ucp');

        self::assertSame('GET', $request->method);
        self::assertSame('https://shop.example/.well-known/ucp', $request->absoluteUri);
        self::assertSame([], $request->headers);
        self::assertSame([], $request->query);
        self::assertSame('', $request->body);
    }

    #[Test]
    public function itTagsARequestWithItsTransportAndRouteVersion(): void
    {
        $http = new HttpRequest('POST', 'https://shop.example/ucp/2026-04-08/v1/carts', ['content-type' => 'application/json'], [], '{}');

        $request = new TransportRequest(Transport::Rest, $http, UcpProtocolVersion::V20260408);

        self::assertSame(Transport::Rest, $request->transport);
        self::assertSame($http, $request->request);
        self::assertSame(UcpProtocolVersion::V20260408, $request->routeVersion);
        self::assertNull((new TransportRequest(Transport::A2a, $http))->routeVersion);
    }

    #[Test]
    public function itCarriesAResponseAndWrapsItForATransport(): void
    {
        $http = new HttpResponse(201, ['content-type' => 'application/json'], '{}');

        $response = new TransportResponse(Transport::Embedded, $http);

        self::assertSame(201, $http->statusCode);
        self::assertSame(['content-type' => 'application/json'], $http->headers);
        self::assertSame('{}', $http->body);
        self::assertSame(Transport::Embedded, $response->transport);
        self::assertSame($http, $response->response);
        self::assertSame('', (new HttpResponse(204))->body);
    }
}
