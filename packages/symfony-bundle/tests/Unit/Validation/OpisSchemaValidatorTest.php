<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Tests\Unit\Validation;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Domain\Common\JsonObject;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Protocol\ProtocolPackInterface;
use Ucp\Sdk\Protocol\SchemaDirection;
use Ucp\Sdk\Protocol\SchemaReference;
use Ucp\Sdk\Protocol\Version\V20260408\ProtocolPack as ProtocolPack20260408;
use Ucp\Sdk\Protocol\Version\V20260825\ProtocolPack as ProtocolPack20260825;
use Ucp\Sdk\Symfony\Validation\OpisSchemaValidator;

#[CoversClass(OpisSchemaValidator::class)]
final class OpisSchemaValidatorTest extends TestCase
{
    private const LINE_ITEMS = [['item' => ['id' => 'sku-1'], 'quantity' => 2]];

    private OpisSchemaValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new OpisSchemaValidator();
    }

    #[Test]
    public function itValidatesA20260825PlatformProfileAgainstTheCompiledSchema(): void
    {
        $violations = $this->validator->validate(
            UcpProtocolVersion::V20260825,
            new SchemaReference('profile.json#/$defs/platform_schema', SchemaDirection::Response),
            json_decode($this->fixture('platform-2026-08-25.json'), true, 512, \JSON_THROW_ON_ERROR),
        );

        self::assertSame([], $violations);
    }

    #[Test]
    public function itValidatesA20260408PlatformProfileAgainstTheLegacyDiscoverySchema(): void
    {
        $violations = $this->validator->validate(
            UcpProtocolVersion::V20260408,
            new SchemaReference('discovery/profile.json#/$defs/platform_profile', SchemaDirection::Response),
            json_decode($this->fixture('platform-2026-04-08.json'), true, 512, \JSON_THROW_ON_ERROR),
        );

        self::assertSame([], $violations);
    }

    #[Test]
    public function itReportsStructuredViolationsWhenAPayloadIsInvalid(): void
    {
        $violations = $this->validator->validate(
            UcpProtocolVersion::V20260825,
            new SchemaReference('profile.json#/$defs/platform_schema', SchemaDirection::Response),
            ['ucp' => ['version' => 'not-a-date']],
        );

        self::assertNotEmpty($violations);
        self::assertStringStartsWith('$', $violations[0]->path);
        self::assertNotSame('', $violations[0]->message);
    }

    #[Test]
    public function itNormalizesJsonSerializableObjectsLikeJsonObject(): void
    {
        $violations = $this->validator->validate(
            UcpProtocolVersion::V20260825,
            new SchemaReference('profile.json#/$defs/platform_schema', SchemaDirection::Response),
            new JsonObject([
                'ucp' => [
                    'version' => '2026-08-25',
                    'services' => JsonObject::empty(),
                    'capabilities' => JsonObject::empty(),
                    'payment_handlers' => JsonObject::empty(),
                ],
            ]),
        );

        self::assertSame([], $violations);
    }

    #[Test]
    public function itAcceptsFullHttpsSchemaUrisAndStdClassPayloads(): void
    {
        $violations = $this->validator->validate(
            UcpProtocolVersion::V20260825,
            new SchemaReference('https://ucp.dev/schemas/profile.json#/$defs/platform_schema', SchemaDirection::Response),
            json_decode($this->fixture('platform-2026-08-25.json'), false, 512, \JSON_THROW_ON_ERROR),
        );

        self::assertSame([], $violations);
    }

    #[Test]
    #[DataProvider('versions')]
    public function aCreateCartRequestWithLineItemsIsValid(UcpProtocolVersion $version): void
    {
        $violations = $this->validator->validate(
            $version,
            new SchemaReference('shopping/cart.json', SchemaDirection::Request, 'create_cart'),
            ['line_items' => self::LINE_ITEMS],
        );

        self::assertSame([], $violations);
    }

    #[Test]
    #[DataProvider('versions')]
    public function aCreateCartRequestWithoutTheRequiredLineItemsIsRejected(UcpProtocolVersion $version): void
    {
        $violations = $this->validator->validate(
            $version,
            new SchemaReference('shopping/cart.json', SchemaDirection::Request, 'create_cart'),
            ['buyer' => ['email' => 'buyer@example.com']],
        );

        self::assertNotSame([], $violations);
        self::assertStringContainsString('line_items', $violations[0]->message);
    }

    /**
     * `currency` is `ucp_request: omit`: ucp-schema removes it from `properties` as well as from
     * `required`, so its response-side `type: string` no longer constrains a request.
     */
    #[Test]
    #[DataProvider('versions')]
    public function anOmittedFieldIsNoLongerPartOfTheRequestSchema(UcpProtocolVersion $version): void
    {
        $violations = $this->validator->validate(
            $version,
            new SchemaReference('shopping/checkout.json', SchemaDirection::Request, 'create_checkout'),
            ['line_items' => self::LINE_ITEMS, 'currency' => 42],
        );

        self::assertSame([], $violations);
    }

    /**
     * `line_items` is required on create but `ucp_request: {"complete": "omit"}`: the complete
     * request has no `line_items` property left to constrain.
     */
    #[Test]
    #[DataProvider('versions')]
    public function theSameFieldIsConstrainedPerOperation(UcpProtocolVersion $version): void
    {
        $create = $this->validator->validate(
            $version,
            new SchemaReference('shopping/checkout.json', SchemaDirection::Request, 'create_checkout'),
            ['line_items' => 42],
        );
        $complete = $this->validator->validate(
            $version,
            new SchemaReference('shopping/checkout.json', SchemaDirection::Request, 'complete_checkout'),
            json_decode('{"payment":{},"line_items":42}', false, 512, \JSON_THROW_ON_ERROR),
        );

        self::assertSame(['$.line_items'], array_map(static fn ($violation): string => $violation->path, $create));
        self::assertSame([], $complete);
    }

    /**
     * A message `path` is an RFC 9535 JSONPath (`common/types/message_error.json`), as in the
     * spec's own `$.line_items[0]`.
     */
    #[Test]
    public function anArrayIndexIsABracketedIndexInThePath(): void
    {
        $violations = $this->validator->validate(
            UcpProtocolVersion::V20260825,
            new SchemaReference('shopping/checkout.json', SchemaDirection::Request, 'create_checkout'),
            ['line_items' => [['item' => ['id' => 'sku-1'], 'quantity' => 1], ['item' => ['id' => 'sku-2'], 'quantity' => 'two']]],
        );

        self::assertSame(['$.line_items[1].quantity'], array_map(static fn ($violation): string => $violation->path, $violations));
    }

    #[Test]
    public function aReverseDomainKeyIsABracketedNameInThePath(): void
    {
        $violations = $this->validator->validate(
            UcpProtocolVersion::V20260825,
            new SchemaReference('shopping/checkout.json', SchemaDirection::Request, 'complete_checkout'),
            ['payment' => new \stdClass(), 'signals' => ['dev.ucp.buyer_ip' => 5]],
        );

        self::assertSame(["$.signals['dev.ucp.buyer_ip']"], array_map(static fn ($violation): string => $violation->path, $violations));
    }

    #[Test]
    public function aQuoteAndABackslashInANameAreEscapedInThePath(): void
    {
        $violations = $this->validator->validate(
            UcpProtocolVersion::V20260825,
            new SchemaReference('shopping/checkout.json', SchemaDirection::Request, 'complete_checkout'),
            ['payment' => new \stdClass(), 'attribution' => ["it's\\a/b~c" => 5]],
        );

        self::assertSame(["$.attribution['it\\'s\\\\a/b~c']"], array_map(static fn ($violation): string => $violation->path, $violations));
    }

    /**
     * PHP turns the member name `"0"` into an integer key, so the path is decided by the payload:
     * a member of an object stays a name.
     */
    #[Test]
    public function aNumericMemberNameIsANameNotAnIndexInThePath(): void
    {
        $violations = $this->validator->validate(
            UcpProtocolVersion::V20260825,
            new SchemaReference('shopping/checkout.json', SchemaDirection::Request, 'complete_checkout'),
            json_decode('{"payment":{},"attribution":{"0":5}}', false, 512, \JSON_THROW_ON_ERROR),
        );

        self::assertSame(["$.attribution['0']"], array_map(static fn ($violation): string => $violation->path, $violations));
    }

    #[Test]
    #[DataProvider('versions')]
    public function anEmptyObjectMemberIsAnObjectToTheValidator(UcpProtocolVersion $version): void
    {
        $payload = json_decode('{"line_items":[{"item":{"id":"sku-1"},"quantity":1}],"buyer":{},"context":{}}', false, 512, \JSON_THROW_ON_ERROR);

        $violations = $this->validator->validate(
            $version,
            new SchemaReference('shopping/cart.json', SchemaDirection::Request, 'create_cart'),
            $payload,
        );

        self::assertSame([], $violations);
    }

    /**
     * `fulfillment` is not a checkout field: the fulfillment extension adds it. The checkout is
     * compiled with its extensions, so the field's shape is enforced; without them it was an
     * unknown member that `additionalProperties: true` let through whatever it held.
     */
    #[Test]
    #[DataProvider('versions')]
    public function aMalformedExtensionFieldIsRejectedOnCheckoutCreate(UcpProtocolVersion $version): void
    {
        $violations = $this->validator->validate(
            $version,
            new SchemaReference('shopping/checkout.json', SchemaDirection::Request, 'create_checkout'),
            ['line_items' => self::LINE_ITEMS, 'fulfillment' => 'garbage'],
        );

        self::assertSame(['$.fulfillment'], array_map(static fn ($violation): string => $violation->path, $violations));
    }

    #[Test]
    #[DataProvider('versions')]
    public function aMalformedDiscountsFieldIsRejectedOnCartCreate(UcpProtocolVersion $version): void
    {
        $violations = $this->validator->validate(
            $version,
            new SchemaReference('shopping/cart.json', SchemaDirection::Request, 'create_cart'),
            ['line_items' => self::LINE_ITEMS, 'discounts' => 42],
        );

        self::assertSame(['$.discounts'], array_map(static fn ($violation): string => $violation->path, $violations));
    }

    /**
     * `description` is required on a consent purpose but `ucp_request: omit`, so a buyer's consent
     * carries only the decision and its source. ucp-schema v2.0.0 still required it once the
     * extension was composed in.
     */
    #[Test]
    public function aConsentDecisionWithoutDescriptionIsValidOnCheckoutCreate(): void
    {
        $violations = $this->validator->validate(
            UcpProtocolVersion::V20260825,
            new SchemaReference('shopping/checkout.json', SchemaDirection::Request, 'create_checkout'),
            [
                'line_items' => self::LINE_ITEMS,
                'buyer' => ['consent' => ['dev.ucp.consent.marketing' => ['granted' => true, 'source' => 'platform']]],
            ],
        );

        self::assertSame([], $violations);
    }

    #[Test]
    public function aConsentDecisionThatIsNotABooleanIsRejectedOnCheckoutCreate(): void
    {
        $violations = $this->validator->validate(
            UcpProtocolVersion::V20260825,
            new SchemaReference('shopping/checkout.json', SchemaDirection::Request, 'create_checkout'),
            [
                'line_items' => self::LINE_ITEMS,
                'buyer' => ['consent' => ['dev.ucp.consent.marketing' => ['granted' => 'yes', 'source' => 'platform']]],
            ],
        );

        self::assertSame(["$.buyer.consent['dev.ucp.consent.marketing'].granted"], array_map(static fn ($violation): string => $violation->path, $violations));
    }

    /**
     * Split payments would make `payment.instruments` required on complete. Base checkout leaves it
     * optional, and the compiled set cannot tell whether split payments was negotiated, so the
     * extension is not composed (CS2a): a complete without instruments is what base checkout accepts.
     */
    #[Test]
    public function aCompleteWithoutInstrumentsIsValidBecauseSplitPaymentsIsNotComposed(): void
    {
        $violations = $this->validator->validate(
            UcpProtocolVersion::V20260825,
            new SchemaReference('shopping/checkout.json', SchemaDirection::Request, 'complete_checkout'),
            json_decode('{"payment":{}}', false, 512, \JSON_THROW_ON_ERROR),
        );

        self::assertSame([], $violations);
    }

    #[Test]
    public function aLegacyConsentFlagThatIsNotABooleanIsRejectedOnCheckoutCreate(): void
    {
        $violations = $this->validator->validate(
            UcpProtocolVersion::V20260408,
            new SchemaReference('shopping/checkout.json', SchemaDirection::Request, 'create_checkout'),
            ['line_items' => self::LINE_ITEMS, 'buyer' => ['consent' => ['marketing' => 'yes']]],
        );

        self::assertSame(['$.buyer.consent.marketing'], array_map(static fn ($violation): string => $violation->path, $violations));
    }

    #[Test]
    #[DataProvider('operationSchemas')]
    public function everyOperationSchemaAPackResolvesHasACompiledSchema(ProtocolPackInterface $pack, string $operation, SchemaDirection $direction): void
    {
        $this->validator->validate($pack->version(), $pack->resolveOperationSchema($operation, $direction), new \stdClass());

        $this->addToAssertionCount(1);
    }

    #[Test]
    public function itThrowsWhenTheSchemaRootDoesNotContainTheRequestedVersion(): void
    {
        $validator = new OpisSchemaValidator('/nonexistent/schema/root');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('2026-08-25');

        $validator->validate(
            UcpProtocolVersion::V20260825,
            new SchemaReference('profile.json', SchemaDirection::Response),
            new \stdClass(),
        );
    }

    #[Test]
    public function itThrowsWhenNoSchemaWasCompiledForTheReference(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('scripts/compile-ucp-schemas.sh');

        $this->validator->validate(
            UcpProtocolVersion::V20260825,
            new SchemaReference('shopping/checkout.json', SchemaDirection::Request, 'get_checkout'),
            new \stdClass(),
        );
    }

    /**
     * @return iterable<string, array{UcpProtocolVersion}>
     */
    public static function versions(): iterable
    {
        yield '2026-08-25' => [UcpProtocolVersion::V20260825];
        yield '2026-04-08' => [UcpProtocolVersion::V20260408];
    }

    /**
     * @return iterable<string, array{ProtocolPackInterface, string, SchemaDirection}>
     */
    public static function operationSchemas(): iterable
    {
        foreach ([new ProtocolPack20260825(), new ProtocolPack20260408()] as $pack) {
            foreach (['REQUEST_SCHEMAS' => SchemaDirection::Request, 'RESPONSE_SCHEMAS' => SchemaDirection::Response] as $constant => $direction) {
                $schemas = (new \ReflectionClassConstant($pack, $constant))->getValue();
                self::assertIsArray($schemas);

                foreach (array_keys($schemas) as $operation) {
                    yield sprintf('%s %s %s', $pack->version()->value, $direction->value, $operation) => [$pack, (string) $operation, $direction];
                }
            }
        }
    }

    private function fixture(string $name): string
    {
        return (string) file_get_contents(\dirname(__DIR__, 4) . '/core/tests/Fixtures/profile/' . $name);
    }
}
