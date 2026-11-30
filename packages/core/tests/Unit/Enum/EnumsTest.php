<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Enum;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Enum\OrderLineStatus;
use Ucp\Sdk\Enum\SignatureAlgorithm;
use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Enum\UcpResponseStatus;

#[CoversClass(UcpProtocolVersion::class)]
#[CoversClass(UcpCapability::class)]
#[CoversClass(SignatureAlgorithm::class)]
final class EnumsTest extends TestCase
{
    #[Test]
    public function itNamesTheCurrentVersionAndServesBothNewestFirst(): void
    {
        self::assertSame(UcpProtocolVersion::V20260825, UcpProtocolVersion::current());
        self::assertSame(
            [UcpProtocolVersion::V20260825, UcpProtocolVersion::V20260408],
            UcpProtocolVersion::servableVersions(),
        );
        self::assertSame('2026-04-08', UcpProtocolVersion::V20260408->value);
        self::assertSame('2026-08-25', UcpProtocolVersion::V20260825->value);
    }

    #[Test]
    public function itListsEveryKnownVersionString(): void
    {
        self::assertSame(['2026-04-08', '2026-08-25'], UcpProtocolVersion::knownVersions());
    }

    #[Test]
    public function itDefinesNoUmbrellaCatalogCapability(): void
    {
        self::assertNotContains('dev.ucp.shopping.catalog', array_map(static fn (UcpCapability $capability): string => $capability->value, UcpCapability::cases()));
        self::assertSame('dev.ucp.shopping.catalog.search', UcpCapability::CatalogSearch->value);
        self::assertSame('dev.ucp.shopping.catalog.lookup', UcpCapability::CatalogLookup->value);
    }

    #[Test]
    public function itUsesTheCapabilityIdsOfThePinnedSchemas(): void
    {
        $pinned = [];
        foreach ([UcpProtocolVersion::V20260825, UcpProtocolVersion::V20260408] as $version) {
            foreach ($this->capabilityNames(__DIR__ . '/../../../resources/schema/pinned/' . $version->value) as $name) {
                $pinned[$name] = true;
            }
        }

        $ids = array_map(static fn (UcpCapability $capability): string => $capability->value, UcpCapability::cases());

        self::assertSame([], array_values(array_diff($ids, array_keys($pinned))), 'every enum id is a capability the pinned schemas define');
        self::assertSame([], array_values(array_diff(array_keys($pinned), $ids)), 'every capability the pinned schemas define is in the enum');
    }

    /**
     * Capability schemas carry the capability id as their top-level `name`; nested `$defs`
     * keys that merely repeat an id are not definitions.
     *
     * @return list<string>
     */
    private function capabilityNames(string $schemaRoot): array
    {
        $names = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($schemaRoot, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            if (! $file instanceof \SplFileInfo || $file->getExtension() !== 'json') {
                continue;
            }

            $document = json_decode((string) file_get_contents($file->getPathname()), true, 512, JSON_THROW_ON_ERROR);
            if (is_array($document) && isset($document['name']) && is_string($document['name']) && str_starts_with($document['name'], 'dev.ucp.')) {
                $names[] = $document['name'];
            }
        }

        return $names;
    }

    #[Test]
    public function itKnowsTheResponseStatusesAndLineStatusesTheSpecDefines(): void
    {
        self::assertSame(['success', 'error'], array_map(static fn (UcpResponseStatus $status): string => $status->value, UcpResponseStatus::cases()));
        self::assertSame(
            ['processing', 'partial', 'fulfilled', 'removed'],
            array_map(static fn (OrderLineStatus $status): string => $status->value, OrderLineStatus::cases()),
        );
    }

    /**
     * @return iterable<string, array{SignatureAlgorithm, string, string, string}>
     */
    public static function algorithms(): iterable
    {
        yield 'ES256' => [SignatureAlgorithm::Es256, 'ES256', 'ecdsa-p256-sha256', 'P-256'];
        yield 'ES384' => [SignatureAlgorithm::Es384, 'ES384', 'ecdsa-p384-sha384', 'P-384'];
        yield 'Ed25519' => [SignatureAlgorithm::Ed25519, 'EdDSA', 'ed25519', 'Ed25519'];
    }

    #[Test]
    #[DataProvider('algorithms')]
    public function itResolvesAnAlgorithmUnderBothOfItsNames(SignatureAlgorithm $algorithm, string $jwaName, string $wireName, string $curve): void
    {
        self::assertSame($wireName, $algorithm->wireIdentifier());
        self::assertSame($curve, $algorithm->curve());
        self::assertSame($algorithm, SignatureAlgorithm::fromIdentifier($jwaName));
        self::assertSame($algorithm, SignatureAlgorithm::fromIdentifier($wireName));
        self::assertSame($algorithm, SignatureAlgorithm::tryFromIdentifier($wireName));
    }

    #[Test]
    public function itDescribesTheEcdsaCoordinateWidthsAndKeyTypes(): void
    {
        self::assertSame(32, SignatureAlgorithm::Es256->coordinateBytes());
        self::assertSame(48, SignatureAlgorithm::Es384->coordinateBytes());
        self::assertTrue(SignatureAlgorithm::Es256->requiresDerConversion());
        self::assertFalse(SignatureAlgorithm::Ed25519->requiresDerConversion());
        self::assertSame('EC', SignatureAlgorithm::Es256->keyType());
        self::assertSame('OKP', SignatureAlgorithm::Ed25519->keyType());
    }

    #[Test]
    public function itRefusesACoordinateWidthForEd25519(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        SignatureAlgorithm::Ed25519->coordinateBytes();
    }

    #[Test]
    public function itRefusesAnUnknownAlgorithmIdentifier(): void
    {
        self::assertNull(SignatureAlgorithm::tryFromIdentifier('rsa-pss-sha512'));

        $this->expectException(\InvalidArgumentException::class);

        SignatureAlgorithm::fromIdentifier('rsa-pss-sha512');
    }
}
