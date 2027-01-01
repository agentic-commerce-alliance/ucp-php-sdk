<?php

declare(strict_types=1);

namespace Ucp\Sdk\Service;

use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Protocol\SchemaReference;

/**
 * Validates a JSON payload against one of a version's pinned schemas.
 *
 * Core ships no implementation, because a JSON Schema validator is a third-party package and core
 * has no runtime dependencies. The Symfony bundle provides one.
 */
interface SchemaValidatorInterface
{
    /**
     * @return list<SchemaViolation> empty when the payload is valid
     */
    public function validate(UcpProtocolVersion $version, SchemaReference $schema, mixed $payload): array;
}
