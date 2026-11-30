<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\V20260825;

use Ucp\Sdk\Domain\Capability\AbstractPermalinkCodec;
use Ucp\Sdk\Enum\UcpProtocolVersion;

final class PermalinkCodec extends AbstractPermalinkCodec
{
    public function version(): UcpProtocolVersion
    {
        return UcpProtocolVersion::V20260825;
    }
}
