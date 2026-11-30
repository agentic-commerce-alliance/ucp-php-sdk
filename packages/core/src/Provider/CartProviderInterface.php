<?php

declare(strict_types=1);

namespace Ucp\Sdk\Provider;

use Ucp\Sdk\Domain\Cart\Cart;
use Ucp\Sdk\Domain\Cart\CartCreateCommand;
use Ucp\Sdk\Domain\Cart\CartReference;
use Ucp\Sdk\Domain\Cart\CartUpdateCommand;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * What a platform integration implements to serve the cart capability. Unknown or expired carts
 * are reported with `ResourceNotFoundException`, which the kernel renders as the spec's
 * `not_found` envelope.
 */
interface CartProviderInterface
{
    public function create(CartCreateCommand $command, RequestContext $context): Cart;

    /**
     * @throws \Ucp\Sdk\Error\ResourceNotFoundException
     */
    public function get(CartReference $reference, RequestContext $context): Cart;

    /**
     * @throws \Ucp\Sdk\Error\ResourceNotFoundException
     */
    public function update(string $id, CartUpdateCommand $command, RequestContext $context): Cart;

    /**
     * @throws \Ucp\Sdk\Error\ResourceNotFoundException
     */
    public function cancel(CartReference $reference, RequestContext $context): Cart;
}
