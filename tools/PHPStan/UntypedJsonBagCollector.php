<?php

declare(strict_types=1);

namespace Ucp\Tools\PHPStan;

use PhpParser\Node;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Property;
use PHPStan\Analyser\Scope;
use PHPStan\Collectors\Collector;
use PHPStan\Node\InClassNode;
use PHPStan\Reflection\ClassReflection;
use PHPStan\Type\MixedType;
use PHPStan\Type\Type;
use PHPStan\Type\UnionType;
use PHPStan\Type\VerbosityLevel;

/**
 * Collects every public or protected property, parameter and return type of a class in one of
 * the watched namespaces whose type holds an array with `mixed` values: `array<string, mixed>`,
 * `list<array<string, mixed>>`, or a native `array` without a PHPDoc value type.
 *
 * Classes without such a member are collected too, with no hits, so that
 * {@see UntypedJsonBagRule} can tell a stale allowlist entry from a class that was not analysed.
 *
 * @implements Collector<InClassNode, array{class: string, hits: list<array{member: string, line: int, type: string}>}>
 */
final class UntypedJsonBagCollector implements Collector
{
    /**
     * @param list<string> $namespaces namespace prefixes, without a trailing backslash
     */
    public function __construct(private readonly array $namespaces)
    {
    }

    public function getNodeType(): string
    {
        return InClassNode::class;
    }

    public function processNode(Node $node, Scope $scope): ?array
    {
        $class = $node->getClassReflection();
        if ($class->isAnonymous() || !$this->isWatched($class->getName())) {
            return null;
        }

        $hits = [];
        foreach ($node->getOriginalNode()->stmts as $statement) {
            if ($statement instanceof Property && !$statement->isPrivate()) {
                foreach ($statement->props as $property) {
                    $name = $property->name->toString();
                    $type = $class->getNativeProperty($name)->getReadableType();
                    $this->record($hits, '$' . $name, $statement->getStartLine(), $type);
                }
            }

            if ($statement instanceof ClassMethod && !$statement->isPrivate()) {
                $this->collectMethod($hits, $class, $statement);
            }
        }

        return ['class' => $class->getName(), 'hits' => $hits];
    }

    /**
     * @param list<array{member: string, line: int, type: string}> $hits
     */
    private function collectMethod(array &$hits, ClassReflection $class, ClassMethod $method): void
    {
        $name = $method->name->toString();
        $variant = $class->getNativeMethod($name)->getOnlyVariant();
        $parameterTypes = [];
        foreach ($variant->getParameters() as $parameter) {
            $parameterTypes[$parameter->getName()] = $parameter->getType();
        }

        foreach ($method->params as $param) {
            if (!$param->var instanceof Node\Expr\Variable || !is_string($param->var->name)) {
                continue;
            }
            $parameter = $param->var->name;
            if ($param->isPromoted()) {
                // A promoted parameter is the property; report it once, as the property.
                if ($param->isPrivate()) {
                    continue;
                }
                $type = $class->getNativeProperty($parameter)->getReadableType();
                $this->record($hits, '$' . $parameter, $param->getStartLine(), $type);

                continue;
            }
            $type = $parameterTypes[$parameter] ?? null;
            if ($type !== null) {
                $this->record($hits, $name . '($' . $parameter . ')', $param->getStartLine(), $type);
            }
        }

        $this->record($hits, $name . '()', $method->getStartLine(), $variant->getReturnType());
    }

    /**
     * @param list<array{member: string, line: int, type: string}> $hits
     */
    private function record(array &$hits, string $member, int $line, Type $type): void
    {
        if (self::holdsMixedArray($type)) {
            $hits[] = ['member' => $member, 'line' => $line, 'type' => $type->describe(VerbosityLevel::precise())];
        }
    }

    private static function holdsMixedArray(Type $type): bool
    {
        // getArrays() on a union answers only when every member is an array, so `array|null`
        // would slip through without looking at each member.
        if ($type instanceof UnionType) {
            foreach ($type->getTypes() as $member) {
                if (self::holdsMixedArray($member)) {
                    return true;
                }
            }

            return false;
        }

        foreach ($type->getArrays() as $array) {
            $value = $array->getIterableValueType();
            if ($value instanceof MixedType || self::holdsMixedArray($value)) {
                return true;
            }
        }

        return false;
    }

    private function isWatched(string $class): bool
    {
        foreach ($this->namespaces as $namespace) {
            if (str_starts_with($class, $namespace . '\\')) {
                return true;
            }
        }

        return false;
    }
}
