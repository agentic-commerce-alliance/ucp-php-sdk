<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Event;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Enum\UcpResponseStatus;
use Ucp\Sdk\Enum\VersionNegotiationOutcome;
use Ucp\Sdk\Event\OrderWebhookDispatchedEvent;
use Ucp\Sdk\Event\SignatureVerificationFailedEvent;
use Ucp\Sdk\Event\VersionNegotiationObservedEvent;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Kernel\Operation\OperationResult;
use Ucp\Sdk\Kernel\Operation\ToolDescriptor;
use Ucp\Sdk\Kernel\Pipeline\StageOrder;
use Ucp\Sdk\Protocol\ProtocolSpecMetadata;
use Ucp\Sdk\Protocol\SchemaDirection;
use Ucp\Sdk\Protocol\SchemaReference;
use Ucp\Sdk\Service\NullEventDispatcher;
use Ucp\Sdk\Service\SchemaViolation;

#[CoversClass(OrderWebhookDispatchedEvent::class)]
#[CoversClass(SignatureVerificationFailedEvent::class)]
#[CoversClass(VersionNegotiationObservedEvent::class)]
#[CoversClass(NullEventDispatcher::class)]
#[CoversClass(SchemaReference::class)]
#[CoversClass(SchemaViolation::class)]
#[CoversClass(ProtocolSpecMetadata::class)]
#[CoversClass(OperationCall::class)]
#[CoversClass(OperationResult::class)]
#[CoversClass(ToolDescriptor::class)]
#[CoversClass(StageOrder::class)]
final class EventPayloadTest extends TestCase
{
    #[Test]
    public function itCarriesTheOutcomeOfAWebhookDelivery(): void
    {
        $event = new OrderWebhookDispatchedEvent('o-1', 'order.created', 'https://platform.example/hook', true, 2);

        self::assertSame('o-1', $event->orderId);
        self::assertSame('order.created', $event->eventType);
        self::assertSame('https://platform.example/hook', $event->endpoint);
        self::assertTrue($event->delivered);
        self::assertSame(2, $event->attempts);
    }

    #[Test]
    public function itCarriesWhySignatureVerificationFailed(): void
    {
        $event = new SignatureVerificationFailedEvent('signature_invalid', 'bad signature', 'k1', 'req-1');

        self::assertSame('signature_invalid', $event->errorCode);
        self::assertSame('bad signature', $event->reason);
        self::assertSame('k1', $event->keyId);
        self::assertSame('req-1', $event->requestId);
    }

    #[Test]
    public function itCarriesTheVersionNegotiationObserved(): void
    {
        $event = new VersionNegotiationObservedEvent('2026-04-08', '2026-08-25', VersionNegotiationOutcome::Accepted, 'req-1');

        self::assertSame('2026-04-08', $event->requestedVersion);
        self::assertSame('2026-08-25', $event->servedVersion);
        self::assertSame(VersionNegotiationOutcome::Accepted, $event->outcome);
        self::assertSame('req-1', $event->requestId);
    }

    #[Test]
    public function theNullDispatcherReturnsTheEventUntouched(): void
    {
        $event = new \stdClass();

        self::assertSame($event, (new NullEventDispatcher())->dispatch($event));
    }

    #[Test]
    public function aSchemaReferenceDefaultsToNoOperation(): void
    {
        $reference = new SchemaReference('schemas/cart.json', SchemaDirection::Request);

        self::assertSame('schemas/cart.json', $reference->path);
        self::assertSame(SchemaDirection::Request, $reference->direction);
        self::assertNull($reference->operation);
    }

    #[Test]
    public function aSchemaViolationNamesThePathAndTheProblem(): void
    {
        $violation = new SchemaViolation('$.note', 'Too long.');

        self::assertSame('$.note', $violation->path);
        self::assertSame('Too long.', $violation->message);
    }

    #[Test]
    public function specMetadataExposesWhatThePackDeclares(): void
    {
        $spec = new ProtocolSpecMetadata(UcpProtocolVersion::V20260825, 'https://ucp.dev/2026-08-25', 'signing_keys', true, 'jwt', ['ES384'], 'dev.ucp.payment.');

        self::assertSame(UcpProtocolVersion::V20260825, $spec->version);
        self::assertSame('https://ucp.dev/2026-08-25', $spec->specUrl);
        self::assertSame('signing_keys', $spec->profileKeysField);
        self::assertTrue($spec->cartUpdateIncludesId);
        self::assertSame('jwt', $spec->wbaSignatureShape);
        self::assertSame(['ES384'], $spec->optionalAlgorithms);
        self::assertSame('dev.ucp.payment.', $spec->paymentExtensionPrefix);
    }

    #[Test]
    public function anOperationCallCarriesItsPayloadAndPathParameters(): void
    {
        $call = new OperationCall('get_cart', ['a' => 1], 'c1', ['id' => 'c1']);

        self::assertSame('get_cart', $call->operation);
        self::assertSame(['a' => 1], $call->payload);
        self::assertSame('c1', $call->resourceId);
        self::assertSame(['id' => 'c1'], $call->pathParams);
    }

    #[Test]
    public function anOperationResultDefaultsToASuccessfulHttp200(): void
    {
        $definition = new OperationDefinition('one', 'cap.a', 'GET', '/one');

        $result = new OperationResult($definition, ['x' => 1]);

        self::assertSame($definition, $result->definition);
        self::assertSame(['x' => 1], $result->body);
        self::assertSame(200, $result->httpStatus);
        self::assertSame(UcpResponseStatus::Success, $result->status);
    }

    #[Test]
    public function aToolDescriptorCarriesTheSchemaOfItsOperation(): void
    {
        $definition = new OperationDefinition('one', 'cap.a', 'GET', '/one');

        $tool = new ToolDescriptor('ucp_one', 'Does one.', ['type' => 'object'], $definition);

        self::assertSame('ucp_one', $tool->name);
        self::assertSame('Does one.', $tool->description);
        self::assertSame(['type' => 'object'], $tool->inputSchema);
        self::assertSame($definition, $tool->operation);
    }

    #[Test]
    public function stagePositionsLeaveRoomForLaterSlices(): void
    {
        self::assertSame(100, StageOrder::TRANSPORT_AVAILABILITY);
        self::assertSame(200, StageOrder::BODY_SIZE);
        self::assertSame(300, StageOrder::PROTOCOL_VERSION);
        self::assertSame(800, StageOrder::DISPATCH);
    }
}
