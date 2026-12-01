<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\Shared;

use Ucp\Sdk\Domain\Capability\PermalinkIntent;
use Ucp\Sdk\Enum\UcpProtocolVersion;

/**
 * Wire shape of `dev.ucp.shopping.permalink`. The schema and the browser binding are
 * byte-identical in 2026-04-08 and 2026-08-25, so the behaviour lives here and each version's
 * codec only names itself; a release that changes the shape overrides the method that differs.
 */
abstract class AbstractPermalinkCodec
{
    private const ENDPOINT_PATTERN = '#^https://[^/?\\#\s\\\\@]+(?:/[^?\\#\s\\\\]*[^/?\\#\s\\\\])?$#';

    abstract public function version(): UcpProtocolVersion;

    /**
     * @throws PermalinkMalformedException
     */
    public function decodeRequest(string $itemsPath, string $rawQuery): PermalinkIntent
    {
        return (new PermalinkParser())->parse($itemsPath, $rawQuery);
    }

    /**
     * The `config` object of the Business capability declaration (`permalink.json#/$defs/config`).
     *
     * @return array{endpoint: string}
     */
    public function encodeConfig(string $endpoint): array
    {
        if (preg_match(self::ENDPOINT_PATTERN, $endpoint) !== 1) {
            throw new \InvalidArgumentException('The permalink endpoint must be an absolute https URL without userinfo, query, fragment or trailing slash.');
        }

        return ['endpoint' => $endpoint];
    }
}
