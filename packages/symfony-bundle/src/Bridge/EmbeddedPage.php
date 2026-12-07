<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Bridge;

use Symfony\Component\HttpFoundation\Request;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\Operation\OperationResult;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Module\CartModule;
use Ucp\Sdk\Module\CheckoutModule;

/**
 * One embedded page load, as `EmbeddedController` hands it to an {@see EmbeddedPageRendererInterface}
 * after it has resolved the runtime configuration and checked the transport, the version and the
 * `Origin`.
 *
 * - `$context` is the request as the operations see it: transport `embedded`, the public URI, the
 *   resolved configuration and the protocol pack of the route's version. Pass it to a provider or
 *   encode with `$context->requirePack()`.
 * - `$verifiedOrigin` is the allowlisted `Origin` the browser sent, or `null` for a load without
 *   one (a top-level navigation or an iframe whose browser omits it).
 * - {@see read()} runs `get_cart` or `get_checkout` through the operation bus, so the page shows
 *   the resource exactly as the REST binding returns it.
 *
 * - `$authenticated` is `true` once an {@see EmbeddedPageAuthenticatorInterface} accepted the load.
 *
 * A browser sends no agent signature, so `read()` runs the operation without the kernel's pipeline
 * stages (agent profile, signature, identity and capability negotiation). It therefore fails
 * closed: it refuses with `403 access_denied` unless the page is authenticated, and the host
 * decides what authenticates a load (usually its own `ec_auth` token from the page URL).
 */
final class EmbeddedPage
{
    private ?OperationResult $result = null;

    /**
     * @param string                                     $type   `cart`, `checkout` or `payment-action`
     * @param \Closure(OperationCall, RequestContext): OperationResult $execute runs an operation through the bus
     */
    public function __construct(
        public readonly string $type,
        public readonly string $id,
        public readonly Request $request,
        public readonly RequestContext $context,
        public readonly ?string $verifiedOrigin,
        private readonly \Closure $execute,
        public readonly bool $authenticated = false,
    ) {
    }

    /**
     * The operation that reads this page's resource, or `null` for a page that has none
     * (`payment-action`).
     */
    public function operation(): ?string
    {
        return match ($this->type) {
            'cart' => CartModule::GET,
            'checkout' => CheckoutModule::GET,
            default => null,
        };
    }

    /**
     * The resource as the REST binding returns it, `ucp` envelope included, or `null` when the page
     * has no resource. A resource the provider does not find is a business outcome, not an
     * exception: `$status` is `UcpResponseStatus::Error` and `$body['messages']` names `not_found`,
     * and the renderer decides how a page shows it. The first call runs the operation; later calls
     * return the same result.
     *
     * @throws UcpProtocolException `access_denied` when the page has a resource and is not
     *                              authenticated
     * @throws \Throwable           what the operation throws besides a business outcome, for example
     *                              `endpoint_not_found` when the resolved configuration does not
     *                              serve the capability; `EmbeddedController` renders it like any
     *                              other failure
     */
    public function read(): ?OperationResult
    {
        $operation = $this->operation();

        if ($operation === null) {
            return null;
        }

        if (! $this->authenticated) {
            throw new UcpProtocolException(ProtocolErrorCode::AccessDenied, 'The embedded page load is not authenticated.');
        }

        return $this->result ??= ($this->execute)(new OperationCall($operation, resourceId: $this->id), $this->context);
    }
}
