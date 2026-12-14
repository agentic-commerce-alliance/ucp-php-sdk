<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\V20260408;

use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Protocol\Version\Shared\AbstractPermalinkCodec;

final class PermalinkCodec extends AbstractPermalinkCodec
{
    public function version(): UcpProtocolVersion
    {
        return UcpProtocolVersion::V20260408;
    }
}
