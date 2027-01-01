<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Tests\Unit;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

/**
 * Core and the bundle are tagged together with one version, which the root composer.json forces
 * on both path repositories until the tag exists. A bundle constraint that does not admit that
 * version makes every install of the bundle fail; one that admits an older major lets a 1.x
 * bundle run on a 0.0.x core (review finding 16).
 */
final class BundleComposerConstraintTest extends TestCase
{
    #[Test]
    public function itRequiresCoreWithACaretRangeAdmittingTheVersionBeingReleased(): void
    {
        $require = self::composerJson(__DIR__ . '/../../composer.json')['require'];
        self::assertIsArray($require);
        $constraint = $require['ucp-php-sdk/core'];
        self::assertIsString($constraint);
        $label = self::forcedVersion('ucp-php-sdk/core');

        self::assertMatchesRegularExpression('/^\^\d+\.\d+$/', $constraint);
        [$major, $minor] = array_map(intval(...), explode('.', substr($constraint, 1)));
        $ceiling = $major > 0 ? ($major + 1) . '.0.0' : '0.' . ($minor + 1) . '.0';

        self::assertTrue(version_compare($label, $major . '.' . $minor . '.0', '>='), $constraint . ' excludes ' . $label);
        self::assertTrue(version_compare($label, $ceiling, '<'), $constraint . ' excludes ' . $label);
    }

    #[Test]
    public function itTagsCoreAndTheBundleWithTheSameVersion(): void
    {
        self::assertSame(self::forcedVersion('ucp-php-sdk/core'), self::forcedVersion('ucp-php-sdk/symfony-bundle'));
    }

    private static function forcedVersion(string $package): string
    {
        $repositories = self::composerJson(__DIR__ . '/../../../../composer.json')['repositories'];
        self::assertIsArray($repositories);

        foreach ($repositories as $repository) {
            self::assertIsArray($repository);
            $options = $repository['options'] ?? [];
            self::assertIsArray($options);
            $versions = $options['versions'] ?? [];
            self::assertIsArray($versions);

            if (isset($versions[$package])) {
                self::assertIsString($versions[$package]);

                return $versions[$package];
            }
        }

        self::fail('The root composer.json forces no version on ' . $package . '.');
    }

    /**
     * @return array<string, mixed>
     */
    private static function composerJson(string $path): array
    {
        $composerJson = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
        self::assertIsArray($composerJson);

        /** @var array<string, mixed> $composerJson */
        return $composerJson;
    }
}
