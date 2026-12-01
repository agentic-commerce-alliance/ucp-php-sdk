<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Tests\Unit\Validation;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Protocol\SchemaDirection;
use Ucp\Sdk\Protocol\SchemaReference;
use Ucp\Sdk\Symfony\Validation\OpisSchemaValidator;
use Ucp\Sdk\Symfony\Validation\UcpRequestSchemaProjector;

#[CoversClass(UcpRequestSchemaProjector::class)]
#[CoversClass(OpisSchemaValidator::class)]
final class UcpRequestSchemaProjectorTest extends TestCase
{
    #[Test]
    public function itValidatesCreateCartRequestAgainstProjectedAnnotatedSchema(): void
    {
        $validator = new OpisSchemaValidator();
        $ref = new SchemaReference('shopping/cart.json', SchemaDirection::Request, 'create_cart');

        $validPayload = [
            'line_items' => [
                [
                    'item' => ['id' => 'sku-1'],
                    'quantity' => 2,
                ],
            ],
        ];

        self::assertSame([], $validator->validate(UcpProtocolVersion::V20260825, $ref, $validPayload));
        self::assertSame([], $validator->validate(UcpProtocolVersion::V20260408, $ref, $validPayload));
    }

    #[Test]
    public function itRejectsCreateCartRequestMissingRequiredLineItems(): void
    {
        $validator = new OpisSchemaValidator();
        $ref = new SchemaReference('shopping/cart.json', SchemaDirection::Request, 'create_cart');

        $violations = $validator->validate(UcpProtocolVersion::V20260825, $ref, ['currency' => 'USD']);

        self::assertNotSame([], $violations);
    }

    #[Test]
    public function anEmptyObjectMemberIsAnObjectToTheValidator(): void
    {
        $validator = new OpisSchemaValidator();
        $ref = new SchemaReference('shopping/cart.json', SchemaDirection::Request, 'create_cart');
        $payload = json_decode('{"line_items":[{"item":{"id":"sku-1"},"quantity":1}],"buyer":{},"context":{}}', false, 512, \JSON_THROW_ON_ERROR);

        self::assertSame([], $validator->validate(UcpProtocolVersion::V20260825, $ref, $payload));
        self::assertSame([], $validator->validate(UcpProtocolVersion::V20260408, $ref, $payload));
    }

    #[Test]
    public function anOmittedFieldIsNoLongerPartOfTheRequestSchema(): void
    {
        $validator = new OpisSchemaValidator();
        $ref = new SchemaReference('shopping/cart.json', SchemaDirection::Request, 'create_cart');
        $payload = ['line_items' => [['item' => ['id' => 'sku-1'], 'quantity' => 1]], 'currency' => 42];

        self::assertSame([], $validator->validate(UcpProtocolVersion::V20260825, $ref, $payload));
    }

    #[Test]
    public function omitRemovesThePropertyAndOptionalOnlyLiftsTheRequirement(): void
    {
        $schema = self::schema('{"type":"object","required":["id","note","line_items"],"properties":{"id":{"type":"string","ucp_request":"omit"},"note":{"type":"string","ucp_request":"optional"},"line_items":{"type":"array","ucp_request":"required"},"email":{"type":"string","ucp_request":"required"}}}');

        $projected = UcpRequestSchemaProjector::project($schema, 'create');

        self::assertEquals(self::schema('{"type":"object","required":["line_items","email"],"properties":{"note":{"type":"string"},"line_items":{"type":"array"},"email":{"type":"string"}}}'), $projected);
    }

    #[Test]
    public function aPerOperationRuleAppliesOnlyToItsOperation(): void
    {
        $schema = '{"type":"object","properties":{"id":{"type":"string","ucp_request":{"create":"omit","update":"required"}}}}';

        self::assertEquals(self::schema('{"type":"object","properties":{}}'), UcpRequestSchemaProjector::project(self::schema($schema), 'create'));
        self::assertEquals(self::schema('{"type":"object","required":["id"],"properties":{"id":{"type":"string"}}}'), UcpRequestSchemaProjector::project(self::schema($schema), 'update'));
    }

    #[Test]
    public function aTransitionAppliesItsFromRule(): void
    {
        $schema = self::schema('{"type":"object","required":["status"],"properties":{"status":{"type":"string","ucp_request":{"complete":{"transition":{"from":"optional","to":"omit","description":"x"}}}}}}');

        self::assertEquals(self::schema('{"type":"object","properties":{"status":{"type":"string"}}}'), UcpRequestSchemaProjector::project($schema, 'complete'));
    }

    #[Test]
    public function nestedSchemasAreProjectedAndAnEmptyObjectConstStaysAnObject(): void
    {
        $schema = self::schema('{"$defs":{"item":{"type":"object","properties":{"id":{"type":"string","ucp_request":"omit"}}}},"anyOf":[{"const":{}}]}');

        $projected = UcpRequestSchemaProjector::project($schema, 'create');

        self::assertSame('{"$defs":{"item":{"type":"object","properties":{}}},"anyOf":[{"const":{}}]}', json_encode($projected, \JSON_UNESCAPED_SLASHES));
    }

    private static function schema(string $json): \stdClass
    {
        $decoded = json_decode($json, false, 512, \JSON_THROW_ON_ERROR);
        self::assertInstanceOf(\stdClass::class, $decoded);

        return $decoded;
    }
}
