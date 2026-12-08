# Transport Model

Which transports the SDK serves, how their endpoints are advertised, and why it ships no MCP
runtime.

## Transports

- `Transport` supports `rest`, `mcp`, `a2a`, and `embedded`.
- `RuntimeConfig::$transport` (`TransportConfig`) carries the enabled transports.
- `TransportConfig::$endpoints` (bundle key `transport.endpoints`) can override default endpoint generation per transport, and `TransportConfig::$versionEndpoints` (`transport.version_endpoints`) per protocol version and transport.
- Default endpoint generation remains generic for SDK-owned runtime transports: `/ucp/v1`, `/ucp/a2a`, and `/ucp/embedded`.
- MCP is metadata-only in the shared SDK and requires an explicit `mcp` transport endpoint supplied by the adopter.
- REST remains the default enabled transport. A2A and embedded routes must return not found unless the transport is explicitly enabled in bundle config.
- Embedded responses must only allow configured agent origins, or the configured embedded origins when a host keeps its embedding hosts apart from its agent domains.
- Every embedded response carries `Content-Security-Policy: frame-ancestors 'self' <origins>`. The origins are `TransportConfig::$embeddedFrameAncestors` (`transport.embedded_frame_ancestors`) when set, else the origins the CORS check allows. Set it when the host that frames the checkout is not a site that reads the pages through CORS; the CORS check never consults it.
- The discovery profile's embedded service carries `config.delegate` with `TransportConfig::$embeddedDelegations` (`transport.embedded_delegations`): the delegations the embedded pages can hand to a host. Empty publishes an empty `config`. Each cart or checkout response confirms the delegations of its own session through the `EmbeddedSession` its provider returns; the spec's chain is business `config.delegate` ⊇ host `ec_delegate` ⊇ `ec.ready` `delegate`.
- Every embedded response, on the primary `/ucp/embedded/...` and the versioned `/ucp/<version>/embedded/...` routes, preflight and refusals included, sends `Cache-Control: no-store, private`, `Referrer-Policy: no-referrer` and `X-Robots-Tag: noindex, nofollow`. The page URL carries the cart or checkout id and the host's `ec_auth` token, and the page shows buyer data; these are the headers the permalink specification requires for the same reason, plus a robots directive.
- An embedded page shows its cart or checkout only after the host authenticated the load: `EmbeddedPage::read()` refuses with `403 access_denied` until an `EmbeddedPageAuthenticatorInterface` service accepts it, usually by validating the host's `ec_auth` token. The token format is the business's (`checkout/embedded.md`, "Authentication"), so the SDK ships no authenticator.
- `EmbeddedPage::hostParameters()` reads the host's query parameters for the page's binding into an `EmbeddedHostParameters` (`version`, `auth`, `delegate`, `colorScheme`): `ec_version`, `ec_auth`, `ec_delegate`, `ec_color_scheme` on a checkout page, `ep_version`, `ep_auth`, `ep_cart_delegate`, `ep_color_scheme` on a cart page (`checkout/embedded.md` "Query Parameters", `cart/embedded.md`). A colour scheme other than `light` or `dark` is `null`; a payment-action page has no parameters. It reports what the host sent and checks nothing against `config.delegate` or the negotiated version.

## MCP Runtime Boundary

The shared SDK publishes MCP profile metadata but does not implement an MCP server.
Adopters provide the runtime, authentication, session lifecycle and streamable-HTTP
transport, and configure its public endpoint through `transport.endpoints.mcp`.

Operations should continue through the shared capability layer so additional
transports reuse payload mapping and validation through `UcpOperationBus`.
`ToolDescriptorGenerator` derives tool metadata from the `OperationRegistry` without adding a
transport; [ReferenceMcpSessionStage](../examples/merchant-symfony-app/src/Mcp/ReferenceMcpSessionStage.php)
serves it as `tools/list`, and [ReferenceMcpController](../examples/merchant-symfony-app/src/Controller/ReferenceMcpController.php)
runs every MCP message through the kernel.
The decision is recorded in the "Explicitly out of scope" section of
[archive/ucp-2026-08-25-upgrade.md](archive/ucp-2026-08-25-upgrade.md).
