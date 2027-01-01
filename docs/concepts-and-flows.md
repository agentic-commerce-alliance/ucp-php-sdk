# Concepts And Flows

This document explains the main SDK concepts and the request flow from HTTP to platform code and back.

Use this together with [mapping-flow.md](./mapping-flow.md) and [repo-layout.md](./repo-layout.md).

## Main Layers

```mermaid
flowchart LR
    A["HTTP request"] --> B["Symfony bundle"]
    B --> C["Core SDK"]
    C --> D["Platform providers"]
    D --> E["Commerce platform"]
```

- The Symfony bundle owns HTTP wiring and JSON protocol mapping.
- The core SDK owns protocol DTOs, validation, signing, idempotency, negotiation, and shared orchestration.
- Platform providers translate between the shared SDK and a real commerce platform such as Shopware.

## Inbound Request Flow

```mermaid
flowchart TD
    A["Platform sends UCP request"] --> B["Bundle controller (RestFrontController, A2aController, ...)"]
    B --> C["UcpKernel: build RequestContext from RuntimeConfigResolver"]
    C --> D["Pipeline stages in order: transport availability, body size, JSON-RPC envelope, protocol version, agent profile, signature, response signing, operation resolution, idempotency, negotiation"]
    D --> E["OperationDispatchStage"]
    E --> F["UcpOperationBus: request schema validation and wire decoding"]
    F --> G["Capability module (Ucp\\Sdk\\Module\\*Module or custom CapabilityModuleInterface)"]
    G --> H["Host provider (Ucp\\Sdk\\Provider\\*ProviderInterface)"]
    H --> I["Public Ucp\\Sdk\\Domain object"]
    I --> J["UcpOperationBus: wire encoding and response schema validation"]
    J --> K["Symfony JSON response"]
```

Notes:

- Wire codecs in the protocol packs (`Ucp\Sdk\Protocol\Version\*`) are protocol mapping only. They must not become platform mappers.
- `UcpKernel` builds the transport-neutral `Ucp\Sdk\Kernel\RequestContext` used by modules and providers.
- A capability is either a bundled module wired from a provider service or a fully custom `CapabilityModuleInterface`.

## Outbound Webhook Flow

```mermaid
flowchart TD
    A["Order event in host app"] --> B["OrderWebhookPublisherInterface"]
    B --> C["Build webhook payload DTO"]
    C --> D["Resolve signing key"]
    D --> E["Add Content-Digest and RFC 9421 signature"]
    E --> F["Send HTTP request"]
    F --> G["WebhookDispatchResult"]
```

Notes:

- The shared SDK owns signing and delivery behavior.
- The host app or platform plugin decides when a webhook should be sent.
- Transport-specific webhook triggers still belong to the host app or platform plugin.

## Extension Model

```mermaid
flowchart LR
    A["Host app"] --> B["Register services"]
    B --> C["Providers and capability modules"]
    B --> D["Payment handlers"]
    B --> E["Checkout extensions and response sealers"]
    B --> F["Pipeline stages and transport bindings"]
    B --> G["Webhook enrichers and embedded renderers"]
    C --> H["Shared SDK runtime"]
    D --> H
    E --> H
    F --> H
    G --> H
```

- Public extension points live in `Ucp\Sdk\Provider`, `Ucp\Sdk\Repository`, selected `Ucp\Sdk\Service` interfaces, and `Ucp\Sdk\Kernel\Operation\CapabilityModuleInterface`. See [extension-contract.md](./extension-contract.md).
- Internal classes under `Ucp\Sdk\Internal` and bundle bridge code are not the place to build platform-specific behavior.

## What This SDK Does Not Own

```mermaid
flowchart LR
    A["Shared SDK"] --> B["REST protocol support"]
    A --> F["A2A protocol support"]
    A --> G["Embedded transport hooks"]
    A --> H["MCP profile metadata"]
    A --> C["Shared orchestration"]
    A -. not here .-> D["Shopware admin UI"]
    A -. not here .-> E["Shopware DAL definitions"]
    A -. not here .-> I["Shopware-specific MCP tools"]
```

- Keep transport support generic, configurable, and reusable.
- Put platform-specific product, cart, order, and payment mapping into platform plugins.
- For Shopware-specific wiring, see [shopware-plugin-blueprint.md](shopware-plugin-blueprint.md).
