<?php

declare(strict_types=1);

namespace Ucp\Tools\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Expr\Variable;
use PHPStan\Analyser\Scope;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Fails on `$_ENV` and `$_SERVER` outside the classes that resolve the environment and the exempt
 * directories (the test suites, which set and clear the process environment for the code under
 * test rather than resolve configuration from it).
 *
 * Under `php -S` an exported variable reaches neither superglobal: `variables_order` governs the
 * first and CGI-style population the second. Reading them directly made the reference merchant
 * fall back to the wrong base URI (3cfd5f9) and run the conformance lane in `dev` (1f67a52).
 *
 * @implements Rule<Variable>
 */
final class EnvironmentSuperglobalRule implements Rule
{
    private const SUPERGLOBALS = ['_ENV', '_SERVER'];

    /**
     * @param list<string> $resolvers   classes allowed to read the superglobals, after `getenv()`
     * @param list<string> $exemptPaths directories whose files may touch them
     */
    public function __construct(
        private readonly array $resolvers,
        private readonly array $exemptPaths = [],
    ) {
    }

    public function getNodeType(): string
    {
        return Variable::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        if (!is_string($node->name) || !in_array($node->name, self::SUPERGLOBALS, true)) {
            return [];
        }
        foreach ($this->exemptPaths as $path) {
            if (str_starts_with($scope->getFile(), rtrim($path, '/') . '/')) {
                return [];
            }
        }
        $class = $scope->getClassReflection()?->getName();
        if ($class !== null && in_array($class, $this->resolvers, true)) {
            return [];
        }

        return [
            RuleErrorBuilder::message(sprintf(
                '$%s is not the environment under php -S. Read it through %s, which consults getenv() first.',
                $node->name,
                implode(' or ', $this->resolvers),
            ))
                ->identifier('ucp.environmentSuperglobal')
                ->build(),
        ];
    }
}
