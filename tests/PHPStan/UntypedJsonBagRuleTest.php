<?php

declare(strict_types=1);

namespace Ucp\Tests\PHPStan;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PHPUnit\Framework\Attributes\Test;
use Ucp\Tools\PHPStan\UntypedJsonBagCollector;
use Ucp\Tools\PHPStan\UntypedJsonBagRule;

/**
 * @extends RuleTestCase<UntypedJsonBagRule>
 */
final class UntypedJsonBagRuleTest extends RuleTestCase
{
    private const BAGS = __DIR__ . '/Fixture/Watched/Bags.php';
    private const CLEAN = __DIR__ . '/Fixture/Watched/Clean.php';
    private const OUTSIDE = __DIR__ . '/Fixture/Unwatched/Outside.php';
    private const PINNED = __DIR__ . '/../../packages/core/resources/schema/pinned';

    private string $allowlistFile;

    protected function setUp(): void
    {
        $this->allowlistFile = sys_get_temp_dir() . '/ucp-untyped-json-bag-' . bin2hex(random_bytes(4)) . '.php';
        $this->writeAllowlist([]);
    }

    protected function tearDown(): void
    {
        unlink($this->allowlistFile);
    }

    protected function getRule(): Rule
    {
        return new UntypedJsonBagRule($this->allowlistFile, self::PINNED, $this->createReflectionProvider());
    }

    protected function getCollectors(): array
    {
        return [new UntypedJsonBagCollector(['Ucp\\Tests\\PHPStan\\Fixture\\Watched'])];
    }

    #[Test]
    public function reportsEveryPublicOrProtectedMemberHoldingAnArrayOfMixed(): void
    {
        $bags = 'Ucp\\Tests\\PHPStan\\Fixture\\Watched\\Bags';
        $tail = '. Give it a domain type, or allowlist it in ' . basename($this->allowlistFile) . ' with the pinned schema that leaves it open.';

        $this->analyse([self::BAGS], [
            [$bags . '::$documented is an untyped JSON bag (array<string, mixed>)' . $tail, 10],
            [$bags . '::$native is an untyped JSON bag (array)' . $tail, 12],
            [$bags . '::$nested is an untyped JSON bag (list<array<string, mixed>>)' . $tail, 15],
            [$bags . '::$nullable is an untyped JSON bag (array<string, mixed>|null)' . $tail, 18],
            [$bags . '::$inherited is an untyped JSON bag (array<string, mixed>)' . $tail, 27],
            [$bags . '::$promoted is an untyped JSON bag (array<string, mixed>)' . $tail, 37],
            [$bags . '::encode($payload) is an untyped JSON bag (array<string, mixed>)' . $tail, 48],
            [$bags . '::encode() is an untyped JSON bag (array<string, mixed>)' . $tail, 48],
        ]);
    }

    #[Test]
    public function ignoresClassesOutsideTheWatchedNamespaces(): void
    {
        $this->analyse([self::OUTSIDE], []);
    }

    #[Test]
    public function acceptsAllowlistedMembers(): void
    {
        $bags = 'Ucp\\Tests\\PHPStan\\Fixture\\Watched\\Bags';
        $this->writeAllowlist([
            $bags . '::$documented' => 'spec-open: schemas/shopping/types/buyer.json has additionalProperties: true.',
            $bags . '::$native' => 'TODO: type before 1.0. Closed schema.',
            $bags . '::$nested' => 'TODO: type before 1.0. Closed schema.',
            $bags . '::$nullable' => 'TODO: type before 1.0. Closed schema.',
            $bags . '::$inherited' => 'TODO: type before 1.0. Closed schema.',
            $bags . '::$promoted' => 'external-open: RFC 7519 claims.',
            $bags . '::encode($payload)' => 'wire: a decoded document.',
            $bags . '::encode()' => 'wire: an encoded document.',
        ]);

        $this->analyse([self::BAGS], []);
    }

    #[Test]
    public function failsOnAnEntryWhoseMemberIsTypedNow(): void
    {
        $this->writeAllowlist([
            'Ucp\\Tests\\PHPStan\\Fixture\\Watched\\Clean::$names' => 'TODO: type before 1.0. Typed since.',
        ]);

        $this->analyse([self::CLEAN], [
            ['Allowlist entry Ucp\\Tests\\PHPStan\\Fixture\\Watched\\Clean::$names matches no untyped JSON bag any more. Remove it.', 6],
        ]);
    }

    #[Test]
    public function failsOnAnEntryWhoseClassIsGone(): void
    {
        $this->writeAllowlist([
            'Ucp\\Tests\\PHPStan\\Fixture\\Watched\\Deleted::$bag' => 'TODO: type before 1.0. Deleted since.',
        ]);

        $this->analyse([self::CLEAN], [
            ['Allowlist entry Ucp\\Tests\\PHPStan\\Fixture\\Watched\\Deleted::$bag matches no untyped JSON bag any more. Remove it.', 6],
        ]);
    }

    #[Test]
    public function keepsTheEntryOfAClassThisRunDidNotAnalyse(): void
    {
        $this->writeAllowlist([
            'Ucp\\Tests\\PHPStan\\Fixture\\Watched\\NotAnalysed::$bag' => 'TODO: type before 1.0. Analysed in a full run only.',
        ]);

        $this->analyse([self::CLEAN], []);
    }

    #[Test]
    public function requiresAKnownMarker(): void
    {
        $this->writeAllowlist([
            'Ucp\\Tests\\PHPStan\\Fixture\\Watched\\NotAnalysed::$bag' => 'needed for now',
        ]);

        $this->analyse([self::CLEAN], [
            ['Allowlist entry Ucp\\Tests\\PHPStan\\Fixture\\Watched\\NotAnalysed::$bag needs a reason starting with "spec-open:", "external-open:", "wire:" or "TODO: type before 1.0".', 6],
        ]);
    }

    #[Test]
    public function requiresSpecOpenToCiteAPinnedSchemaThatExists(): void
    {
        $this->writeAllowlist([
            'Ucp\\Tests\\PHPStan\\Fixture\\Watched\\NotAnalysed::$bag' => 'spec-open: schemas/shopping/types/nothing_here.json',
        ]);

        $this->analyse([self::CLEAN], [
            ['Allowlist entry Ucp\\Tests\\PHPStan\\Fixture\\Watched\\NotAnalysed::$bag cites schemas/shopping/types/nothing_here.json, which no pinned UCP version contains.', 6],
        ]);
    }

    #[Test]
    public function acceptsSpecOpenCitingAPinnedSchema(): void
    {
        $this->writeAllowlist([
            'Ucp\\Tests\\PHPStan\\Fixture\\Watched\\NotAnalysed::$bag' => 'spec-open: schemas/shopping/types/buyer.json has additionalProperties: true.',
        ]);

        $this->analyse([self::CLEAN], []);
    }

    #[Test]
    public function requiresExternalOpenToNameAnRfcOrPsr(): void
    {
        $this->writeAllowlist([
            'Ucp\\Tests\\PHPStan\\Fixture\\Watched\\NotAnalysed::$bag' => 'external-open: the JWT spec',
        ]);

        $this->analyse([self::CLEAN], [
            ['Allowlist entry Ucp\\Tests\\PHPStan\\Fixture\\Watched\\NotAnalysed::$bag is external-open but names no RFC or PSR.', 6],
        ]);
    }

    /**
     * @param array<string, string> $entries
     */
    private function writeAllowlist(array $entries): void
    {
        $lines = ['<?php', '', 'declare(strict_types=1);', '', 'return ['];
        foreach ($entries as $key => $reason) {
            $lines[] = '    ' . var_export($key, true) . ' => ' . var_export($reason, true) . ',';
        }
        $lines[] = '];';
        file_put_contents($this->allowlistFile, implode("\n", $lines) . "\n");
    }
}
