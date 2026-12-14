<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Kernel;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Domain\Common\Message;
use Ucp\Sdk\Domain\Common\MessageType;
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Error\BusinessOutcomeException;
use Ucp\Sdk\Error\MessageSeverity;
use Ucp\Sdk\Error\ProtocolError;
use Ucp\Sdk\Error\ProtocolErrorCatalog;
use Ucp\Sdk\Internal\ErrorMessages;
use Ucp\Sdk\Kernel\Operation\CapabilityModuleInterface;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Kernel\Operation\OperationRegistry;
use Ucp\Sdk\Kernel\Operation\UcpOperationBus;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Kernel\ResponseEnvelopeAssembler;
use Ucp\Sdk\Protocol\ProtocolPackInterface;
use Ucp\Sdk\Protocol\WireDecoderInterface;
use Ucp\Sdk\Service\SchemaValidatorInterface;
use Ucp\Sdk\Tests\Support\PinnedSchema;
use Ucp\Sdk\Tests\Support\WireJson;

#[CoversClass(BusinessOutcomeException::class)]
#[CoversClass(ProtocolError::class)]
#[CoversClass(ProtocolErrorCatalog::class)]
#[CoversClass(ErrorMessages::class)]
#[CoversClass(ResponseEnvelopeAssembler::class)]
#[CoversClass(UcpOperationBus::class)]
final class OperationBusBusinessOutcomeTest extends TestCase
{
    /**
     * @return \Generator<string, array{string, string}>
     */
    public static function servedVersions(): \Generator
    {
        yield '2026-04-08' => ['2026-04-08', 'shopping/types/error_response.json'];
        yield '2026-08-25' => ['2026-08-25', 'common/types/error_response.json'];
    }

    #[Test]
    #[DataProvider('servedVersions')]
    public function itRendersEveryMessageOfARefusalInOrderAndTheBodyMatchesThePinnedErrorResponse(string $version, string $schema): void
    {
        $exception = BusinessOutcomeException::withMessages([
            new Message(MessageType::Error, 'Product A is out of stock.', 'out_of_stock', '$.line_items[0]', severity: MessageSeverity::Recoverable),
            new Message(MessageType::Error, 'Product C is not sold in your country.', 'not_available', '$.line_items[2]', 'markdown', MessageSeverity::Unrecoverable),
            Message::fieldRequired('$.buyer.email', 'Email is required.'),
        ], 'https://shop.example/cart');

        $body = $this->execute($version, $exception);

        self::assertSame(
            [
                ['type' => 'error', 'code' => 'out_of_stock', 'content' => 'Product A is out of stock.', 'severity' => 'recoverable', 'path' => '$.line_items[0]'],
                ['type' => 'error', 'code' => 'not_available', 'content' => 'Product C is not sold in your country.', 'severity' => 'unrecoverable', 'path' => '$.line_items[2]', 'content_type' => 'markdown'],
                ['type' => 'error', 'code' => 'field_required', 'content' => 'Email is required.', 'severity' => 'recoverable', 'path' => '$.buyer.email'],
            ],
            $body['messages'],
        );
        self::assertSame('https://shop.example/cart', $body['continue_url']);
        self::assertSame('error', WireJson::at($body, 'ucp', 'status'));
        self::assertSame([], PinnedSchema::violations($version, $schema, json_encode($body, \JSON_THROW_ON_ERROR)));
    }

    #[Test]
    public function itKeepsRenderingTheSingleMessageOfTheClassicConstructor(): void
    {
        $body = $this->execute('2026-08-25', new BusinessOutcomeException('out_of_stock', 'Only 2 left.', MessageSeverity::Recoverable, '$.line_items[0]'));

        self::assertSame([['type' => 'error', 'code' => 'out_of_stock', 'content' => 'Only 2 left.', 'severity' => 'recoverable', 'path' => '$.line_items[0]']], $body['messages']);
    }

    #[Test]
    public function itNamesTheExceptionAfterTheFirstMessage(): void
    {
        $exception = BusinessOutcomeException::withMessages([
            new Message(MessageType::Error, 'First.', 'out_of_stock', '$.line_items[0]', severity: MessageSeverity::Recoverable),
            new Message(MessageType::Error, 'Second.', 'not_available', severity: MessageSeverity::Unrecoverable),
        ]);

        self::assertSame('out_of_stock', $exception->ucpErrorCode());
        self::assertSame('First.', $exception->getMessage());
        self::assertSame(MessageSeverity::Recoverable, $exception->severity);
        self::assertSame('$.line_items[0]', $exception->path);
        self::assertCount(2, $exception->messages());
    }

    #[Test]
    public function itRefusesAnEmptyMessageList(): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException('A business error needs at least one message.'));

        BusinessOutcomeException::withMessages([]);
    }

    #[Test]
    public function itRefusesWarningAndInfoMessages(): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException('A business error lists error messages only.'));

        BusinessOutcomeException::withMessages([
            new Message(MessageType::Error, 'Out of stock.', 'out_of_stock', severity: MessageSeverity::Recoverable),
            new Message(MessageType::Info, 'FYI.'),
        ]);
    }

    /**
     * @return array<array-key, mixed>
     */
    private function execute(string $version, BusinessOutcomeException $exception): array
    {
        $pack = $this->createMock(ProtocolPackInterface::class);
        $pack->method('version')->willReturn(UcpProtocolVersion::from($version));
        $decoder = $this->createMock(WireDecoderInterface::class);
        $decoder->method('supports')->willReturn(false);
        $pack->method('wireDecoder')->willReturn($decoder);

        $definition = new OperationDefinition('create_x', 'cap.x', 'POST', '/x');
        $module = $this->createMock(CapabilityModuleInterface::class);
        $module->method('capabilities')->willReturn([]);
        $module->method('operations')->willReturn([$definition]);
        $module->method('execute')->willThrowException($exception);

        $bus = new UcpOperationBus(new OperationRegistry([$module]), $this->createMock(SchemaValidatorInterface::class), new ResponseEnvelopeAssembler());
        $context = new RequestContext(Transport::Rest, new HttpRequest('POST', 'https://shop.example/ucp/v1/x'), RuntimeConfig::builder('https://shop.example')->build(), 'req-1', null, $pack);

        $result = $bus->execute(new OperationCall('create_x', []), $context);

        self::assertSame(200, $result->httpStatus);

        return $result->body;
    }
}
