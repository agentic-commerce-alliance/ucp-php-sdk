<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Tests\Unit\Bridge;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\Exception\TransportException;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Symfony\Bridge\SymfonyDiscoveryHttpClient;

#[CoversClass(SymfonyDiscoveryHttpClient::class)]
final class SymfonyDiscoveryHttpClientTest extends TestCase
{
    /** @var array<mixed> */
    private array $sentOptions = [];

    #[Test]
    public function itReturnsStatusLowercasedHeadersAndBody(): void
    {
        $client = $this->clientAnswering(new MockResponse(['{"ucp":', '{}}'], [
            'http_code' => 200,
            'response_headers' => ['Content-Type: application/json', 'Cache-Control: max-age=60'],
        ]));

        $response = $client->get('https://agent.example/profile.json', ['Accept' => 'application/json'], 5, 1024);

        self::assertSame(200, $response->statusCode);
        self::assertSame('{"ucp":{}}', $response->body);
        self::assertSame('application/json', $response->header('content-type'));
        self::assertSame('max-age=60', $response->header('cache-control'));
    }

    #[Test]
    public function itNeverFollowsRedirectsAndBoundsTheRequestDuration(): void
    {
        $client = $this->clientAnswering(new MockResponse('', ['http_code' => 302, 'response_headers' => ['Location: https://elsewhere.example/']]));

        $response = $client->get('https://agent.example/profile.json', ['Accept' => 'application/json'], 7, 1024);

        self::assertSame(302, $response->statusCode);
        self::assertSame('https://elsewhere.example/', $response->header('location'));
        self::assertSame(0, $this->sentOptions['max_redirects']);
        self::assertEquals(7, $this->sentOptions['timeout']);
        self::assertEquals(7, $this->sentOptions['max_duration']);
        $headers = $this->sentOptions['normalized_headers'];
        self::assertIsArray($headers);
        self::assertSame(['Accept: application/json'], $headers['accept']);
    }

    #[Test]
    public function itPinsDnsResolutionWhenAResolveMapIsGiven(): void
    {
        $client = $this->clientAnswering(new MockResponse('{}'));

        $client->get('https://agent.example/profile.json', [], 5, 1024, ['agent.example' => '203.0.113.7']);

        self::assertSame(['agent.example' => '203.0.113.7'], $this->sentOptions['resolve']);
    }

    #[Test]
    public function itLeavesResolutionAloneWithoutAResolveMap(): void
    {
        $client = $this->clientAnswering(new MockResponse('{}'));

        $client->get('https://agent.example/profile.json', [], 5, 1024);

        self::assertArrayNotHasKey('resolve', $this->sentOptions);
    }

    #[Test]
    public function itAcceptsABodyOfExactlyTheLimit(): void
    {
        $client = $this->clientAnswering(new MockResponse(['12345', '67890']));

        self::assertSame('1234567890', $client->get('https://agent.example/profile.json', [], 5, 10)->body);
    }

    #[Test]
    public function itRejectsABodyOverTheLimitAsMalformed(): void
    {
        $client = $this->clientAnswering(new MockResponse(['12345', '678901']));

        try {
            $client->get('https://agent.example/profile.json', [], 5, 10);
            self::fail('An oversized discovery document must be rejected.');
        } catch (UcpProtocolException $exception) {
            self::assertSame(ProtocolErrorCode::ProfileMalformed, $exception->errorCode);
            self::assertSame('Discovery document exceeds the 10-byte limit.', $exception->getMessage());
        }
    }

    #[Test]
    public function itReportsAReadTimeoutAsUnreachable(): void
    {
        // MockResponse turns an empty chunk into an idle timeout.
        $client = $this->clientAnswering(new MockResponse(['{"ucp":', '']));

        try {
            $client->get('https://agent.example/profile.json', [], 5, 1024);
            self::fail('A timed-out read must be rejected.');
        } catch (UcpProtocolException $exception) {
            self::assertSame(ProtocolErrorCode::ProfileUnreachable, $exception->errorCode);
            self::assertSame('Timed out while reading discovery document.', $exception->getMessage());
        }
    }

    #[Test]
    public function itWrapsATransportFailureAsUnreachable(): void
    {
        $failure = new TransportException('Connection refused');
        $client = new SymfonyDiscoveryHttpClient(new MockHttpClient(static fn () => throw $failure));

        try {
            $client->get('https://agent.example/profile.json', [], 5, 1024);
            self::fail('A transport failure must be rejected.');
        } catch (UcpProtocolException $exception) {
            self::assertSame(ProtocolErrorCode::ProfileUnreachable, $exception->errorCode);
            self::assertSame('Could not fetch "https://agent.example/profile.json".', $exception->getMessage());
            self::assertSame($failure, $exception->getPrevious());
        }
    }

    #[Test]
    public function itCreatesItsOwnClientWhenNoneIsGiven(): void
    {
        $client = new SymfonyDiscoveryHttpClient();

        try {
            $client->get('http://127.0.0.1:1/profile.json', [], 1, 1024);
            self::fail('Nothing listens on port 1.');
        } catch (UcpProtocolException $exception) {
            self::assertSame(ProtocolErrorCode::ProfileUnreachable, $exception->errorCode);
        }
    }

    private function clientAnswering(MockResponse $response): SymfonyDiscoveryHttpClient
    {
        return new SymfonyDiscoveryHttpClient(new MockHttpClient(function (string $method, string $url, array $options) use ($response): MockResponse {
            self::assertSame('GET', $method);
            $this->sentOptions = $options;

            return $response;
        }));
    }
}
