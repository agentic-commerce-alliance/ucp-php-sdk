<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Tests\Unit\Validation;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Domain\Common\JsonObject;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Protocol\SchemaDirection;
use Ucp\Sdk\Protocol\SchemaReference;
use Ucp\Sdk\Symfony\Validation\OpisSchemaValidator;

#[CoversClass(OpisSchemaValidator::class)]
final class OpisSchemaValidatorTest extends TestCase
{
    private OpisSchemaValidator $validator;

    protected function setUp(): void
    {
        $this->validator = new OpisSchemaValidator();
    }

    #[Test]
    public function itValidatesA20260825PlatformProfileAgainstThePinnedSchema(): void
    {
        $document = json_decode($this->fixture('platform-2026-08-25.json'), true, 512, \JSON_THROW_ON_ERROR);

        $violations = $this->validator->validate(
            UcpProtocolVersion::V20260825,
            new SchemaReference('profile.json#/$defs/platform_schema', SchemaDirection::Request),
            $document,
        );

        self::assertSame([], $violations);
    }

    #[Test]
    public function itValidatesA20260408PlatformProfileAgainstTheLegacyDiscoverySchema(): void
    {
        $document = json_decode($this->fixture('platform-2026-04-08.json'), true, 512, \JSON_THROW_ON_ERROR);

        $violations = $this->validator->validate(
            UcpProtocolVersion::V20260408,
            new SchemaReference('discovery/profile.json#/$defs/platform_profile', SchemaDirection::Request),
            $document,
        );

        self::assertSame([], $violations);
    }

    #[Test]
    public function itReportsStructuredViolationsWhenAPayloadIsInvalid(): void
    {
        $violations = $this->validator->validate(
            UcpProtocolVersion::V20260825,
            new SchemaReference('profile.json#/$defs/platform_schema', SchemaDirection::Request),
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
            new SchemaReference('profile.json#/$defs/platform_schema', SchemaDirection::Request),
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
        $payload = json_decode($this->fixture('platform-2026-08-25.json'), false, 512, \JSON_THROW_ON_ERROR);

        $violations = $this->validator->validate(
            UcpProtocolVersion::V20260825,
            new SchemaReference('https://ucp.dev/schemas/profile.json#/$defs/platform_schema', SchemaDirection::Request),
            $payload,
        );

        self::assertSame([], $violations);
    }

    #[Test]
    public function itThrowsWhenTheSchemaRootDoesNotContainTheRequestedVersion(): void
    {
        $validator = new OpisSchemaValidator('/nonexistent/schema/root');

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('2026-08-25');

        $validator->validate(
            UcpProtocolVersion::V20260825,
            new SchemaReference('profile.json', SchemaDirection::Request),
            new \stdClass(),
        );
    }

    private function fixture(string $name): string
    {
        return (string) file_get_contents(\dirname(__DIR__, 4) . '/core/tests/Fixtures/profile/' . $name);
    }
}
