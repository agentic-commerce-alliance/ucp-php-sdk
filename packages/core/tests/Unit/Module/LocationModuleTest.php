<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Module;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Capability\Location;
use Ucp\Sdk\Domain\Capability\LocationLookupRequest;
use Ucp\Sdk\Domain\Capability\LocationLookupResult;
use Ucp\Sdk\Domain\Capability\LocationMatch;
use Ucp\Sdk\Domain\Capability\LocationSearchRequest;
use Ucp\Sdk\Domain\Capability\LocationSearchResult;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Module\LocationModule;
use Ucp\Sdk\Protocol\ProtocolPackInterface;
use Ucp\Sdk\Provider\LocationProviderInterface;

#[CoversClass(LocationModule::class)]
final class LocationModuleTest extends TestCase
{
    private LocationProviderInterface&MockObject $provider;

    private LocationModule $module;

    protected function setUp(): void
    {
        $this->provider = $this->createMock(LocationProviderInterface::class);
        $this->module = new LocationModule($this->provider);
    }

    #[Test]
    public function itOffersSearchAndLookupAsPostOperationsOn20260825Only(): void
    {
        $operations = $this->module->operations();

        self::assertSame(['dev.ucp.common.location.search', 'dev.ucp.common.location.lookup'], $this->module->capabilities());
        self::assertSame(['search_locations', 'lookup_locations'], array_map(static fn ($d): string => $d->name, $operations));
        self::assertSame(['/locations/search', '/locations/lookup'], array_map(static fn ($d): string => $d->httpPath, $operations));
        self::assertSame([UcpProtocolVersion::V20260825], $this->module->availableIn());
    }

    #[Test]
    public function itDelegatesASearchToTheProvider(): void
    {
        $request = new LocationSearchRequest();
        $result = new LocationSearchResult([new Location('s1', 'Store')]);
        $this->provider->expects(self::once())->method('search')->with($request)->willReturn($result);

        self::assertSame($result, $this->module->execute(new OperationCall('search_locations'), $request, $this->context(UcpProtocolVersion::V20260825)));
    }

    #[Test]
    public function itDelegatesALookupToTheProvider(): void
    {
        $request = new LocationLookupRequest(['s1']);
        $result = new LocationLookupResult([new LocationMatch(new Location('s1', 'Store'), ['s1'])]);
        $this->provider->expects(self::once())->method('lookup')->with($request)->willReturn($result);

        self::assertSame($result, $this->module->execute(new OperationCall('lookup_locations'), $request, $this->context(UcpProtocolVersion::V20260825)));
    }

    #[Test]
    public function a20260408RequestIsEndpointNotFoundBecauseThatVersionHasNoLocationCapability(): void
    {
        $this->provider->expects(self::never())->method('search');

        try {
            $this->module->execute(new OperationCall('search_locations'), new LocationSearchRequest(), $this->context(UcpProtocolVersion::V20260408));
            self::fail('Expected a protocol exception.');
        } catch (UcpProtocolException $e) {
            self::assertSame(ProtocolErrorCode::EndpointNotFound, $e->errorCode);
        }
    }

    #[Test]
    public function aCommandOfAnotherTypeIsEndpointNotFound(): void
    {
        try {
            $this->module->execute(new OperationCall('search_locations'), ['raw' => true], $this->context(UcpProtocolVersion::V20260825));
            self::fail('Expected a protocol exception.');
        } catch (UcpProtocolException $e) {
            self::assertSame(ProtocolErrorCode::EndpointNotFound, $e->errorCode);
        }
    }

    private function context(UcpProtocolVersion $version): RequestContext
    {
        $pack = $this->createMock(ProtocolPackInterface::class);
        $pack->method('version')->willReturn($version);

        return new RequestContext(Transport::Rest, new HttpRequest('POST', 'https://shop.example/ucp/v1/locations/search'), RuntimeConfig::builder('https://shop.example')->build(), 'req-1', null, $pack);
    }
}
