# Shopware Plugin Blueprint

This document describes what a Shopware plugin such as `SwagAgenticCommerce`
should build on top of the v1 SDK. All Shopware code lives in the plugin; nothing
here belongs in `packages/`.

The plain Symfony reference merchant in
[examples/merchant-symfony-app](../examples/merchant-symfony-app/README.md) wires
the same extension points and is the shape to copy.

## What The SDK Owns

Reuse these from the SDK instead of rebuilding them in the plugin:

- the request kernel: signature verification, platform profile fetch, capability
  negotiation, idempotency, schema validation, and the response envelope
- the protocol packs for `2026-08-25` and `2026-04-08`, which own every wire shape,
  so the plugin has no version branches
- the capability modules, registered automatically by
  `RegisterCapabilityModulesPass` for every `Ucp\Sdk\Provider\*ProviderInterface`
  service the plugin defines
- REST, A2A and embedded controllers and their routes
- `Ucp\Sdk\Kernel\Operation\UcpOperationBus`,
  `Ucp\Sdk\Kernel\Operation\ToolDescriptorGenerator` and
  `Ucp\Sdk\Error\JsonRpcErrorRenderer` for an MCP endpoint
- `Ucp\Sdk\Service\OrderWebhookPublisherInterface`: version encoding, signing,
  `Webhook-Id`, and delivery
- `Ucp\Sdk\Symfony\Storage\SchemaBootstrapper` and the default DBAL repositories

## What The Plugin Implements

### Per-sales-channel configuration

Implement `Ucp\Sdk\Service\RuntimeConfigResolverInterface` and alias it over the
bundle default. Inject the bundle's configured `Ucp\Sdk\Config\RuntimeConfig`
service and derive the sales channel's config from it with `toBuilder()`:

```php
use Ucp\Sdk\Config\RuntimeConfig;

public function __construct(private readonly RuntimeConfig $configured)
{
}

// in resolve():
return $this->configured->toBuilder()
    ->withTenantId($salesChannelId)
    ->withProtocol($protocolConfig)
    ->withSecurity($securityConfig)
    ->withTransport($transportConfig)
    ->build();
```

`toBuilder()` keeps every group the resolver does not replace, so the plugin's
`ucp_sdk` bundle configuration (webhooks, signing keys, OAuth issuer, discovery
cache, and so on) still applies. `RuntimeConfig::builder($baseUri)` starts from the
SDK defaults instead and ignores that configuration.

The tenant id scopes the SDK state every `Ucp\Sdk\Repository` interface stores, so
one Shopware installation can serve several sales channels without sharing keys,
nonces or idempotency records.

Routes are mounted for every protocol version the SDK ships a pack for, whatever
the bundle configuration enables. Which of them a sales channel serves is decided
per request from the resolved `RuntimeConfig`: a version it does not serve answers
`404 endpoint_not_found`, so each sales channel can serve its own set. See
[ucp-version-support-policy.md](ucp-version-support-policy.md).

### Public request URI

Shopware's `RequestTransformer` strips a sales-channel path prefix such as `/de`
from `REQUEST_URI` before controllers run and keeps the original in the
`sw-original-request-uri` request attribute
(`RequestTransformer::ORIGINAL_REQUEST_URI`). Signature verification covers
`@target-uri`, and the configuration resolver identifies the sales channel by that
prefix, so both need the URI the caller used.

Implement `Ucp\Sdk\Symfony\Bridge\RequestUriExtractorInterface` (one method,
`extract(Request $request): string`) and alias it over the bundle default
`RawRequestUriExtractor`. Every bundle controller builds the SDK's `HttpRequest`
through it, so the prefix is on `HttpRequest::$absoluteUri` before either resolver
runs: the bundle's `PublicRequestUriResolverInterface` default can stay, and the
`RuntimeConfigResolverInterface` sees the prefixed URI without restoring it. Read
scheme and host from the request's trusted-proxy-aware getters
(`getSchemeAndHttpHost()`), never from forwarded headers directly, so a client
cannot choose the URI its signature is checked against:

```php
use Symfony\Component\HttpFoundation\Request;
use Ucp\Sdk\Symfony\Bridge\RawRequestUriExtractor;
use Ucp\Sdk\Symfony\Bridge\RequestUriExtractorInterface;

final class OriginalRequestUriExtractor implements RequestUriExtractorInterface
{
    public function extract(Request $request): string
    {
        $original = $request->attributes->get('sw-original-request-uri');

        return is_string($original)
            ? $request->getSchemeAndHttpHost() . $original
            : (new RawRequestUriExtractor())->extract($request);
    }
}
```

An MCP endpoint the plugin serves itself builds its `HttpRequest` with the bundle's
`Ucp\Sdk\Symfony\Bridge\SymfonyHttpBridge` service, which uses the same extractor;
for a sub-request, hand it the main request.

### Providers

Implement the providers against the Store API, not the DAL, per the platform
boundary rule in [AGENTS.md](../AGENTS.md):

| Interface (`Ucp\Sdk\Provider\…`) | Capability |
|---|---|
| `CatalogProviderInterface` | catalog |
| `CartProviderInterface` | cart |
| `DiscountProviderInterface` | not needed: promotions change the totals, so the cart provider applies the codes as promotion line items and the plugin registers `DiscountModule` instead ([platform-adapters.md](platform-adapters.md#discount-codes)) |
| `CheckoutProviderInterface` | checkout |
| `OrderProviderInterface` | order read |
| `IdentityLinkingProviderInterface` | identity linking |
| `AskProviderInterface`, `LocationProviderInterface`, `LoyaltyProviderInterface`, `PermalinkProviderInterface` | optional capabilities |
| `PaymentHandlerInterface` | one service per payment handler, tagged `ucp_sdk.payment_handler` automatically; it publishes the descriptor only. `PaymentProcessorInterface` (`supports`, `process`) is optional and only for a checkout provider that charges through its handlers |
| `Extension\CheckoutAp2KeysInterface` | AP2 mandates (see [security-model.md](security-model.md#ap2-mandates)) |

Defining the service is enough; the bundle registers the matching module. Providers
return the version-neutral objects in `Ucp\Sdk\Domain`, and the bound protocol pack
encodes them for whichever version the request uses.

`TokenizationProviderInterface` is the exception: `TokenizationModule` is not
registered automatically. A plugin that offers tokenization defines
`Ucp\Sdk\Module\TokenizationModule` itself, with the provider and the capability
name, tagged `ucp_sdk.capability_module`.

### MCP

The SDK advertises the MCP endpoint configured in `transport.endpoints.mcp` but does
not serve one. The plugin's MCP controller should hand every JSON-RPC message to
`UcpKernel::handle()` on `Transport::Mcp`, so `tools/call` gets signature verification,
idempotency and negotiation, and every message gets the body-size limit and one JSON-RPC decode.
The MCP session methods (`initialize`, `tools/list`, notifications) belong to the plugin's MCP
server. They are signed like every other request, so they go through the same checks: answer them
from a pipeline stage ordered after the signature stage, describing tools with
`ToolDescriptorGenerator::generate()`, or, when another MCP server answers them, call
`UcpKernel::authenticate()` first and forward only when it returns `null`. The reference
merchant's `ReferenceMcpController` and `ReferenceMcpSessionStage` show the first shape.

### Order webhooks

An order event subscriber maps the Shopware order to `Ucp\Sdk\Domain\Order\Order`
and calls:

```php
$publisher->publish($order, $webhookUrl, $runtimeConfig);
```

The full signature is `publish(Order $order, string $targetUrl, RuntimeConfig $config,
?string $eventId = null, ?UcpProtocolVersion $targetVersion = null,
?\DateTimeImmutable $occurredAt = null): WebhookDispatchResult`. To send an event again later, pass
its original `$eventId` and `$occurredAt`.
Pass the sales channel's `RuntimeConfig` so tenant scoping and signing keys match the
channel.

### Storage

Either call `SchemaBootstrapper::ensureSchema()` from the plugin's `install()` and
`update()`, or replace individual repositories in `Ucp\Sdk\Repository` with
DAL-backed ones. `SchemaBootstrapper` only creates missing tables, columns and
indexes; it never drops or alters what exists, so columns or indexes the plugin adds
survive it.

### Embedded pages

Implement `Ucp\Sdk\Symfony\Bridge\EmbeddedPageRendererInterface` to render cart,
checkout and payment-action pages. It is tagged `ucp_sdk.embedded_renderer`
automatically; origin and frame-ancestor checks stay in the SDK. `render()` receives an
`EmbeddedPage` with the resolved `RequestContext` and the verified `Origin`, and
`$page->read()` returns the cart or checkout as the REST binding encodes it. `read()` fails
closed: it refuses with `403 access_denied` until an
`Ucp\Sdk\Symfony\Bridge\EmbeddedPageAuthenticatorInterface` service (tagged
`ucp_sdk.embedded_authenticator` automatically) accepts the load. The plugin implements one
that validates its own `ec_auth` token from the page URL; the SDK ships no token format,
because the spec leaves it to the business.

A cart or checkout the plugin offers for embedding passes an `EmbeddedSession` with the
delegations it accepts for that session; the SDK writes it into `ucp.services` as the
embedded binding. Without one the session is redirect-only.

### Plugin-only concerns

- sales-channel scoped UCP configuration in plugin-owned DAL state
- payment method mapping
- admin UI, ACL, diagnostics and operator flows

## Plugin Shape

```mermaid
flowchart TD
    subgraph Plugin["Shopware plugin"]
        RCR["RuntimeConfigResolverInterface<br/>(tenantId = sales channel id)"]
        URR["PublicRequestUriResolverInterface<br/>(restores the /de prefix)"]
        P["Store API backed providers"]
        MCP["MCP proxy controller"]
        SUB["Order event subscriber"]
        DAL["Optional DAL-backed repositories"]
    end

    subgraph SDK["ucp-php-sdk (core + symfony-bundle)"]
        Kernel["UcpKernel + protocol packs"]
        Bus["UcpOperationBus"]
        Hook["OrderWebhookPublisherInterface"]
        Repo["Repository interfaces"]
    end

    RCR --> Kernel
    URR --> Kernel
    P --> Bus
    MCP --> Bus
    SUB --> Hook
    DAL --> Repo
    Kernel --> Bus
```

## Important Boundaries

- Keep Shopware DAL definitions in the plugin, not in the SDK.
- Keep Shopware-specific MCP tools and Store API wiring in the plugin.
- Do not subclass SDK controllers to change commerce behaviour; use the resolvers,
  providers and tagged extension points above.
- Keep sales-channel configuration in plugin-owned state. Do not push Shopware
  admin UX or DAL assumptions into SDK configuration.

## Suggested Build Order

1. Runtime config resolver and public request URI resolver
2. Catalog, cart and discount providers
3. Checkout provider and payment handlers
4. Order provider and the order webhook subscriber
5. MCP proxy onto `UcpOperationBus`
6. Storage: `SchemaBootstrapper` or DAL-backed repositories
7. Admin UI and diagnostics
8. Conformance: run `ucp-conformance-agent` against a Shopware lane for each
   enabled version, including a path-prefixed sales channel
