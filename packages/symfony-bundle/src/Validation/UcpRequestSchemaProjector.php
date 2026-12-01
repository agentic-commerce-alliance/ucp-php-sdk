<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Validation;

/**
 * Projects UCP `ucp_request` annotations on a Draft 2020-12 schema for a specific lifecycle action
 * (`create`, `read`, `update`, `complete`), following ucp-schema: `omit` removes the property from
 * `properties` and `required`, `optional` removes it from `required`, `required` adds it there.
 *
 * Works on the schema as decoded with JSON objects kept as objects, so an empty `{}` in the
 * schema (such as `"const": {}`) is not turned into a list.
 *
 * @internal
 */
final class UcpRequestSchemaProjector
{
    public static function project(mixed $node, string $action): mixed
    {
        if (is_array($node)) {
            return array_map(static fn (mixed $item): mixed => self::project($item, $action), $node);
        }

        if (! $node instanceof \stdClass) {
            return $node;
        }

        if (($node->properties ?? null) instanceof \stdClass) {
            self::projectObjectProperties($node, $node->properties, $action);
        }

        foreach (get_object_vars($node) as $key => $value) {
            if ($key !== 'properties') {
                $node->{$key} = self::project($value, $action);
            }
        }

        return $node;
    }

    private static function projectObjectProperties(\stdClass $node, \stdClass $properties, string $action): void
    {
        $required = is_array($node->required ?? null) ? array_values(array_filter($node->required, 'is_string')) : [];
        $requiredMap = array_fill_keys($required, true);

        foreach (get_object_vars($properties) as $name => $definition) {
            $name = (string) $name;
            $rule = $definition instanceof \stdClass ? self::resolveRule($definition->ucp_request ?? null, $action) : null;

            if ($definition instanceof \stdClass) {
                unset($definition->ucp_request);
                $properties->{$name} = self::project($definition, $action);
            }

            if ($rule === 'omit') {
                unset($properties->{$name});
            }

            if ($rule === 'omit' || $rule === 'optional') {
                unset($requiredMap[$name]);
            } elseif ($rule === 'required') {
                $requiredMap[$name] = true;
            }
        }

        if ($requiredMap === []) {
            unset($node->required);
        } else {
            $node->required = array_map('strval', array_keys($requiredMap));
        }
    }

    private static function resolveRule(mixed $annotation, string $action): ?string
    {
        if (is_string($annotation)) {
            return $annotation;
        }

        $entry = $annotation instanceof \stdClass ? $annotation->{$action} ?? null : null;

        if (is_string($entry)) {
            return $entry;
        }

        $transition = $entry instanceof \stdClass ? $entry->transition ?? null : null;
        $from = $transition instanceof \stdClass ? $transition->from ?? null : null;

        return is_string($from) ? $from : null;
    }
}
