<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * The embedded binding the business offers for one cart or checkout session
 * (`transports/embedded_config.json`). It becomes the response's
 * `ucp.services["dev.ucp.shopping"]` entry with `transport: "embedded"`, which tells the host that it
 * may load `continue_url` in an embedded context. A session without one is redirect-only.
 *
 * `$delegate` lists the delegations the business accepts for this session, for example
 * `payment.credential`, `fulfillment.address_change` or `window.open`; an empty list still offers
 * the embedded binding, with no delegations. `$colorScheme` lists the schemes the page supports.
 */
final class EmbeddedSession
{
    private const COLOR_SCHEMES = ['light', 'dark'];

    /**
     * @param list<string> $delegate    accepted delegations
     * @param list<string> $colorScheme `light`, `dark`, or both
     */
    public function __construct(
        public readonly array $delegate = [],
        public readonly array $colorScheme = [],
    ) {
        foreach ($delegate as $delegation) {
            if (trim($delegation) === '') {
                throw new \InvalidArgumentException('An embedded delegation must not be empty.');
            }
        }

        foreach ($colorScheme as $scheme) {
            if (! in_array($scheme, self::COLOR_SCHEMES, true)) {
                throw new \InvalidArgumentException(sprintf('Unknown embedded color scheme "%s"; use "light" or "dark".', $scheme));
            }
        }
    }
}
