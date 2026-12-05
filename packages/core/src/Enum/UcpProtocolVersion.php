<?php

declare(strict_types=1);

namespace Ucp\Sdk\Enum;

/**
 * A UCP protocol version this SDK can name.
 *
 * Both cases are servable side by side: the primary version answers at the well-known profile
 * URI, the other one at its own versioned profile URI. Which of them a deployment actually
 * serves is a configuration decision (`ProtocolConfig::$enabledVersions`), not a property of
 * this enum.
 */
enum UcpProtocolVersion: string
{
    case V20260408 = '2026-04-08';

    case V20260825 = '2026-08-25';

    /**
     * The newest version this release implements, and the default primary version.
     */
    public static function current(): self
    {
        return self::V20260825;
    }

    /**
     * Every version this release can serve, newest first.
     *
     * @return list<self>
     */
    public static function servableVersions(): array
    {
        return [self::V20260825, self::V20260408];
    }

    /**
     * Every version string this release can name, in declaration order.
     *
     * @return list<string>
     */
    public static function knownVersions(): array
    {
        return array_map(static fn (self $case): string => $case->value, self::cases());
    }
}
