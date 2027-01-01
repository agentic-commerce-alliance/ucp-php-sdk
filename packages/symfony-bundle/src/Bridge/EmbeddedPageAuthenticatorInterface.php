<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Bridge;

/**
 * Host-application check that a browser may see the resource of an embedded page load, for
 * example by validating the `ec_auth` token the host put into the page URL. The token format is
 * the business's to define (`checkout/embedded.md`, "Authentication"), so the SDK ships no check.
 *
 * `EmbeddedController` asks the authenticators in turn before it renders the page; the first that
 * returns `true` authenticates it. Until one does, {@see EmbeddedPage::read()} refuses with `403
 * access_denied`, so a host without an authenticator cannot leak a cart or checkout by id. A
 * renderer can still render a page without its resource, for instance one that asks the embedding
 * host for authorization through `ec.ready`.
 *
 * The page passed in is not authenticated yet, so its `read()` refuses here too. An exception an
 * authenticator throws is rendered like a renderer's, with the embedded headers.
 */
interface EmbeddedPageAuthenticatorInterface
{
    public function authenticate(EmbeddedPage $page): bool;
}
