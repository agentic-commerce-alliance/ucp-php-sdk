<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\V20260408;

use Ucp\Sdk\Protocol\Version\Shared\AbstractCommonCodec;

/**
 * Common models on the wire for UCP 2026-04-08.
 */
final class CommonCodec extends AbstractCommonCodec
{
    public function carriesStructuredUnits(): bool
    {
        return false;
    }

    public function carriesActionsAndPolicies(): bool
    {
        return false;
    }

    public function carriesContextLocation(): bool
    {
        return false;
    }

    protected function carriesLinkId(): bool
    {
        return false;
    }
}
