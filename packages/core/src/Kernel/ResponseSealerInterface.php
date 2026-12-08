<?php

declare(strict_types=1);

namespace Ucp\Sdk\Kernel;

use Ucp\Sdk\Kernel\Operation\OperationDefinition;

/**
 * Runs on the assembled success envelope, after `ucp` was added, and may add members to it. A
 * signature over the response (AP2's `ap2.merchant_authorization`) has to cover the final bytes the
 * platform receives, `ucp` block included, so it cannot be computed any earlier.
 */
interface ResponseSealerInterface
{
    /**
     * @param array<array-key, mixed> $envelope the complete response body
     *
     * @return array<array-key, mixed>
     */
    public function seal(OperationDefinition $operation, array $envelope, RequestContext $context): array;
}
