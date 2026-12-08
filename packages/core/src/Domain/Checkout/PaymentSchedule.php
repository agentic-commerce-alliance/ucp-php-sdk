<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Checkout;

use Ucp\Sdk\Domain\Common\Description;

/**
 * One instalment of a payment term (`common/types/payment_schedule.json`).
 */
final class PaymentSchedule
{
    /**
     * @param string $type   open vocabulary, e.g. `due_on_receipt`, `instalment`
     * @param int    $amount minor units
     * @param string|null $dueAt RFC 3339 timestamp
     */
    public function __construct(
        public readonly string $id,
        public readonly string $type,
        public readonly Description $description,
        public readonly int $amount,
        public readonly ?string $dueAt = null,
    ) {
    }
}
