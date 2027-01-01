<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\V20260825;

use Ucp\Sdk\Protocol\Version\Shared\AbstractCommonCodec;

/**
 * Common models on the wire for UCP 2026-08-25.
 */
final class CommonCodec extends AbstractCommonCodec
{
    public function carriesStructuredUnits(): bool
    {
        return true;
    }

    public function carriesActionsAndPolicies(): bool
    {
        return true;
    }

    public function carriesContextLocation(): bool
    {
        return true;
    }

    protected function carriesLinkId(): bool
    {
        return true;
    }
}
