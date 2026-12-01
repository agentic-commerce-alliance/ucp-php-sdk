# Mapping Flow

This doc answers one practical question first:

## What Do I Need To Implement?

You have two valid integration styles.

### Option 1. Implement provider interfaces

Implement `Ucp\Sdk\Provider\*ProviderInterface`, for example `CatalogProviderInterface` or
`CheckoutProviderInterface`. This is the normal path:

1. your provider returns public `Ucp\Sdk\Domain` objects
2. the matching capability module in `Ucp\Sdk\Module` declares the capability and its operations
3. the Symfony bundle registers that module automatically when it finds your provider service, and
   exposes it on every enabled transport

### Option 2. Implement a capability module directly

Implement `Ucp\Sdk\Kernel\Operation\CapabilityModuleInterface` yourself when no provider
interface covers the capability. The bundle autoconfigures it with the `ucp_sdk.capability_module`
tag.

## What You Usually Do Not Need To Implement

- You do not need to touch the wire codecs in `Ucp\Sdk\Protocol\Version\*`.
- You do not need to replace `PublicRequestUriResolverInterface` unless your host derives its public request URI from something other than Symfony's request and `protocol.base_uri`. Behind a reverse proxy, configure `framework.trusted_proxies` and `framework.trusted_headers` (including `x-forwarded-prefix` when the proxy strips a path prefix): the default resolver honours forwarded headers only from a proxy Symfony trusts, because they decide the `@target-uri` a signature is checked against.
- You do not need to replace repository interfaces if the default Symfony DBAL storage is enough.
- You do not need to create a platform-specific storage layer on day one just because the interfaces exist.

## The Three Mapping Layers

## Route Shapes Worth Knowing

`catalog.product` is served at **`POST /ucp/v1/catalog/product`** with the id in the body, which
is what `services/shopping/rest.openapi.json` has defined at every published protocol version.
The pre-0.0.6 `GET /ucp/v1/catalog/product/{id}` was removed in 1.0.0.

## 1. Protocol Mapping

Lives in `packages/symfony-bundle`.

Flow:

1. Symfony request enters a bundle controller and `UcpKernel`.
2. The kernel builds a transport-neutral `RequestContext`.
3. `UcpOperationBus` validates the payload and decodes it with the protocol pack's wire codecs into `Ucp\Sdk\Domain` commands and queries.
4. The capability module calls your provider, which returns public `Ucp\Sdk\Domain` objects.
5. The bus encodes the result back into wire JSON for the negotiated protocol version.

This layer must stay free of Shopware entities, DAL objects, or other platform types.

## 2. Platform Mapping

Lives behind the provider interfaces in `packages/core/src/Provider`, or in a custom capability module.

Flow with providers:

1. Platform provider reads platform services, repositories, or entities.
2. Provider maps them into public `Ucp\Sdk\Domain` objects such as `Product`, `Cart`, `Checkout`, or `Order`.
3. The capability module declares the capability and forwards each operation to the provider.

This is where a Shopware plugin such as `SwagAgenticCommerce` should live.

### Requiring a field the protocol leaves optional

Platform rules that go beyond the protocol belong in the provider too. Shopware, for example, cannot
place an order without a buyer email, while `buyer` is optional on create and update in every
supported release. The provider keeps the checkout `incomplete` and names what is missing:

```php
use Ucp\Sdk\Domain\Checkout\CheckoutMessage;
use Ucp\Sdk\Domain\Checkout\CheckoutStatus;

$hasEmail = trim($buyer?->email ?? '') !== '';
$status = $hasEmail ? CheckoutStatus::ReadyForComplete : CheckoutStatus::Incomplete;
$messages = $hasEmail ? [] : [CheckoutMessage::fieldRequired('$.buyer.email', 'Buyer email is required')];
```

`fieldRequired()` builds the `field_required` error from the checkout specification's example, with
severity `recoverable`: the platform can resolve it in band by sending the field on an update. The
shared SDK and the reference merchant require no such field.

## 3. Storage Mapping

Lives behind repository interfaces.

Flow:

1. SDK service needs infrastructure state.
2. Repository interface abstracts that state.
3. Bundle default implementation stores it with Doctrine DBAL.
4. Platform-specific packages may replace those repositories if needed.

## Namespace Cheat Sheet

- `Ucp\Sdk\Provider`
  Platform provider interfaces and extension hooks
- `Ucp\Sdk\Module`
  Capability modules that wrap the providers
- `Ucp\Sdk\Domain`
  Public domain objects, commands, and queries
- `Ucp\Sdk\Config`
  Runtime configuration (`RuntimeConfig`)
- `Ucp\Sdk\Repository`
  Replaceable storage contracts for SDK state
- `Ucp\Sdk\Service`
  Replaceable protocol or orchestration services
- `Ucp\Sdk\Kernel`
  Kernel, pipeline stages, and the operation bus
- `Ucp\Sdk\Protocol`
  Protocol packs and wire codecs per protocol version
- `Ucp\Sdk\Internal`
  Default runtime implementations, not extension surface

## Rule Of Thumb

- HTTP JSON belongs in the bundle.
- Platform entities belong in providers or custom modules, never in public `Ucp\Sdk\Domain` objects.
- SDK infrastructure state belongs in repository adapters.
- If a project can implement a capability directly without losing clarity, that is acceptable.
