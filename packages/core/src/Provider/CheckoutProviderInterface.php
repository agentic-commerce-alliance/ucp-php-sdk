<?php

declare(strict_types=1);

namespace Ucp\Sdk\Provider;

use Ucp\Sdk\Domain\Checkout\Checkout;
use Ucp\Sdk\Domain\Checkout\CheckoutCompleteCommand;
use Ucp\Sdk\Domain\Checkout\CheckoutCreateCommand;
use Ucp\Sdk\Domain\Checkout\CheckoutUpdateCommand;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * What the host platform implements to serve checkout. Every method returns the session after the
 * operation; the SDK encodes it for the negotiated protocol version.
 *
 * Throw `ResourceNotFoundException` for an unknown id and `BusinessOutcomeException` for a business
 * refusal (`out_of_stock`, ...). Buyer-facing behaviour goes through the platform's public cart and
 * checkout boundaries, never direct persistence.
 */
interface CheckoutProviderInterface
{
    public function create(CheckoutCreateCommand $command, RequestContext $context): Checkout;

    public function get(string $id, RequestContext $context): Checkout;

    public function update(CheckoutUpdateCommand $command, RequestContext $context): Checkout;

    public function complete(CheckoutCompleteCommand $command, RequestContext $context): Checkout;

    public function cancel(string $id, RequestContext $context): Checkout;
}
