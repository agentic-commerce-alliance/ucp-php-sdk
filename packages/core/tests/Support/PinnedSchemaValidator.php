<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Support;

use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Protocol\SchemaReference;
use Ucp\Sdk\Service\SchemaValidatorInterface;
use Ucp\Sdk\Service\SchemaViolation;

/**
 * A real `SchemaValidatorInterface` for tests: the pinned upstream schemas, through Opis.
 */
final class PinnedSchemaValidator implements SchemaValidatorInterface
{
    public function validate(UcpProtocolVersion $version, SchemaReference $schema, mixed $payload): array
    {
        $violations = [];

        foreach (PinnedSchema::violations($version->value, $schema->path, json_encode($payload, \JSON_THROW_ON_ERROR)) as $line) {
            $violations[] = new SchemaViolation('', $line);
        }

        return $violations;
    }
}
