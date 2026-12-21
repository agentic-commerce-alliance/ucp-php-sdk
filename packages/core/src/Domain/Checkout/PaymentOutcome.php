<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Checkout;

use Ucp\Sdk\Domain\Common\Actions;

/**
 * What a payment handler reports for one instrument: settled, declined, or waiting on an action
 * (3DS2 device data collection or challenge) the platform must complete first.
 */
final class PaymentOutcome
{
    public function __construct(
        public readonly PaymentOutcomeStatus $status,
        public readonly Actions $actions = new Actions(),
        public readonly ?string $reference = null,
    ) {
        if ($status === PaymentOutcomeStatus::RequiresAction && $actions->isEmpty()) {
            throw new \InvalidArgumentException('An outcome that requires action needs at least one action.');
        }
    }
}
