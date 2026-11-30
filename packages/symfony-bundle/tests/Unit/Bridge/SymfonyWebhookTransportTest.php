<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Tests\Unit\Bridge;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;
use Symfony\Contracts\HttpClient\Exception\TransportExceptionInterface;
use Ucp\Sdk\Config\WebhookConfig;
use Ucp\Sdk\Security\ValidatedProfileUri;
use Ucp\Sdk\Symfony\Bridge\SymfonyWebhookTransport;

#[CoversClass(SymfonyWebhookTransport::class)]
final class SymfonyWebhookTransportTest extends TestCase
{
    private ValidatedProfileUri $target;

    /** @var array<mixed> */
    private array $sentOptions = [];

    protected function setUp(): void
    {
        $this->target = new ValidatedProfileUri('https://platform.example/webhooks', 'platform.example', 443);
    }

    #[Test]
    public function itPostsTheSignedBodyAndReturnsTheResponse(): void
    {
        $transport = $this->transportAnswering(new MockResponse('{"ok":true}', [
            'http_code' => 202,
            'response_headers' => ['X-Request-Id: r-1'],
        ]));

        $response = $transport->post($this->target, ['Signature' => 'sig1=:abc:'], '{"id":"o1"}', new WebhookConfig(timeoutSeconds: 4));

        self::assertSame(202, $response->statusCode);
        self::assertSame(['x-request-id' => 'r-1'], $response->headers);
        self::assertSame('{"ok":true}', $response->body);
        self::assertSame('{"id":"o1"}', $this->sentOptions['body']);
        $headers = $this->sentOptions['normalized_headers'];
        self::assertIsArray($headers);
        self::assertSame(['Signature: sig1=:abc:'], $headers['signature']);
        self::assertSame(0, $this->sentOptions['max_redirects']);
        self::assertEquals(4, $this->sentOptions['timeout']);
        self::assertEquals(4, $this->sentOptions['max_duration']);
        self::assertArrayNotHasKey('resolve', $this->sentOptions);
    }

    #[Test]
    public function itConnectsToTheValidatedAddress(): void
    {
        $this->target = new ValidatedProfileUri('https://platform.example/webhooks', 'platform.example', 443, '203.0.113.9', true);
        $transport = $this->transportAnswering(new MockResponse(''));

        $transport->post($this->target, [], '{}', new WebhookConfig());

        self::assertSame(['platform.example' => '203.0.113.9'], $this->sentOptions['resolve']);
    }

    #[Test]
    public function itKeepsOnlyTheConfiguredNumberOfResponseBytes(): void
    {
        $transport = $this->transportAnswering(new MockResponse(['1234', '5678', '90']));

        $response = $transport->post($this->target, [], '{}', new WebhookConfig(maxResponseBodyBytes: 6));

        self::assertSame('123456', $response->body);
    }

    #[Test]
    public function itFailsOnAResponseTimeout(): void
    {
        // MockResponse turns an empty chunk into an idle timeout.
        $transport = $this->transportAnswering(new MockResponse(['{"ok":', '']));

        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('Webhook response timed out.');

        $transport->post($this->target, [], '{}', new WebhookConfig());
    }

    #[Test]
    public function itCreatesItsOwnClientWhenNoneIsGiven(): void
    {
        $transport = new SymfonyWebhookTransport();
        $target = new ValidatedProfileUri('http://127.0.0.1:1/webhooks', '127.0.0.1', 1);

        $this->expectException(TransportExceptionInterface::class);

        $transport->post($target, [], '{}', new WebhookConfig(timeoutSeconds: 1));
    }

    private function transportAnswering(MockResponse $response): SymfonyWebhookTransport
    {
        return new SymfonyWebhookTransport(new MockHttpClient(function (string $method, string $url, array $options) use ($response): MockResponse {
            self::assertSame('POST', $method);
            self::assertSame($this->target->uri, $url);
            $this->sentOptions = $options;

            return $response;
        }));
    }
}
