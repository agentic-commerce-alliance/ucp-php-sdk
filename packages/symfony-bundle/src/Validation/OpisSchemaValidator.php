<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Validation;

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Uri;
use Opis\JsonSchema\Validator;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Protocol\SchemaDirection;
use Ucp\Sdk\Protocol\SchemaReference;
use Ucp\Sdk\Service\SchemaValidatorInterface;
use Ucp\Sdk\Service\SchemaViolation;

/**
 * Draft 2020-12 JSON Schema validator backed by `opis/json-schema`.
 *
 * Loads the pinned upstream UCP schema tree shipped with `ucp-php-sdk/core` once per protocol
 * version and caches the compiled Opis validator in memory for the worker's lifetime.
 *
 * For UCP request schemas annotated with `ucp_request` (`shopping/cart.json`,
 * `shopping/checkout.json`), projects `required`/`properties` on demand for the operation's
 * lifecycle action (`create`, `update`, `complete`) so every nested `$ref` is projected cleanly.
 */
final class OpisSchemaValidator implements SchemaValidatorInterface
{
    private const MAX_ERRORS = 20;

    private readonly string $schemaRoot;

    /** @var array<string, Validator> */
    private array $validators = [];

    public function __construct(?string $schemaRoot = null)
    {
        $this->schemaRoot = rtrim($schemaRoot ?? self::defaultSchemaRoot(), '/');
    }

    public function validate(UcpProtocolVersion $version, SchemaReference $schema, mixed $payload): array
    {
        $data = $this->normalizePayload($payload);
        $result = $this->validatorFor($version)->validate($data, $this->schemaUri($schema));
        $error = $result->error();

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

    private function validatorFor(UcpProtocolVersion $version): Validator
    {
        $key = $version->value;

        if (! isset($this->validators[$key])) {
            $versionDir = $this->schemaRoot . '/' . $key;
            $schemasDir = $versionDir . '/schemas/';

            if (! is_dir($schemasDir)) {
                throw new \InvalidArgumentException(sprintf('No pinned UCP schemas exist for version "%s" under "%s".', $key, $this->schemaRoot));
            }

            $validator = new Validator();
            $validator->setMaxErrors(self::MAX_ERRORS);
            $validator->parser()->setDefaultDraftVersion('2020-12');
            $validator->resolver()?->registerPrefix('https://ucp.dev/schemas/', $schemasDir);
            $this->registerRequestProjection($validator, $schemasDir);
            $this->registerLegacyDiscoveryProfile($validator, $versionDir);

            $this->validators[$key] = $validator;
        }

        return $this->validators[$key];
    }

    private function registerRequestProjection(Validator $validator, string $schemasDir): void
    {
        $validator->resolver()?->registerProtocol('ucp-request', static function (Uri $uri) use ($schemasDir): ?object {
            $action = (string) $uri->host();
            $relative = ltrim((string) $uri->path(), '/');
            $file = $schemasDir . $relative;

            if ($relative === '' || str_contains($relative, '..') || ! is_file($file)) {
                return null;
            }

            $decoded = json_decode((string) file_get_contents($file), true, 512, \JSON_THROW_ON_ERROR);

            if (! is_array($decoded)) {
                return null;
            }

            $projected = UcpRequestSchemaProjector::project($decoded, $action);
            $projected['$id'] = sprintf('ucp-request://%s/%s', $action, $relative);

            $object = json_decode(json_encode($projected, \JSON_THROW_ON_ERROR), false, 512, \JSON_THROW_ON_ERROR);

            return is_object($object) ? $object : null;
        });
    }

    private function registerLegacyDiscoveryProfile(Validator $validator, string $versionDir): void
    {
        $discovery = $versionDir . '/discovery/profile_schema.json';

        if (! is_file($discovery)) {
            return;
        }

        $decoded = json_decode((string) file_get_contents($discovery), true, 512, \JSON_THROW_ON_ERROR);

        if (! is_array($decoded)) {
            return;
        }

        $decoded['$id'] = 'https://ucp.dev/discovery/profile.json';
        $validator->resolver()?->registerRaw(json_encode($decoded, \JSON_THROW_ON_ERROR), 'https://ucp.dev/discovery/profile.json');
    }

    private function schemaUri(SchemaReference $schema): string
    {
        $path = ltrim($schema->path, '/');

        if (str_starts_with($path, 'https://') || str_starts_with($path, 'http://')) {
            return $path;
        }

        if (str_starts_with($path, 'discovery/')) {
            return 'https://ucp.dev/' . $path;
        }

        if ($schema->direction === SchemaDirection::Request && ! str_contains($path, '#')) {
            $action = $this->requestAction($schema->operation);

            if ($action !== null) {
                return sprintf('ucp-request://%s/%s', $action, $path);
            }
        }

        return 'https://ucp.dev/schemas/' . $path;
    }

    private function requestAction(?string $operation): ?string
    {
        if ($operation === null) {
            return null;
        }

        foreach (['create', 'update', 'complete'] as $action) {
            if (str_starts_with($operation, $action . '_')) {
                return $action;
            }
        }

        return null;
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

        return \dirname($file, 3) . '/resources/schema/pinned';
    }
}
