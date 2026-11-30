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
- `LoyaltyProviderInterface`
- `PermalinkProviderInterface`
- `TokenizationProviderInterface`
- `PaymentHandlerInterface`

## Recommended Integration Pattern

1. Implement providers in the host package or plugin.
2. Return public `Ucp\Sdk\Domain` objects, never platform entities.
3. Register each provider as a service. The Symfony bundle wires the matching `Ucp\Sdk\Module\*Module` automatically; `TokenizationModule` is the exception and must be registered by hand.

A fully custom `CapabilityModuleInterface` implementation is still valid when no provider interface covers the capability.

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
