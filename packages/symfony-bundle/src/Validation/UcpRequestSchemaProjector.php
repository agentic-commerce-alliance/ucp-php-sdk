<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Validation;

/**
 * Projects UCP `ucp_request` annotations on a Draft 2020-12 schema for a specific lifecycle action
 * (`create`, `update`, `complete`), adjusting `required` without mutating response semantics.
 *
 * @internal
 */
final class UcpRequestSchemaProjector
{
    /**
     * @param array<array-key, mixed> $node
     *
     * @return array<array-key, mixed>
     */
    public static function project(array $node, string $action): array
    {
        if (isset($node['properties']) && is_array($node['properties'])) {
            $node = self::projectObjectProperties($node, $action);
        }

        foreach ($node as $key => $value) {
            if ($key !== 'properties' && is_array($value)) {
                $node[$key] = self::project($value, $action);
            }
        }

        return $node;
    }

    /**
     * @param array<array-key, mixed> $node
     *
     * @return array<array-key, mixed>
     */
    private static function projectObjectProperties(array $node, string $action): array
    {
        /** @var array<string, mixed> $properties */
        $properties = $node['properties'];
        $required = is_array($node['required'] ?? null) ? array_values(array_filter($node['required'], 'is_string')) : [];
        $requiredMap = array_fill_keys($required, true);

        foreach ($properties as $name => $definition) {
            if (! is_array($definition)) {
                continue;
            }

            $rule = self::resolveRule($definition['ucp_request'] ?? null, $action);
            unset($definition['ucp_request']);
            $properties[$name] = self::project($definition, $action);

            if ($rule === 'omit' || $rule === 'optional') {
                unset($requiredMap[$name]);
            } elseif ($rule === 'required') {
                $requiredMap[$name] = true;
            }
        }

        $node['properties'] = $properties;

        if ($requiredMap === []) {
            unset($node['required']);
        } else {
            $node['required'] = array_keys($requiredMap);
        }

        return $node;
    }

    private static function resolveRule(mixed $annotation, string $action): ?string
    {
        if (is_string($annotation)) {
            return $annotation;
        }

        if (! is_array($annotation) || ! array_key_exists($action, $annotation)) {
            return null;
        }

        $entry = $annotation[$action];

        if (is_string($entry)) {
            return $entry;
        }

        if (is_array($entry) && is_array($entry['transition'] ?? null) && is_string($entry['transition']['from'] ?? null)) {
            return $entry['transition']['from'];
        }

        return null;
    }
}
