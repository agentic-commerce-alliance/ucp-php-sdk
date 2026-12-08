<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Error;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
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
    /**
     * The catalog builds its table once per process, so without a reset only whichever test asks
     * first executes the rows, and a wrong status in them can pass every other test.
     */
    #[Test]
    #[DataProvider('wireStatuses')]
    public function itMapsEachCodeToItsWireStatuses(ProtocolErrorCode $code, int $httpStatus, ?int $jsonRpcCode, bool $isBusinessOutcome, MessageSeverity $severity = MessageSeverity::Unrecoverable): void
    {
        (new \ReflectionProperty(ProtocolErrorCatalog::class, 'descriptors'))->setValue(null, null);

        $descriptor = ProtocolErrorCatalog::forCode($code);

        self::assertSame($code->value, $descriptor->ucpCode);
        self::assertSame($httpStatus, $descriptor->httpStatus);
        self::assertSame($jsonRpcCode, $descriptor->jsonRpcCode);
        self::assertSame($isBusinessOutcome, $descriptor->isBusinessOutcome);
        self::assertSame($severity, $descriptor->severity);
        self::assertNotSame('', $descriptor->defaultContent);
    }

    /**
     * Rows marked "overview" are the UCP overview "Error Codes" tables (`docs/specification/
     * overview/index.md`, tag v2026-08-25); JSON-RPC -32700, -32600, -32601 and -32602 are the
     * JSON-RPC 2.0 reserved codes. The HTTP statuses of the last four are the SDK's choice.
     *
     * The identity linking rows follow `common/identity-linking/index.md#error-handling`, whose
     * examples carry `requires_buyer_review`.
     *
     * @return iterable<string, array{0: ProtocolErrorCode, 1: int, 2: ?int, 3: bool, 4?: MessageSeverity}>
     */
    public static function wireStatuses(): iterable
    {
        yield 'overview: invalid_profile_url' => [ProtocolErrorCode::InvalidProfileUrl, 400, -32001, false];
        yield 'overview: profile_unreachable' => [ProtocolErrorCode::ProfileUnreachable, 424, -32001, false];
        yield 'overview: profile_malformed' => [ProtocolErrorCode::ProfileMalformed, 422, -32001, false];
        yield 'overview: version_unsupported' => [ProtocolErrorCode::VersionUnsupported, 422, -32001, false];
        yield 'overview: capabilities_incompatible is a result' => [ProtocolErrorCode::CapabilitiesIncompatible, 200, null, true];
        yield 'overview: signature_missing' => [ProtocolErrorCode::SignatureMissing, 401, -32000, false];
        yield 'overview: signature_invalid' => [ProtocolErrorCode::SignatureInvalid, 401, -32000, false];
        yield 'overview: key_not_found' => [ProtocolErrorCode::KeyNotFound, 401, -32000, false];
        yield 'overview: digest_mismatch' => [ProtocolErrorCode::DigestMismatch, 400, -32600, false];
        yield 'overview: algorithm_unsupported' => [ProtocolErrorCode::AlgorithmUnsupported, 400, -32600, false];
        yield 'identity linking: identity_required' => [ProtocolErrorCode::IdentityRequired, 401, -32000, false, MessageSeverity::RequiresBuyerReview];
        yield 'identity linking: insufficient_scope' => [ProtocolErrorCode::InsufficientScope, 403, -32000, false, MessageSeverity::RequiresBuyerReview];
        yield 'overview 403: profile_not_trusted' => [ProtocolErrorCode::ProfileNotTrusted, 403, -32000, false];
        yield 'overview 409: idempotency_conflict' => [ProtocolErrorCode::IdempotencyConflict, 409, -32000, false];
        yield 'overview 429: rate_limited' => [ProtocolErrorCode::RateLimited, 429, -32000, false];
        yield 'overview 500: internal_error' => [ProtocolErrorCode::InternalError, 500, -32603, false];
        yield 'overview 503: service_unavailable' => [ProtocolErrorCode::ServiceUnavailable, 503, -32000, false];
        yield 'not_found is a result' => [ProtocolErrorCode::NotFound, 200, null, true];
        yield 'invalid_request, JSON-RPC invalid params' => [ProtocolErrorCode::InvalidRequest, 422, -32602, false];
        yield 'endpoint_not_found, JSON-RPC method not found' => [ProtocolErrorCode::EndpointNotFound, 404, -32601, false];
        yield 'access_denied, a 403 transport error' => [ProtocolErrorCode::AccessDenied, 403, -32000, false];
        yield 'payload_too_large, JSON-RPC invalid request' => [ProtocolErrorCode::PayloadTooLarge, 413, -32600, false];
        yield 'parse_error, JSON-RPC parse error' => [ProtocolErrorCode::ParseError, 400, -32700, false];
    }

    #[Test]
    public function itRendersAnInternalErrorWithItsDefaultContent(): void
    {
        $error = ProtocolErrorCatalog::internal();

        self::assertSame('internal_error', $error->descriptor->ucpCode);
        self::assertSame('An internal error occurred.', $error->content);
    }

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
