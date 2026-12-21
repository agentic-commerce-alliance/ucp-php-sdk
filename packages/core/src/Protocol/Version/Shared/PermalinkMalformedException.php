<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\Shared;

/**
 * A permalink request that cannot be safely interpreted: bad compact items, a repeated query
 * field, or an unsafe `continue_to`. The module answers it with the Business's safe fallback
 * redirect rather than an error page.
 */
final class PermalinkMalformedException extends \InvalidArgumentException
{
}
