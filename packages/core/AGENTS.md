# Core Package Agent Guide

This package defines the reusable, framework-free SDK: domain objects, provider interfaces,
capability modules, protocol packs, and the request kernel that host apps and platform
integrations build on.

## Public Namespaces

Recorded in the public API snapshot:

- `Ucp\Sdk\Config`
- `Ucp\Sdk\Domain`
- `Ucp\Sdk\Enum`
- `Ucp\Sdk\Error`
- `Ucp\Sdk\Event`
- `Ucp\Sdk\Provider`
- `Ucp\Sdk\Repository`
- `Ucp\Sdk\Service`

Public but outside the snapshot: `Ucp\Sdk\Kernel`, `Ucp\Sdk\Module`, `Ucp\Sdk\Protocol`,
`Ucp\Sdk\Security`, except for classes marked `@internal`.

## Internal Namespace

- `Ucp\Sdk\Internal`
- `Ucp\Sdk\Protocol\Version\AbstractProtocolPack`
- the `@internal` helpers in `src/Security`

QA note:

- dead-code and coverage gates apply mainly to `src/Internal`
- do not add fake runtime usages just to satisfy a tool
- if a public contract has no in-repo caller, that is normal for this package
- this package requires only PHP and extensions; keep it that way, and prefer `ext-openssl` over a
  crypto package (`CoreComposerDependencySurfaceTest` enforces it)

## Main Layout

- `src/Config`
  `RuntimeConfig`, `RuntimeConfigBuilder`, and the config groups (protocol, security, transport,
  discovery, idempotency, webhooks, signing keys, OAuth)
- `src/Domain`
  version-neutral domain objects: catalog, cart, checkout, order, profile, webhook, HTTP
- `src/Provider`
  provider interfaces a host implements, plus checkout extensions in `Provider/Extension`
- `src/Module`
  capability modules that turn a provider into UCP operations
- `src/Protocol`
  `ProtocolPackInterface`, `ProtocolPackRegistry`, and one pack per UCP version in
  `Protocol/Version`
- `src/Kernel`
  `UcpKernel`, the pipeline stages in `Kernel/Pipeline`, and `UcpOperationBus`, the operation
  registry and the transport bindings in `Kernel/Operation`
- `src/Security`
  RFC 9421 signing and verification, JCS canonicalisation, detached JWS, SD-JWT mandate
  verification, signing-key management
- `src/Service`
  stable service interfaces a host can replace or decorate
- `src/Repository`
  replaceable persistence contracts and their records
- `src/Error`, `src/Event`, `src/Enum`
  protocol errors and their renderers, observable events, enums
- `src/Internal`
  default implementations: discovery, negotiation, profile building, webhook delivery, wire helpers
- `resources/schema/pinned/<version>`
  the upstream schemas, byte for byte; protocol packs point their schema references into it
- `resources/schema/compiled/<version>` and `resources/schema/ucp-lock.json`
  per-operation types generated from `pinned/` by `ucp-schema generate-types`; what the runtime
  validates against. Regenerate with `scripts/compile-ucp-schemas.sh`, never by hand

## Provider Model

Providers are the integration path for commerce platforms.

1. A provider implements a `Ucp\Sdk\Provider\*ProviderInterface` and returns `Ucp\Sdk\Domain`
   objects, never platform entities.
2. The matching module in `Ucp\Sdk\Module` exposes the provider as UCP operations. The Symfony
   bundle registers it automatically; without the bundle, construct it and pass it to the
   `OperationRegistry` constructor.
3. The protocol pack bound to the request encodes the domain objects for that UCP version.

Example:

```php
use Ucp\Sdk\Module\CatalogModule;

$catalogModule = new CatalogModule($catalogProvider);
```

Projects may also implement `Ucp\Sdk\Kernel\Operation\CapabilityModuleInterface` directly.

## Operation Model

- Keep REST, A2A, embedded, and MCP concepts transport-neutral here. Transports reach
  operations through `UcpOperationBus` and a `TransportBindingInterface`.
- Do not add per-platform operation branches. Platform differences belong in providers.
- Do not add per-version branches outside `Protocol/Version`.
- MCP-facing write operation metadata should use object payload schemas, not
  JSON-string arguments.

## Important Boundaries

- Keep platform objects out of `Ucp\Sdk\Domain`.
- Keep Symfony request or response objects out of provider interfaces; the kernel speaks
  `Ucp\Sdk\Domain\Http\HttpRequest` and `HttpResponse`.
- Keep storage contracts separate from providers.
- Do not move bundle-only transport concerns into this package.

## Security And Protocol Services

Public service interfaces in `Ucp\Sdk\Service` that host apps or platform plugins can decorate
or replace:

- `RuntimeConfigResolverInterface`
- `PublicRequestUriResolverInterface`
- `SigningKeyManagerInterface`
- `CapabilityNegotiatorInterface`
- `SchemaValidatorInterface`
- `ProfileBuilderInterface`
- `AgentProfileFetcherInterface`, `AgentKeyDirectoryFetcherInterface`, `DiscoveryHttpClientInterface`
- `OrderWebhookPublisherInterface`, `WebhookTransportInterface`
- `ClockInterface`, `EventDispatcherInterface`, `DiagnosticLoggerInterface`

Canonical JSON (RFC 8785) is `Ucp\Sdk\Security\JcsCanonicalizer`.

## Related Docs

- [../../docs/platform-adapters.md](../../docs/platform-adapters.md)
- [../../docs/mapping-flow.md](../../docs/mapping-flow.md)
- [../../docs/security-model.md](../../docs/security-model.md)
- [../../docs/upgrading-to-v1.md](../../docs/upgrading-to-v1.md)
- [../../docs/qa-dead-code.md](../../docs/qa-dead-code.md)
- [../symfony-bundle/AGENTS.md](../symfony-bundle/AGENTS.md)
