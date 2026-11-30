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
}
