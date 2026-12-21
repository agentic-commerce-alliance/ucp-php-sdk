<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Checkout;

/**
 * `status` of a checkout, as `shopping/checkout.json` enumerates it (identical in both pinned versions).
 */
enum CheckoutStatus: string
{
    case Incomplete = 'incomplete';
    case RequiresEscalation = 'requires_escalation';
    case ReadyForComplete = 'ready_for_complete';
    case CompleteInProgress = 'complete_in_progress';
    case Completed = 'completed';
    case Canceled = 'canceled';
}
