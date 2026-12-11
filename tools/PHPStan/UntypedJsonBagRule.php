<?php

declare(strict_types=1);

namespace Ucp\Tools\PHPStan;

use PhpParser\Node;
use PHPStan\Analyser\Scope;
use PHPStan\Node\CollectedDataNode;
use PHPStan\Reflection\ReflectionProvider;
use PHPStan\Rules\IdentifierRuleError;
use PHPStan\Rules\Rule;
use PHPStan\Rules\RuleErrorBuilder;

/**
 * Fails on an untyped JSON bag in the stable surface unless the allowlist records it, and on an
 * allowlist entry that no longer matches a member, so the list can only shrink.
 *
 * Every entry needs a reason that starts with one of the markers the allowlist file explains.
 * `spec-open:` must name a schema file that exists under some pinned version, and
 * `external-open:` must name an RFC or a PSR.
 *
 * @implements Rule<CollectedDataNode>
 */
final class UntypedJsonBagRule implements Rule
{
    private const SPEC_OPEN = 'spec-open:';
    private const EXTERNAL_OPEN = 'external-open:';
    private const WIRE = 'wire:';
    private const TODO = 'TODO: type before 1.0';

    /** @var array<string, string>|null */
    private ?array $allowlist = null;

    public function __construct(
        private readonly string $allowlistFile,
        private readonly string $pinnedSchemaDirectory,
        private readonly ReflectionProvider $reflectionProvider,
    ) {
    }

    public function getNodeType(): string
    {
        return CollectedDataNode::class;
    }

    /**
     * @return list<IdentifierRuleError>
     */
    public function processNode(Node $node, Scope $scope): array
    {
        $allowlist = $this->allowlist();
        $errors = [];
        $analysed = [];
        $found = [];

        foreach ($node->get(UntypedJsonBagCollector::class) as $file => $classes) {
            foreach ($classes as $collected) {
                $analysed[$collected['class']] = true;
                foreach ($collected['hits'] as $hit) {
                    $key = $collected['class'] . '::' . $hit['member'];
                    $found[$key] = true;
                    if (isset($allowlist[$key])) {
                        continue;
                    }
                    $errors[] = RuleErrorBuilder::message(sprintf(
                        '%s is an untyped JSON bag (%s). Give it a domain type, or allowlist it in %s with the pinned schema that leaves it open.',
                        $key,
                        $hit['type'],
                        basename($this->allowlistFile),
                    ))
                        ->identifier('ucp.untypedJsonBag')
                        ->file($file)
                        ->line($hit['line'])
                        ->build();
                }
            }
        }

        foreach ($allowlist as $key => $reason) {
            $class = explode('::', $key, 2)[0];
            $error = $this->allowlistEntryError($key, $reason);
            if ($error === null && !isset($found[$key])) {
                $classGone = !$this->reflectionProvider->hasClass($class);
                if ($classGone || isset($analysed[$class])) {
                    $error = sprintf('Allowlist entry %s matches no untyped JSON bag any more. Remove it.', $key);
                }
            }
            if ($error !== null) {
                $errors[] = RuleErrorBuilder::message($error)
                    ->identifier('ucp.untypedJsonBagAllowlist')
                    ->file($this->allowlistFile)
                    ->line($this->lineOf($key))
                    ->build();
            }
        }

        return $errors;
    }

    private function allowlistEntryError(string $key, string $reason): ?string
    {
        if (str_starts_with($reason, self::TODO) || str_starts_with($reason, self::WIRE)) {
            return null;
        }
        if (str_starts_with($reason, self::EXTERNAL_OPEN)) {
            return preg_match('~\b(RFC \d+|PSR-\d+)\b~', $reason) === 1
                ? null
                : sprintf('Allowlist entry %s is external-open but names no RFC or PSR.', $key);
        }
        if (!str_starts_with($reason, self::SPEC_OPEN)) {
            return sprintf(
                'Allowlist entry %s needs a reason starting with "%s", "%s", "%s" or "%s".',
                $key,
                self::SPEC_OPEN,
                self::EXTERNAL_OPEN,
                self::WIRE,
                self::TODO,
            );
        }
        if (preg_match('~\bschemas/\S+?\.json\b~', $reason, $match) !== 1) {
            return sprintf('Allowlist entry %s is spec-open but names no schemas/...json file.', $key);
        }
        if (glob($this->pinnedSchemaDirectory . '/*/' . $match[0]) === []) {
            return sprintf('Allowlist entry %s cites %s, which no pinned UCP version contains.', $key, $match[0]);
        }

        return null;
    }

    /**
     * @return array<string, string>
     */
    private function allowlist(): array
    {
        if ($this->allowlist === null) {
            $loaded = require $this->allowlistFile;
            if (!is_array($loaded)) {
                throw new \UnexpectedValueException($this->allowlistFile . ' must return an array.');
            }
            $this->allowlist = [];
            foreach ($loaded as $key => $reason) {
                if (!is_string($key) || !is_string($reason)) {
                    throw new \UnexpectedValueException($this->allowlistFile . ' must map member keys to reasons.');
                }
                $this->allowlist[$key] = $reason;
            }
        }

        return $this->allowlist;
    }

    private function lineOf(string $key): int
    {
        $needle = var_export($key, true);
        foreach (file($this->allowlistFile) ?: [] as $index => $line) {
            if (str_contains($line, $needle)) {
                return $index + 1;
            }
        }

        return 1;
    }
}
