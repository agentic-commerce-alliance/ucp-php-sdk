<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Validation;

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Protocol\SchemaReference;
use Ucp\Sdk\Service\SchemaValidatorInterface;
use Ucp\Sdk\Service\SchemaViolation;

/**
 * Draft 2020-12 JSON Schema validator backed by `opis/json-schema`.
 *
 * Validates against the schemas `ucp-php-sdk/core` ships under `resources/schema/compiled`, which
 * upstream's `ucp-schema generate-types` produced from the pinned tree
 * (`scripts/compile-ucp-schemas.sh`). Each compiled document holds one type per direction and
 * operation with the `ucp_request` annotations already applied and every `$ref` local, so this
 * class applies no protocol rules of its own: it only looks the type up in the version's
 * `index.json`.
 *
 * The index is keyed by "<direction> <op> <path>[#<def>]", where `<def>` is the `#/$defs/<def>`
 * fragment and `<op>` is the upstream operation for the SDK operation name: `create`, `update`,
 * `complete`, the container shapes `search`, `lookup` and `get_product`, and `read` for
 * everything else (reads, cancels and profiles).
 */
final class OpisSchemaValidator implements SchemaValidatorInterface
{
    private const MAX_ERRORS = 20;

    private const UPSTREAM_PREFIX = 'https://ucp.dev/schemas/';

    private const COMPILED_BASE_URI = 'https://compiled.ucp-php-sdk.invalid/';

    private const NAMED_OPERATIONS = ['create', 'update', 'complete', 'search', 'lookup', 'get_product'];

    private readonly string $schemaRoot;

    private readonly Validator $validator;

    /** @var array<string, array<string, array{file: string, type: string}>> */
    private array $indexes = [];

    public function __construct(?string $schemaRoot = null)
    {
        $this->schemaRoot = rtrim($schemaRoot ?? self::defaultSchemaRoot(), '/');
        $this->validator = new Validator();
        $this->validator->setMaxErrors(self::MAX_ERRORS);
        $this->validator->parser()->setDefaultDraftVersion('2020-12');
    }

    public function validate(UcpProtocolVersion $version, SchemaReference $schema, mixed $payload): array
    {
        $error = $this->validator->uriValidation($this->normalizePayload($payload), $this->compiledUri($version, $schema));

        if ($error === null) {
            return [];
        }

        $violations = [];

        foreach ((new ErrorFormatter())->format($error, true) as $pointer => $messages) {
            $path = $this->formatPath((string) $pointer);

            foreach ((array) $messages as $message) {
                $violations[] = new SchemaViolation($path, is_string($message) ? $message : (string) json_encode($message));
            }
        }

        return $violations;
    }

    private function compiledUri(UcpProtocolVersion $version, SchemaReference $schema): string
    {
        $reference = ltrim(str_starts_with($schema->path, self::UPSTREAM_PREFIX) ? substr($schema->path, \strlen(self::UPSTREAM_PREFIX)) : $schema->path, '/');
        [$path, $fragment] = array_pad(explode('#', $reference, 2), 2, '');
        $def = str_starts_with($fragment, '/$defs/') ? substr($fragment, \strlen('/$defs/')) : $fragment;
        $key = sprintf('%s %s %s%s', $schema->direction->value, $this->upstreamOperation($schema->operation), $path, $def === '' ? '' : '#' . $def);
        $entry = $this->index($version)[$key] ?? throw new \InvalidArgumentException(sprintf(
            'No compiled UCP %s schema for "%s" (operation "%s") exists for version "%s"; add it to scripts/compile-ucp-schemas.sh.',
            $schema->direction->value,
            $schema->path,
            $schema->operation ?? 'none',
            $version->value,
        ));

        return sprintf('%s%s/%s#/$defs/%s', self::COMPILED_BASE_URI, $version->value, $entry['file'], $entry['type']);
    }

    /**
     * @return array<string, array{file: string, type: string}>
     */
    private function index(UcpProtocolVersion $version): array
    {
        if (isset($this->indexes[$version->value])) {
            return $this->indexes[$version->value];
        }

        $versionDir = $this->schemaRoot . '/' . $version->value;
        $indexFile = $versionDir . '/index.json';

        if (! is_file($indexFile)) {
            throw new \InvalidArgumentException(sprintf('No compiled UCP schemas exist for version "%s" under "%s".', $version->value, $this->schemaRoot));
        }

        /** @var array<string, array{file: string, type: string}> $index */
        $index = json_decode((string) file_get_contents($indexFile), true, 512, \JSON_THROW_ON_ERROR);

        foreach (array_unique(array_column($index, 'file')) as $file) {
            $this->validator->resolver()?->registerFile(self::COMPILED_BASE_URI . $version->value . '/' . $file, $versionDir . '/' . $file);
        }

        return $this->indexes[$version->value] = $index;
    }

    private function upstreamOperation(?string $operation): string
    {
        foreach (self::NAMED_OPERATIONS as $named) {
            if ($operation === $named || str_starts_with((string) $operation, $named . '_')) {
                return $named;
            }
        }

        return 'read';
    }

    private function normalizePayload(mixed $payload): mixed
    {
        if (is_array($payload) || $payload instanceof \JsonSerializable) {
            return json_decode(json_encode($payload, \JSON_THROW_ON_ERROR), false, 512, \JSON_THROW_ON_ERROR);
        }

        return $payload;
    }

    private function formatPath(string $pointer): string
    {
        if ($pointer === '' || $pointer === '/') {
            return '$';
        }

        return str_starts_with($pointer, '/') ? '$' . str_replace('/', '.', $pointer) : $pointer;
    }

    private static function defaultSchemaRoot(): string
    {
        $reflection = new \ReflectionClass(UcpProtocolVersion::class);
        $file = $reflection->getFileName();

        if ($file === false) {
            throw new \RuntimeException('Could not locate the ucp-php-sdk/core schema directory.');
        }

        return \dirname($file, 3) . '/resources/schema/compiled';
    }
}
