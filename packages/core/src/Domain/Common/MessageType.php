<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * The three kinds of message a response can carry in `messages[]`.
 */
enum MessageType: string
{
    case Error = 'error';
    case Warning = 'warning';
    case Info = 'info';
}
