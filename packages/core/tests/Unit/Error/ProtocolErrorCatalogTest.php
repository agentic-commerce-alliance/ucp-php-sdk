<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Error;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Error\BusinessOutcomeException;
use Ucp\Sdk\Error\MessageSeverity;
use Ucp\Sdk\Error\ProtocolErrorCatalog;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\ProtocolErrorDescriptor;
use Ucp\Sdk\Error\ResourceNotFoundException;
use Ucp\Sdk\Error\UcpErrorCodeProviderInterface;
use Ucp\Sdk\Error\UcpProtocolException;

/**
 * Statuses asserted here come from the UCP overview "Error Codes" tables (`overview/index.md`):
 * 429 and 503 are the spec's "retry later" statuses, both carried as JSON-RPC -32000.
 */
#[CoversClass(ProtocolErrorCatalog::class)]
#[CoversClass(ProtocolErrorDescriptor::class)]
#[CoversClass(UcpProtocolException::class)]
#[CoversClass(BusinessOutcomeException::class)]
#[CoversClass(ResourceNotFoundException::class)]
final class ProtocolErrorCatalogTest extends TestCase
{
    #[Test]
    public function itRefusesAnUnregisteredCodeWithItsName(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('"made_up" is not a registered UCP error code.');

        ProtocolErrorCatalog::forCode('made_up');
    }

    #[Test]
    public function itReturnsNullWhenAskedTentativelyForAnUnregisteredCode(): void
    {
        self::assertNull(ProtocolErrorCatalog::tryForCode('made_up'));
    }

    #[Test]
    public function itFindsACodeByItsEnumCase(): void
    {
        self::assertSame(409, ProtocolErrorCatalog::forCode(ProtocolErrorCode::IdempotencyConflict)->httpStatus);
    }

    #[Test]
    public function itKeepsTheRegisteredDescriptorForABusinessCodeTheCatalogKnows(): void
    {
        $descriptor = ProtocolErrorCatalog::business('not_found', MessageSeverity::Recoverable);

        self::assertSame('not_found', $descriptor->ucpCode);
        self::assertSame(MessageSeverity::Unrecoverable, $descriptor->severity);
        self::assertTrue($descriptor->isBusinessOutcome);
    }

    #[Test]
    public function itBuildsAFreeFormBusinessCodeAsAnHttp200Outcome(): void
    {
        $descriptor = ProtocolErrorCatalog::business('out_of_stock', MessageSeverity::Recoverable);

        self::assertSame('out_of_stock', $descriptor->ucpCode);
        self::assertSame(200, $descriptor->httpStatus);
        self::assertNull($descriptor->jsonRpcCode);
        self::assertSame(MessageSeverity::Recoverable, $descriptor->severity);
        self::assertTrue($descriptor->isBusinessOutcome);
        self::assertSame('The operation could not be completed.', $descriptor->defaultContent);
    }

    #[Test]
    public function itDoesNotTreatATransportCodeAsABusinessOutcome(): void
    {
        $descriptor = ProtocolErrorCatalog::business('rate_limited');

        self::assertSame(200, $descriptor->httpStatus);
        self::assertTrue($descriptor->isBusinessOutcome);
    }

    #[Test]
    public function itResolvesABusinessOutcomeExceptionWithItsContentPathAndContinueUrl(): void
    {
        $error = ProtocolErrorCatalog::resolve(new BusinessOutcomeException('discount_invalid', 'Code expired.', MessageSeverity::Recoverable, '$.discount', 'https://shop.example/cart'));

        self::assertSame('discount_invalid', $error->descriptor->ucpCode);
        self::assertSame(MessageSeverity::Recoverable, $error->descriptor->severity);
        self::assertSame('Code expired.', $error->content);
        self::assertSame('$.discount', $error->path);
        self::assertSame('https://shop.example/cart', $error->continueUrl);
    }

    #[Test]
    public function itResolvesAResourceNotFoundExceptionToTheNotFoundOutcome(): void
    {
        $error = ProtocolErrorCatalog::resolve(ResourceNotFoundException::forResource('cart', 'c1', 'https://shop.example'));

        self::assertSame('not_found', $error->descriptor->ucpCode);
        self::assertSame(200, $error->descriptor->httpStatus);
        self::assertSame('Cart "c1" was not found.', $error->content);
        self::assertSame('https://shop.example', $error->continueUrl);
    }

    #[Test]
    public function itResolvesAProtocolExceptionWithItsMessageDetailsAndContinueUrl(): void
    {
        $details = [['path' => '$.note', 'content' => 'Too long.']];

        $error = ProtocolErrorCatalog::resolve(new UcpProtocolException(ProtocolErrorCode::InvalidRequest, 'Bad note.', 'https://shop.example/help', null, $details));

        self::assertSame(422, $error->descriptor->httpStatus);
        self::assertSame('Bad note.', $error->content);
        self::assertSame('https://shop.example/help', $error->continueUrl);
        self::assertSame($details, $error->details);
    }

    #[Test]
    public function itFallsBackToTheCatalogWordingWhenAProtocolExceptionHasNoMessage(): void
    {
        $error = ProtocolErrorCatalog::resolve(new UcpProtocolException(ProtocolErrorCode::SignatureMissing, "  \n"));

        self::assertSame('A required request signature is missing.', $error->content);
    }

    #[Test]
    public function itKeepsStatus429AndAddsTheRetryHintForARateLimit(): void
    {
        $error = ProtocolErrorCatalog::resolve(new UcpProtocolException(ProtocolErrorCode::RateLimited, '', null, 30));

        self::assertSame(429, $error->descriptor->httpStatus);
        self::assertSame(-32000, $error->descriptor->jsonRpcCode);
        self::assertSame(30, $error->descriptor->retryAfterSeconds);
    }

    #[Test]
    public function itTurnsAnyOtherCodeWithARetryHintIntoARecoverable503(): void
    {
        $error = ProtocolErrorCatalog::resolve(new UcpProtocolException(ProtocolErrorCode::InvalidRequest, 'Try later.', null, 5));

        self::assertSame('invalid_request', $error->descriptor->ucpCode);
        self::assertSame(503, $error->descriptor->httpStatus);
        self::assertSame(-32000, $error->descriptor->jsonRpcCode);
        self::assertSame(MessageSeverity::Recoverable, $error->descriptor->severity);
        self::assertSame(5, $error->descriptor->retryAfterSeconds);
    }

    #[Test]
    public function itNeverSendsTheMessageOfAnInternalErrorException(): void
    {
        $error = ProtocolErrorCatalog::resolve(new UcpProtocolException(ProtocolErrorCode::InternalError, 'password is hunter2', 'https://leak.example', null, [['path' => null, 'content' => 'secret']]));

        self::assertSame(500, $error->descriptor->httpStatus);
        self::assertSame($error->descriptor->defaultContent, $error->content);
        self::assertNull($error->continueUrl);
        self::assertSame([], $error->details);
    }

    #[Test]
    public function itResolvesAnExceptionThatNamesAKnownCodeThroughTheProviderInterface(): void
    {
        $error = ProtocolErrorCatalog::resolve(new NamedCodeFailure('key_not_found', 'Unknown key "k1".'));

        self::assertSame(401, $error->descriptor->httpStatus);
        self::assertSame('Unknown key "k1".', $error->content);
    }

    #[Test]
    public function itUsesTheCatalogWordingForAProviderExceptionWithoutAMessage(): void
    {
        $error = ProtocolErrorCatalog::resolve(new NamedCodeFailure('digest_mismatch', ''));

        self::assertSame(400, $error->descriptor->httpStatus);
        self::assertSame($error->descriptor->defaultContent, $error->content);
    }

    #[Test]
    public function itTurnsAProviderExceptionWithAnUnknownCodeIntoAnInternalError(): void
    {
        $error = ProtocolErrorCatalog::resolve(new NamedCodeFailure('made_up', 'leaky detail'));

        self::assertSame('internal_error', $error->descriptor->ucpCode);
        self::assertSame($error->descriptor->defaultContent, $error->content);
    }

    #[Test]
    public function itTurnsAProviderExceptionNamingInternalErrorIntoTheGenericWording(): void
    {
        $error = ProtocolErrorCatalog::resolve(new NamedCodeFailure('internal_error', 'leaky detail'));

        self::assertSame($error->descriptor->defaultContent, $error->content);
    }

    #[Test]
    public function itTurnsAnyOtherThrowableIntoAnInternalErrorWithoutItsMessage(): void
    {
        $error = ProtocolErrorCatalog::resolve(new \RuntimeException('SQLSTATE[HY000]'));

        self::assertSame('internal_error', $error->descriptor->ucpCode);
        self::assertSame(500, $error->descriptor->httpStatus);
        self::assertSame(-32603, $error->descriptor->jsonRpcCode);
        self::assertStringNotContainsString('SQLSTATE', $error->content);
    }

    #[Test]
    public function itExposesTheCodeOfAProtocolExceptionAsAString(): void
    {
        self::assertSame('rate_limited', (new UcpProtocolException(ProtocolErrorCode::RateLimited))->ucpErrorCode());
    }

    #[Test]
    public function itExposesTheCodeOfABusinessOutcomeException(): void
    {
        self::assertSame('out_of_stock', (new BusinessOutcomeException('out_of_stock', 'None left.'))->ucpErrorCode());
    }

    #[Test]
    public function itRefusesABusinessOutcomeWithoutACode(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('A business error needs a code.');

        new BusinessOutcomeException(' ', 'None left.');
    }

    #[Test]
    public function itRefusesADescriptorWithAnImpossibleHttpStatus(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('"99" is not an HTTP status.');

        new ProtocolErrorDescriptor('x', 99, -32000, MessageSeverity::Unrecoverable, false, 'x');
    }

    #[Test]
    public function itRefusesABusinessDescriptorThatCarriesAJsonRpcCode(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('A business outcome is a JSON-RPC result and has no JSON-RPC error code.');

        new ProtocolErrorDescriptor('x', 200, -32000, MessageSeverity::Unrecoverable, true, 'x');
    }

    #[Test]
    public function itRefusesATransportDescriptorWithoutAJsonRpcCode(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('A transport error needs a JSON-RPC error code.');

        new ProtocolErrorDescriptor('x', 400, null, MessageSeverity::Unrecoverable, false, 'x');
    }

    #[Test]
    public function itRefusesANegativeRetryHint(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('retryAfterSeconds must not be negative.');

        new ProtocolErrorDescriptor('x', 429, -32000, MessageSeverity::Recoverable, false, 'x', -1);
    }
}

/**
 * A failure from outside the error package that names its UCP code through the provider interface.
 */
final class NamedCodeFailure extends \RuntimeException implements UcpErrorCodeProviderInterface
{
    public function __construct(private readonly string $ucpCode, string $message)
    {
        parent::__construct($message);
    }

    public function ucpErrorCode(): string
    {
        return $this->ucpCode;
    }
}
