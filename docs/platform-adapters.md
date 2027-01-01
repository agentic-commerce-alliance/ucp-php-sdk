# Platform Adapters

This SDK separates protocol work from commerce-platform work through provider interfaces in `packages/core/src/Provider`. The file keeps its 0.0.x name; in 1.0.0 the adapters are called providers.

## Goal

The shared SDK should own UCP orchestration once.

Commerce platforms should only need to map their own services and entities into the public domain objects already defined in `Ucp\Sdk\Domain`.

## Main Contracts

- `CatalogProviderInterface`
- `CartProviderInterface`
- `DiscountProviderInterface`
- `CheckoutProviderInterface`
- `OrderProviderInterface`
- `IdentityLinkingProviderInterface`
- `LocationProviderInterface`
- `AskProviderInterface`
- `LoyaltyProviderInterface`
- `PermalinkProviderInterface`
- `TokenizationProviderInterface`
- `PaymentHandlerInterface`, and optionally `PaymentProcessorInterface` for a handler that also charges the instruments naming it

## Recommended Integration Pattern

1. Implement providers in the host package or plugin.
2. Return public `Ucp\Sdk\Domain` objects, never platform entities.
3. Register each provider as a service. The Symfony bundle wires the matching `Ucp\Sdk\Module\*Module` automatically; `TokenizationModule` is the exception and must be registered by hand.

A fully custom `CapabilityModuleInterface` implementation is still valid when no provider interface covers the capability.

## Discount Codes

The discount capability has no operation of its own: codes arrive as `discounts.codes` on
`create_cart` and `update_cart`. Where they are applied depends on whether they change the cart
totals.

- They do not, or the platform resolves them apart from pricing: implement
  `DiscountProviderInterface`. `CartModule` calls `apply()` with the cart the cart provider
  returned and attaches the `Discounts` it returns. Registering the provider advertises the
  capability.
- They do, as in most shop systems where a code is a promotion the cart recalculates: apply them
  in the cart provider, from `$command->discountCodes` (`null` keeps the cart's codes, `[]` clears
  them), and return the cart with `Cart::withDiscounts()`. `apply()` returns only `Discounts` and
  cannot change totals. `CartModule` keeps discounts a cart already carries and does not call a
  discount provider for it, so none is needed. Register the module to advertise the capability:

```php
$services->set(\Ucp\Sdk\Module\DiscountModule::class);
```

With `autoconfigure` on, the service is tagged as a capability module, and the bundle then does
not register its own.

On a checkout session the codes arrive the same way, as `$command->discountCodes` on
`CheckoutCreateCommand` and `CheckoutUpdateCommand`, with the same `null` and `[]` meaning
(`shopping/extensions/discount.md`, "Operations": "The same semantics apply to both resources").
The checkout provider applies them, because checkout pricing is its job, and returns them as
`Checkout::$discounts`; `CheckoutModule` calls no discount provider. A checkout created from a cart
carries the cart's codes forward when the request names none ("Cart-to-checkout continuity").
`discounts` is never a member of `$extensions`: the commands do not receive it there, and
`Checkout` refuses it there.

Per-store or sales-channel resolution should live in `RuntimeConfigResolverInterface` and in the provider implementation itself, not in a separate generic store-context contract.

## What The Shared SDK Already Provides

- public provider interfaces
- capability modules for every provider
- request context, validation, signing, negotiation, and webhook orchestration
- `Ucp\Sdk\Kernel\Operation\UcpOperationBus`, the transport-agnostic seam. A
  platform serving UCP over a transport this bundle does not ship — a Store API MCP tool, say —
  calls it rather than reimplementing payload mapping, request and response validation and the
  response envelope per transport. See
  [extension-contract.md](extension-contract.md).

## What A Shopware Plugin Should Provide

- sales-channel aware runtime config resolution
- DAL-backed platform providers
- payment method mapping
- order event triggers for webhook publishing
- admin UI and operator tooling
- Store API MCP proxy/tool wiring and embedded page rendering when those
  surfaces need Shopware runtime context

See [shopware-plugin-blueprint.md](shopware-plugin-blueprint.md) for the platform-specific breakdown.
