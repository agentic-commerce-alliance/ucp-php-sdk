<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\V20260408;

use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Protocol\Version\Shared\AbstractLoyaltyCodec;

final class LoyaltyCodec extends AbstractLoyaltyCodec
{
    public function version(): UcpProtocolVersion
    {
        return UcpProtocolVersion::V20260408;
    }
}
