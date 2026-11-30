<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel\Operation;

use Ucp\Sdk\Kernel\RequestContext;

/**
 * One capability's behaviour, registered by tagging the service. The kernel needs no change to
 * serve a new module: its operations appear on every enabled transport.
 */
interface CapabilityModuleInterface
{
    /**
     * Capability ids this module implements.
     *
     * @return list<string>
     */
    public function capabilities(): array;

    /**
     * @return list<OperationDefinition>
     */
    public function operations(): array;

    /**
     * Runs one operation. Throw `ResourceNotFoundException` or `BusinessOutcomeException` for
     * business outcomes; return an object (encoded by the pack's wire encoder) or a ready array.
     *
     * @param object|array<array-key, mixed> $command the decoded request, or the raw payload when the pack has no decoder for it
     *
     * @return object|array<array-key, mixed>
     */
    public function execute(OperationCall $call, object|array $command, RequestContext $context): object|array;
}
