<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Tests\Integration;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Tools\ComplexityReport;

/**
 * The expected values are counted by hand from McCabe's definition with pdepend's `ccn2`
 * decision points, not read back from the implementation.
 */
final class ComplexityReportCyclomaticTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/ucp-cyclomatic-' . bin2hex(random_bytes(4));
        mkdir($this->root . '/src', 0777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->root . '/src/*.php') ?: [] as $file) {
            unlink($file);
        }
        rmdir($this->root . '/src');
        rmdir($this->root);
    }

    #[Test]
    public function countsOnePathPlusEveryDecisionPoint(): void
    {
        $this->writeSource('Branches.php', <<<'PHP'
            <?php
            namespace Ucp\Sdk\Internal;

            final class Branches
            {
                public function straight(): int
                {
                    return 1;
                }

                public function everyKind(array $items, int $mode, bool $a, bool $b): int
                {
                    if ($a) {                                  // +1
                        $mode = 1;
                    } elseif ($b) {                            // +1
                        $mode = 2;
                    } else {
                        $mode = 3;
                    }
                    for ($i = 0; $i < 3; $i++) {}              // +1
                    foreach ($items as $item) {}               // +1
                    while ($a) { $a = false; }                 // +1
                    do { $b = false; } while ($b);             // +1
                    try {
                        $mode++;
                    } catch (\RuntimeException $e) {           // +1
                    } catch (\LogicException $e) {             // +1
                    }
                    switch ($mode) {
                        case 1:                                // +1
                        case 2:                                // +1
                            break;
                        default:
                    }
                    $x = $a ? 1 : 2;                           // +1
                    $y = $mode ?: 3;                           // +1
                    $z = $mode ?? 4;
                    $w = ($a && $b) || ($a and $b) || ($a or $b) || ($a xor $b); // && || and || or || xor: +7

                    return $x + $y + $z + (int) $w;
                }
            }
            PHP);

        self::assertSame(1, $this->cyclomaticOf('Ucp\Sdk\Internal\Branches::straight'));
        self::assertSame(20, $this->cyclomaticOf('Ucp\Sdk\Internal\Branches::everyKind'));
    }

    #[Test]
    public function countsEveryNonDefaultMatchConditionLikeACaseLabel(): void
    {
        $this->writeSource('Matcher.php', <<<'PHP'
            <?php
            namespace Ucp\Sdk\Internal;

            final class Matcher
            {
                public function label(int $code): string
                {
                    return match ($code) {
                        1, 2 => 'low',
                        3 => 'mid',
                        default => 'high',
                    };
                }
            }
            PHP);

        self::assertSame(4, $this->cyclomaticOf('Ucp\Sdk\Internal\Matcher::label'));
    }

    #[Test]
    public function countsClosuresTowardsTheEnclosingFunctionButMeasuresAnAnonymousClassOnItsOwn(): void
    {
        $this->writeSource('Nested.php', <<<'PHP'
            <?php
            namespace Ucp\Sdk\Internal;

            final class Nested
            {
                public function filter(array $items): array
                {
                    return array_filter($items, static fn (int $item): bool => $item > 0 && $item < 10);
                }

                public function factory(bool $enabled): ?object
                {
                    if (!$enabled) {
                        return null;
                    }

                    return new class () {
                        public function check(int $value): bool
                        {
                            return $value > 0 ? true : false;
                        }
                    };
                }
            }
            PHP);

        self::assertSame(2, $this->cyclomaticOf('Ucp\Sdk\Internal\Nested::filter'));
        self::assertSame(2, $this->cyclomaticOf('Ucp\Sdk\Internal\Nested::factory'));
        self::assertSame(2, $this->cyclomaticOf('class@anonymous(src/Nested.php:17)::check'));
    }

    private function writeSource(string $name, string $code): void
    {
        file_put_contents($this->root . '/src/' . $name, $code);
    }

    private function cyclomaticOf(string $symbol): int
    {
        foreach ((new ComplexityReport($this->root, ['src']))->analyse()['functions'] as $function) {
            if ($function['symbol'] === $symbol) {
                return $function['cyclomatic'];
            }
        }

        self::fail(sprintf('No function %s in the report.', $symbol));
    }
}
