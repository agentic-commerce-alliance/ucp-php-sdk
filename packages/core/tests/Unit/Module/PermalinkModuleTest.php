<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Module;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Capability\PermalinkIntent;
use Ucp\Sdk\Domain\Capability\PermalinkRedirect;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Module\PermalinkModule;
use Ucp\Sdk\Protocol\ProtocolPackInterface;
use Ucp\Sdk\Protocol\Version\Shared\AbstractPermalinkCodec;
use Ucp\Sdk\Protocol\Version\V20260408\PermalinkCodec as PermalinkCodec20260408;
use Ucp\Sdk\Protocol\Version\V20260825\PermalinkCodec as PermalinkCodec20260825;
use Ucp\Sdk\Provider\PermalinkProviderInterface;
use Ucp\Sdk\Tests\Support\PinnedSchema;

#[CoversClass(PermalinkModule::class)]
#[CoversClass(AbstractPermalinkCodec::class)]
#[CoversClass(PermalinkCodec20260825::class)]
#[CoversClass(PermalinkCodec20260408::class)]
final class PermalinkModuleTest extends TestCase
{
    private PermalinkProviderInterface&MockObject $provider;

    private PermalinkModule $module;

    protected function setUp(): void
    {
        $this->provider = $this->createMock(PermalinkProviderInterface::class);
        $this->provider->method('endpoint')->willReturn('https://shop.example/buy');
        $this->module = new PermalinkModule($this->provider);
    }

    #[Test]
    public function itAdvertisesTheCapabilityButOffersNoJsonOperation(): void
    {
        self::assertSame(['dev.ucp.shopping.permalink'], $this->module->capabilities());
        self::assertSame([], $this->module->operations());
    }

    #[Test]
    public function itRefusesToExecuteAnOperationItDoesNotHave(): void
    {
        $this->expectException(\LogicException::class);

        $this->module->execute(new OperationCall('create_permalink'), [], $this->context(UcpProtocolVersion::V20260825));
    }

    /**
     * @return iterable<string, array{UcpProtocolVersion}>
     */
    public static function versions(): iterable
    {
        yield '2026-08-25' => [UcpProtocolVersion::V20260825];
        yield '2026-04-08' => [UcpProtocolVersion::V20260408];
    }

    #[Test]
    #[DataProvider('versions')]
    public function itsCapabilityConfigValidatesAgainstThePinnedSchema(UcpProtocolVersion $version): void
    {
        $config = $this->module->capabilityConfig($this->context($version));

        self::assertSame(['endpoint' => 'https://shop.example/buy'], $config);
        self::assertSame([], PinnedSchema::violations($version->value, 'shopping/permalink.json#/$defs/config', json_encode($config, \JSON_THROW_ON_ERROR)));
    }

    #[Test]
    public function thePermalinkSchemaRejectsAnEndpointWithATrailingSlash(): void
    {
        // Negative control for the golden assertion above.
        self::assertNotSame([], PinnedSchema::violations('2026-08-25', 'shopping/permalink.json#/$defs/config', '{"endpoint":"https://shop.example/buy/"}'));
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function unusableEndpoints(): iterable
    {
        yield 'http' => ['http://shop.example/buy'];
        yield 'trailing slash' => ['https://shop.example/buy/'];
        yield 'query' => ['https://shop.example/buy?x=1'];
        yield 'fragment' => ['https://shop.example/buy#x'];
        yield 'userinfo' => ['https://user@shop.example/buy'];
        yield 'relative' => ['/buy'];
    }

    #[Test]
    #[DataProvider('unusableEndpoints')]
    public function itRefusesToAdvertiseAnEndpointTheSchemaWouldReject(string $endpoint): void
    {
        $provider = $this->createMock(PermalinkProviderInterface::class);
        $provider->method('endpoint')->willReturn($endpoint);

        $this->expectException(\InvalidArgumentException::class);

        (new PermalinkModule($provider))->capabilityConfig($this->context(UcpProtocolVersion::V20260825));
    }

    #[Test]
    public function itResolvesAWellFormedPermalinkThroughTheProvider(): void
    {
        $redirect = new PermalinkRedirect('https://shop.example/checkout/abc');
        $this->provider->expects(self::once())->method('resolve')
            ->with(self::callback(static fn (PermalinkIntent $intent): bool => $intent->items[0]->id === 'sku-1' && $intent->items[0]->quantity === 2 && $intent->fields === ['buyer.email' => 'a@b.example']))
            ->willReturn($redirect);
        $this->provider->expects(self::never())->method('fallback');

        self::assertSame($redirect, $this->module->redirect('sku-1:2', 'buyer.email=a%40b.example', $this->context(UcpProtocolVersion::V20260825)));
    }

    #[Test]
    public function aMalformedPermalinkLandsOnTheFallbackInsteadOfAnErrorPage(): void
    {
        $fallback = new PermalinkRedirect('https://shop.example/');
        $this->provider->expects(self::never())->method('resolve');
        $this->provider->expects(self::once())->method('fallback')->willReturn($fallback);

        self::assertSame($fallback, $this->module->redirect('sku-1:0', '', $this->context(UcpProtocolVersion::V20260825)));
    }

    #[Test]
    public function aMaliciousContinuationLandsOnTheFallback(): void
    {
        $fallback = new PermalinkRedirect('https://shop.example/');
        $this->provider->method('fallback')->willReturn($fallback);

        self::assertSame($fallback, $this->module->redirect('', 'continue_to=%2F%2Fevil.example', $this->context(UcpProtocolVersion::V20260408)));
    }

    #[Test]
    public function aRequestBoundToAVersionWithoutACodecIsEndpointNotFound(): void
    {
        $module = new PermalinkModule($this->provider, [new PermalinkCodec20260825()]);

        try {
            $module->redirect('sku:1', '', $this->context(UcpProtocolVersion::V20260408));
            self::fail('Expected a protocol exception.');
        } catch (UcpProtocolException $e) {
            self::assertSame(ProtocolErrorCode::EndpointNotFound, $e->errorCode);
        }
    }

    private function context(UcpProtocolVersion $version): RequestContext
    {
        $pack = $this->createMock(ProtocolPackInterface::class);
        $pack->method('version')->willReturn($version);

        return new RequestContext(Transport::Rest, new HttpRequest('GET', 'https://shop.example/buy/sku-1:2'), RuntimeConfig::builder('https://shop.example')->build(), 'req-1', null, $pack);
    }
}
