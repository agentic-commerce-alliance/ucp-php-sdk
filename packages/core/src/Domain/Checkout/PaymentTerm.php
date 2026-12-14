<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Checkout;

use Ucp\Sdk\Domain\Common\Description;

/**
 * A payment term the business offers (`common/types/payment_term.json`).
 */
final class PaymentTerm
{
    /**
     * @param list<PaymentSchedule> $schedules
     */
    public function __construct(
        public readonly string $id,
        public readonly string $title,
        public readonly array $schedules,
        public readonly ?Description $description = null,
    ) {
    }
}
