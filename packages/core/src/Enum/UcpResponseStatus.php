<?php

declare(strict_types=1);

namespace Ucp\Sdk\Enum;

/**
 * The application-level `ucp.status` of a response, as `ucp.json` defines it: `success` or `error`.
 */
enum UcpResponseStatus: string
{
    case Success = 'success';
    case Error = 'error';
}
