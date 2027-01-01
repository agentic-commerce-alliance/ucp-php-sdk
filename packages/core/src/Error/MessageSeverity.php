<?php

declare(strict_types=1);

namespace Ucp\Sdk\Error;

/**
 * `severity` of a UCP error message, as `common/types/message_error.json` enumerates it.
 */
enum MessageSeverity: string
{
    case Recoverable = 'recoverable';
    case RequiresBuyerInput = 'requires_buyer_input';
    case RequiresBuyerReview = 'requires_buyer_review';
    case Unrecoverable = 'unrecoverable';
}
