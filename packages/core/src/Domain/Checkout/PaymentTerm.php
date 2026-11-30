<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Checkout;

use Ucp\Sdk\Domain\Common\Description;

/**
 * A payment term the business offers (`common/types/payment_term.json`).
 */
final readonly class PaymentTerm
{
    /**
     * @param list<PaymentSchedule> $schedules
     */
    public function __construct(
        public string $id,
        public string $title,
        public array $schedules,
        public ?Description $description = null,
    ) {
    }
}
