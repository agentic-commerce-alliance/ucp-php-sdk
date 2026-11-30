<?php

declare(strict_types=1);

namespace Ucp\Sdk\Provider\Extension;

use Ucp\Sdk\Kernel\RequestContext;

/**
 * A checkout extension (AP2, split payments, ...) that vets a request before the host's provider
 * sees it. Throw `BusinessOutcomeException` or `UcpProtocolException` to refuse.
 */
interface CheckoutExtensionInterface
{
    /**
     * @param object                    $command the decoded `Checkout*Command`
     * @param array<array-key, mixed>|null $current wire form of the stored session, given on `complete_checkout` only
     */
    public function guard(object $command, ?array $current, RequestContext $context): void;
}
