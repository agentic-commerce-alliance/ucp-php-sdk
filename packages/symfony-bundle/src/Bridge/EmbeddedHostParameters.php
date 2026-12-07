<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Bridge;

/**
 * The query parameters a host puts on an embedded page URL, read by binding so a renderer and an
 * {@see EmbeddedPageAuthenticatorInterface} do not each re-implement the parameter names.
 * {@see EmbeddedPage::hostParameters()} builds it.
 *
 * | Page | version | auth | delegate | colour scheme |
 * | --- | --- | --- | --- | --- |
 * | `checkout` | `ec_version` | `ec_auth` | `ec_delegate` | `ec_color_scheme` |
 * | `cart` | `ep_version` | `ep_auth` | `ep_cart_delegate` | `ep_color_scheme` |
 *
 * (`shopping/checkout/embedded.md`, "Query Parameters"; `shopping/cart/embedded.md`.) The
 * `payment-action` page has no parameters in the specification, so every field is empty.
 *
 * Nothing here is validated against the resource: `$version` is the string the host sent, not a
 * negotiated version, and `$auth` is the business-defined token, still unchecked.
 */
final class EmbeddedHostParameters
{
    public const COLOR_SCHEME_LIGHT = 'light';
    public const COLOR_SCHEME_DARK = 'dark';

    /**
     * @param string|null  $version     the host's `ec_version` or `ep_version`, `null` when absent or empty
     * @param string|null  $auth        the `ec_auth` or `ep_auth` token, `null` when absent or empty
     * @param list<string> $delegate    the comma-delimited `ec_delegate` or `ep_cart_delegate` values, trimmed,
     *                                  without empty entries or duplicates, in the order sent; not checked
     *                                  against `config.delegate`
     * @param 'light'|'dark'|null $colorScheme `light` or `dark`; `null` when absent or any other value, which the
     *                                  specification allows a business to ignore
     */
    public function __construct(
        public readonly ?string $version = null,
        public readonly ?string $auth = null,
        public readonly array $delegate = [],
        public readonly ?string $colorScheme = null,
    ) {
    }
}
