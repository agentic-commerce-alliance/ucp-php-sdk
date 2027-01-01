<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Module;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Capability\AskRequest;
use Ucp\Sdk\Domain\Capability\AskResult;
use Ucp\Sdk\Domain\Common\Description;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Module\AskModule;
use Ucp\Sdk\Protocol\ProtocolPackInterface;
use Ucp\Sdk\Provider\AskProviderInterface;

#[CoversClass(AskModule::class)]
final class AskModuleTest extends TestCase
{
    private AskProviderInterface&MockObject $provider;

    private AskModule $module;

    private RequestContext $context;

    protected function setUp(): void
    {
        $this->provider = $this->createMock(AskProviderInterface::class);
        $this->module = new AskModule($this->provider);

        $pack = $this->createMock(ProtocolPackInterface::class);
        $pack->method('version')->willReturn(UcpProtocolVersion::V20260825);
        $this->context = new RequestContext(Transport::Rest, new HttpRequest('POST', 'https://shop.example/ucp/v1/ask'), RuntimeConfig::builder('https://shop.example')->build(), 'req-1', null, $pack);
    }

    #[Test]
    public function itOffersOnePostOperationOn20260825Only(): void
    {
        [$ask] = $this->module->operations();

        self::assertCount(1, $this->module->operations());
        self::assertSame(['dev.ucp.common.ask'], $this->module->capabilities());
        self::assertSame(['ask_business', 'POST', '/ask'], [$ask->name, $ask->httpMethod, $ask->httpPath]);
        self::assertSame([UcpProtocolVersion::V20260825], $this->module->availableIn());
    }

    #[Test]
    public function aRepeatedIdempotencyKeyReplaysAndAMissingOneIsAllowed(): void
    {
        [$ask] = $this->module->operations();

        self::assertTrue($ask->idempotent);
        self::assertTrue($ask->idempotencyKeyOptional);
        self::assertFalse($ask->mcpRequiresIdempotencyKey);
    }

    #[Test]
    public function itDelegatesTheQuestionToTheProvider(): void
    {
        $request = new AskRequest('Do you ship to Austria?');
        $result = new AskResult(Description::plain('Yes.'));
        $this->provider->expects(self::once())->method('ask')->with($request, $this->context)->willReturn($result);

        self::assertSame($result, $this->module->execute(new OperationCall('ask_business'), $request, $this->context));
    }

    #[Test]
    public function aCommandOfAnotherTypeIsEndpointNotFound(): void
    {
        $this->provider->expects(self::never())->method('ask');

        try {
            $this->module->execute(new OperationCall('ask_business'), ['raw' => true], $this->context);
            self::fail('Expected a protocol exception.');
        } catch (UcpProtocolException $e) {
            self::assertSame(ProtocolErrorCode::EndpointNotFound, $e->errorCode);
        }
    }
}
