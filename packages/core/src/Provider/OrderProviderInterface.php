<?php

declare(strict_types=1);

namespace Ucp\Sdk\Provider;

use Ucp\Sdk\Domain\Order\Order;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * Where the SDK reads orders from: the host platform's customer-facing order boundary.
 */
interface OrderProviderInterface
{
    /**
     * @return Order|null null when the order does not exist, or the requesting platform did not
     *                    create the checkout that produced it (the spec asks for that ownership
     *                    check, and a foreign order must look the same as a missing one)
     */
    public function find(string $id, RequestContext $context): ?Order;
}
