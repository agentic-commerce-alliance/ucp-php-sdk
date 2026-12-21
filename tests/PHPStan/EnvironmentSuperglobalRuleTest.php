<?php

declare(strict_types=1);

namespace Ucp\Tests\PHPStan;

use PHPStan\Rules\Rule;
use PHPStan\Testing\RuleTestCase;
use PHPUnit\Framework\Attributes\Test;
use Ucp\Tools\PHPStan\EnvironmentSuperglobalRule;

/**
 * @extends RuleTestCase<EnvironmentSuperglobalRule>
 */
final class EnvironmentSuperglobalRuleTest extends RuleTestCase
{
    private const FIXTURES = __DIR__ . '/Fixture/Environment';
    private const RESOLVER = 'Ucp\\Tests\\PHPStan\\Fixture\\Environment\\Resolver';
    private const ADVICE = 'is not the environment under php -S. Read it through ' . self::RESOLVER . ', which consults getenv() first.';

    /** @var list<string> */
    private array $exemptPaths = [];

    protected function getRule(): Rule
    {
        return new EnvironmentSuperglobalRule([self::RESOLVER], $this->exemptPaths);
    }

    #[Test]
    public function reportsAClassReadingTheSuperglobals(): void
    {
        $this->analyse([self::FIXTURES . '/Reader.php'], [
            ['$_ENV ' . self::ADVICE, 11],
            ['$_SERVER ' . self::ADVICE, 11],
        ]);
    }

    #[Test]
    public function reportsAFrontControllerReadingTheSuperglobals(): void
    {
        $this->analyse([self::FIXTURES . '/front-controller.php'], [
            ['$_SERVER ' . self::ADVICE, 5],
            ['$_SERVER ' . self::ADVICE, 6],
        ]);
    }

    #[Test]
    public function acceptsTheResolver(): void
    {
        $this->analyse([self::FIXTURES . '/Resolver.php'], []);
    }

    #[Test]
    public function acceptsAnExemptDirectory(): void
    {
        $this->exemptPaths = [self::FIXTURES];

        $this->analyse([self::FIXTURES . '/Reader.php'], []);
    }
}
