<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Checkout;

enum PaymentOutcomeStatus: string
{
    case Captured = 'captured';
    case RequiresAction = 'requires_action';
    case Declined = 'declined';
}
