<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol;

enum SchemaDirection: string
{
    case Request = 'request';
    case Response = 'response';
}
