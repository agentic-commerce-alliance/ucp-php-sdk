<?php

declare(strict_types=1);

/*
 * Fails when composing a capability with its extensions tightens a rule of the base capability.
 *
 * Usage: php tools/check-composed-schemas.php <base.json> <composed.json> <type>...
 *
 * Both files are `ucp-schema generate-types` output for one capability: <base.json> without
 * `--extension`, <composed.json> with the extensions scripts/compile-ucp-schemas.sh composes. For
 * every <type>, each field the base type defines is compared with the same field in the composed
 * type, following `$ref` and merging `allOf`. A field the base already has must not become
 * required, and must not gain or change `type`, `enum`, `const`, `pattern`, `format`, a bound, or
 * `propertyNames`. Fields an extension adds are not compared: they are what composition is for.
 *
 * The compiled set is validated statically, as if every composed extension were negotiated. An
 * extension that only adds fields cannot reject a request the base capability accepts; one that
 * tightens a base field can, for a platform that never negotiated it. Such an extension belongs in
 * the exclusion list of scripts/compile-ucp-schemas.sh, with the deviation documented (CS2a).
 */

const CONSTRAINTS = ['type', 'enum', 'const', 'pattern', 'format', 'minimum', 'maximum', 'exclusiveMinimum', 'exclusiveMaximum', 'minLength', 'maxLength', 'minItems', 'maxItems', 'minProperties', 'maxProperties', 'propertyNames'];
const ANNOTATIONS = ['description', 'title', 'examples'];

/**
 * @param array<string, mixed> $document
 *
 * @return array<string, mixed>
 */
function effective(array $document, mixed $schema, array $seen = []): array
{
    if (! is_array($schema)) {
        return [];
    }

    if (isset($schema['$ref']) && is_string($schema['$ref'])) {
        $name = substr($schema['$ref'], strlen('#/$defs/'));
        if (isset($seen[$name])) {
            return ['$recursive' => $name];
        }
        $rest = $schema;
        unset($rest['$ref']);

        return merge(effective($document, $document['$defs'][$name] ?? [], $seen + [$name => true]), effective($document, $rest, $seen));
    }

    if (isset($schema['allOf']) && is_array($schema['allOf'])) {
        $rest = $schema;
        unset($rest['allOf']);
        $merged = [];
        foreach ($schema['allOf'] as $part) {
            $merged = merge($merged, effective($document, $part, $seen));
        }

        return merge($merged, effective($document, $rest, $seen));
    }

    return array_diff_key($schema, array_flip(ANNOTATIONS));
}

/**
 * @param array<string, mixed> $a
 * @param array<string, mixed> $b
 *
 * @return array<string, mixed>
 */
function merge(array $a, array $b): array
{
    foreach ($b as $key => $value) {
        if ($key === 'required' && is_array($value)) {
            $a['required'] = array_values(array_unique([...($a['required'] ?? []), ...$value]));
        } elseif (is_array($value) && isset($a[$key]) && is_array($a[$key]) && ! array_is_list($value)) {
            $a[$key] = merge($a[$key], $value);
        } else {
            $a[$key] = $value;
        }
    }

    return $a;
}

/**
 * @param array<string, mixed> $baseDocument
 * @param array<string, mixed> $composedDocument
 * @param list<string>         $findings
 * @param array<string, true>  $seen
 */
function compare(array $baseDocument, mixed $base, array $composedDocument, mixed $composed, string $path, array &$findings, array &$seen): void
{
    // Schemas recurse only through `$ref`, so a pair of referenced types is compared once.
    if (is_array($base) && is_array($composed) && isset($base['$ref'], $composed['$ref'])) {
        $key = $base['$ref'] . "\0" . $composed['$ref'];
        if (isset($seen[$key])) {
            return;
        }
        $seen[$key] = true;
    }

    $a = effective($baseDocument, $base);
    $b = effective($composedDocument, $composed);

    $gained = array_values(array_diff($b['required'] ?? [], $a['required'] ?? []));
    $gained = array_values(array_filter($gained, static fn (string $field): bool => isset($a['properties'][$field])));
    if ($gained !== []) {
        $findings[] = sprintf('%s: %s became required', $path, implode(', ', $gained));
    }

    foreach (CONSTRAINTS as $keyword) {
        if (array_key_exists($keyword, $b) && (! array_key_exists($keyword, $a) || $a[$keyword] !== $b[$keyword])) {
            $findings[] = sprintf('%s: %s %s -> %s', $path, $keyword, json_encode($a[$keyword] ?? null), json_encode($b[$keyword]));
        }
    }

    if (($a['additionalProperties'] ?? true) !== false && ($b['additionalProperties'] ?? true) === false) {
        $findings[] = sprintf('%s: additionalProperties became false', $path);
    }

    foreach ($a['properties'] ?? [] as $name => $schema) {
        if (isset($b['properties'][$name])) {
            compare($baseDocument, $schema, $composedDocument, $b['properties'][$name], $path . '.' . $name, $findings, $seen);
        }
    }

    foreach (['items', 'additionalProperties'] as $keyword) {
        if (is_array($a[$keyword] ?? null) && is_array($b[$keyword] ?? null)) {
            compare($baseDocument, $a[$keyword], $composedDocument, $b[$keyword], $path . '[' . $keyword . ']', $findings, $seen);
        }
    }

    foreach (['anyOf', 'oneOf'] as $keyword) {
        if (isset($a[$keyword]) && isset($b[$keyword]) && count($a[$keyword]) === count($b[$keyword])) {
            foreach ($a[$keyword] as $index => $schema) {
                compare($baseDocument, $schema, $composedDocument, $b[$keyword][$index], sprintf('%s/%s%d', $path, $keyword, $index), $findings, $seen);
            }
        } elseif (isset($a[$keyword]) !== isset($b[$keyword]) || (isset($a[$keyword]) && count($a[$keyword]) !== count($b[$keyword]))) {
            $findings[] = sprintf('%s: %s changed shape', $path, $keyword);
        }
    }
}

if ($argc < 4) {
    fwrite(STDERR, "Usage: php tools/check-composed-schemas.php <base.json> <composed.json> <type>...\n");
    exit(2);
}

$base = json_decode((string) file_get_contents($argv[1]), true, 512, JSON_THROW_ON_ERROR);
$composed = json_decode((string) file_get_contents($argv[2]), true, 512, JSON_THROW_ON_ERROR);
$findings = [];
$seen = [];

foreach (array_slice($argv, 3) as $type) {
    compare($base, ['$ref' => '#/$defs/' . $type], $composed, ['$ref' => '#/$defs/' . $type], $type, $findings, $seen);
}

foreach (array_unique($findings) as $finding) {
    fwrite(STDERR, $finding . "\n");
}

exit($findings === [] ? 0 : 1);
