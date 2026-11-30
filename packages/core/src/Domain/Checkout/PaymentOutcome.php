<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Checkout;

/**
 * What a payment handler reports for one instrument: settled, declined, or waiting on an action
 * (3DS2 device data collection or challenge) the platform must complete first.
 */
final readonly class PaymentOutcome
{
    public function __construct(
        public PaymentOutcomeStatus $status,
        public Actions $actions = new Actions(),
        public ?string $reference = null,
    ) {
        if ($status === PaymentOutcomeStatus::RequiresAction && $actions->isEmpty()) {
            throw new \InvalidArgumentException('An outcome that requires action needs at least one action.');
        }
    }
}
