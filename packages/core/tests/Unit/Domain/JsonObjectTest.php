<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Domain;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Domain\Common\JsonObject;

#[CoversClass(JsonObject::class)]
final class JsonObjectTest extends TestCase
{
    #[Test]
    public function itSerialisesAnEmptyObjectAsBracesNotBrackets(): void
    {
        self::assertSame('{}', json_encode(new JsonObject(), JSON_THROW_ON_ERROR));
        self::assertSame('{}', json_encode(JsonObject::empty(), JSON_THROW_ON_ERROR));
        self::assertEquals(new \stdClass(), JsonObject::empty()->jsonSerialize());
        self::assertTrue(JsonObject::empty()->isEmpty());
    }

    #[Test]
    public function itSerialisesMembersAsAnObject(): void
    {
        $object = new JsonObject(['a' => 1, 'nested' => ['b' => true]]);

        self::assertSame('{"a":1,"nested":{"b":true}}', json_encode($object, JSON_THROW_ON_ERROR));
        self::assertFalse($object->isEmpty());
        self::assertSame(['a' => 1, 'nested' => ['b' => true]], $object->toArray());
    }

    #[Test]
    public function itKeepsAnObjectWhoseKeysLookNumericButAreNotAList(): void
    {
        self::assertSame('{"1":"x","2":"y"}', json_encode(new JsonObject([1 => 'x', 2 => 'y']), JSON_THROW_ON_ERROR));
    }

    #[Test]
    public function itRefusesAListBecauseItWouldBeAnArray(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $list = ['x', 'y'];

        json_encode(new JsonObject($list));
    }

    #[Test]
    public function itKeepsAnEmptyMapInsideAnEnvelopeAnObject(): void
    {
        self::assertSame('{"ucp":{"services":{}}}', json_encode(['ucp' => ['services' => JsonObject::empty()]], JSON_THROW_ON_ERROR));
    }
}
