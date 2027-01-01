<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Tests\Unit\Bridge;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\ProtocolConfig;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Config\WebhookConfig;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Service\PublicRequestUriResolverInterface;
use Ucp\Sdk\Symfony\Bridge\StaticRuntimeConfigResolver;

#[CoversClass(StaticRuntimeConfigResolver::class)]
final class StaticRuntimeConfigResolverTest extends TestCase
{
    private RuntimeConfig $config;

    private HttpRequest $request;

    private string $publicUri = 'http://shop.example:8080/de/ucp/v1/carts?currency=EUR';

    private PublicRequestUriResolverInterface&MockObject $uriResolver;

    protected function setUp(): void
    {
        $this->config = RuntimeConfig::builder('https://configured.example')
            ->withProtocol(new ProtocolConfig(
                'https://configured.example',
                UcpProtocolVersion::V20260825,
                [UcpProtocolVersion::V20260825, UcpProtocolVersion::V20260408],
                fulfillmentOnCatalog: true,
            ))
            ->withWebhooks(new WebhookConfig(timeoutSeconds: 3))
            ->withTenantId('tenant-1')
            ->build();
        $this->request = new HttpRequest('GET', 'http://backend:9000/ucp/v1/carts');
        $this->uriResolver = $this->createMock(PublicRequestUriResolverInterface::class);
        $this->uriResolver->method('resolve')->willReturnCallback(fn (): string => $this->publicUri);
    }

    #[Test]
    public function itReturnsTheConfiguredRuntimeConfigUnchangedByDefault(): void
    {
        $this->uriResolver->expects(self::never())->method('resolve');

        $resolver = new StaticRuntimeConfigResolver($this->config, $this->uriResolver);

        self::assertSame($this->config, $resolver->resolve($this->request));
    }

    #[Test]
    public function itDerivesTheBaseUriFromThePublicRequestSchemeAndAuthority(): void
    {
        $resolver = new StaticRuntimeConfigResolver($this->config, $this->uriResolver, true);

        $resolved = $resolver->resolve($this->request);

        self::assertSame('http://shop.example:8080', $resolved->protocol->baseUri);
    }

    #[Test]
    public function itKeepsEveryOtherSettingWhenDerivingTheBaseUri(): void
    {
        $resolver = new StaticRuntimeConfigResolver($this->config, $this->uriResolver, true);

        $resolved = $resolver->resolve($this->request);

        self::assertSame($this->config->protocol->primaryVersion, $resolved->protocol->primaryVersion);
        self::assertSame($this->config->protocol->enabledVersions, $resolved->protocol->enabledVersions);
        self::assertSame($this->config->protocol->enabledCapabilities, $resolved->protocol->enabledCapabilities);
        self::assertSame($this->config->protocol->externalSupportedVersions, $resolved->protocol->externalSupportedVersions);
        self::assertTrue($resolved->protocol->fulfillmentOnCatalog);
        self::assertSame($this->config->security, $resolved->security);
        self::assertSame($this->config->transport, $resolved->transport);
        self::assertSame($this->config->discovery, $resolved->discovery);
        self::assertSame($this->config->idempotency, $resolved->idempotency);
        self::assertSame($this->config->webhooks, $resolved->webhooks);
        self::assertSame($this->config->signingKeys, $resolved->signingKeys);
        self::assertSame($this->config->oauth, $resolved->oauth);
        self::assertSame('tenant-1', $resolved->tenantId);
    }

    #[Test]
    public function itOmitsTheDefaultPort(): void
    {
        $this->publicUri = 'https://shop.example/ucp/v1/carts';
        $resolver = new StaticRuntimeConfigResolver($this->config, $this->uriResolver, true);

        self::assertSame('https://shop.example', $resolver->resolve($this->request)->protocol->baseUri);
    }

    #[Test]
    public function itFallsBackToHttpsLocalhostWhenThePublicUriHasNoAuthority(): void
    {
        $this->publicUri = '/ucp/v1/carts';
        $resolver = new StaticRuntimeConfigResolver($this->config, $this->uriResolver, true);

        self::assertSame('https://localhost', $resolver->resolve($this->request)->protocol->baseUri);
    }
}
