# Repo Layout

This document explains where code and docs belong in this repo.

Use it when you are unsure where to place a new class, config file, test, or note.

## Top-Level Layout

```mermaid
flowchart TD
    A["Repo root"] --> B["packages/core"]
    A --> C["packages/symfony-bundle"]
    A --> D["examples"]
    A --> E["docs"]
    A --> F["tools"]
    A --> G["docker"]
    A --> H["scripts"]
```

- `packages/core`: framework-free SDK code
- `packages/symfony-bundle`: Symfony HTTP wiring and default storage adapters
- `examples`: sample apps
- `docs`: cross-cutting docs and architecture notes
- `tools`: local helper scripts and QA helpers
- `docker`: repo-local container setup
- `scripts`: helper scripts for repo maintenance

## Placement Rules

| If you are adding... | Put it here | Why |
| --- | --- | --- |
| Public domain objects | `packages/core/src/Domain` | Version-neutral canonical model |
| Public provider interfaces | `packages/core/src/Provider` | Stable platform extension surface |
| Capability modules | `packages/core/src/Module` | Operation definitions and provider calls per capability |
| Kernel, pipeline stages, operation bus | `packages/core/src/Kernel` | Request handling and dispatch |
| Per-version wire codecs and protocol packs | `packages/core/src/Protocol` | Wire mapping per UCP version |
| Public service interfaces | `packages/core/src/Service` | Replaceable integration hooks |
| Public repository interfaces | `packages/core/src/Repository` | Replaceable storage contracts |
| Signing, verification, canonicalization | `packages/core/src/Security` | Security-critical code |
| Default runtime implementations | `packages/core/src/Internal` | Internal shared behavior |
| Symfony controllers, routing, commands | `packages/symfony-bundle/src` | Bundle-owned HTTP and framework wiring |
| Default DBAL storage adapters | `packages/symfony-bundle/src/Storage` | Default Symfony storage only |
| Example merchant logic | `examples/merchant-symfony-app/src` | Demo code, not shared SDK |
| Tiny integration sample code | `examples/bootstrap-symfony-app/src` | Minimal reference |
| Cross-cutting docs | `docs` | Repo-wide explanation |
| QA and support scripts | `tools` | Local tooling |

## Decision Flow

```mermaid
flowchart TD
    A["New code"] --> B{"Is it public SDK API?"}
    B -- "Yes" --> C{"Is it protocol model or contract?"}
    C -- "Domain object or enum" --> D["packages/core/src/Domain or Enum"]
    C -- "Provider, service, or repository contract" --> E["packages/core/src/Provider, Service, or Repository"]
    B -- "No" --> F{"Is it shared runtime behavior?"}
    F -- "Yes" --> G["packages/core/src/Internal"]
    F -- "No" --> H{"Is it Symfony-only wiring?"}
    H -- "Yes" --> I["packages/symfony-bundle/src"]
    H -- "No" --> J{"Is it example-only?"}
    J -- "Yes" --> K["examples/.../src"]
    J -- "No" --> L["docs, tools, docker, or platform plugin repo"]
```

## Core Package Structure

```mermaid
flowchart TD
    A["packages/core/src"] --> B["Config"]
    A --> C["Domain"]
    A --> D["Enum"]
    A --> E["Error"]
    A --> F["Event"]
    A --> G["Internal"]
    A --> H["Kernel"]
    A --> I["Module"]
    A --> J["Protocol"]
    A --> K["Provider"]
    A --> L["Repository"]
    A --> M["Security"]
    A --> N["Service"]
```

Use these rules:

- `Config`: `RuntimeConfig` and its typed sections
- `Domain`: immutable, version-neutral domain objects
- `Error`: protocol exceptions, error codes, and error renderers
- `Internal`: default implementations and runtime helpers
- `Kernel`: `UcpKernel`, pipeline stages, `RequestContext`, and the operation bus
- `Module`: capability modules that bind operations to providers
- `Protocol`: protocol packs and wire codecs per UCP version
- `Provider`: public platform provider and extension interfaces
- `Repository`: public storage contracts
- `Security`: RFC 9421 signing and verification, JCS, URL safety, SD-JWT mandates
- `Service`: public service interfaces

## Symfony Bundle Structure

```mermaid
flowchart TD
    A["packages/symfony-bundle/src"] --> B["Bridge"]
    A --> C["Command"]
    A --> D["Controller"]
    A --> E["DependencyInjection"]
    A --> F["Routing"]
    A --> G["Storage"]
    A --> H["Validation"]
```

Use these rules:

- `Bridge`: Symfony adapters for HTTP, events, logging, and runtime config, not platform-domain mapping
- `Command`: operator commands such as signing-key and storage helpers
- `Controller`: HTTP transport endpoints for REST, A2A, embedded, OAuth, permalinks, and discovery
- `DependencyInjection`: bundle configuration, service wiring, and capability-module registration
- `Routing`: the versioned route loader
- `Storage`: default DBAL repositories, schema bootstrapper, and secret encryption
- `Validation`: JSON Schema validation

## What Must Stay Out Of This Repo Area

```mermaid
flowchart LR
    A["Shared SDK repo"] -. not here .-> B["Shopware entity classes"]
    A -. not here .-> C["Shopware DAL definitions"]
    A -. not here .-> D["Shopware admin module"]
    A -. not here .-> E["Shopware-specific MCP tools"]
```

- Shopware plugin code belongs on top of this SDK, not inside `packages/core`.
- Generic transport metadata and controllers can live in the shared SDK when they stay platform-neutral.
- Doctrine DBAL bridge code is a default Symfony storage adapter, not the model every adopter must use.

## Test Placement

| Test type | Put it here |
| --- | --- |
| Core unit test | `packages/core/tests/Unit` |
| Bundle unit or integration test | `packages/symfony-bundle/tests` |
| Example app behavior test | in the main repo PHPUnit suites, using the example app source |

## Docs Placement

| Doc type | Put it here |
| --- | --- |
| Human repo overview | root `README.md` |
| Folder-specific human guide | local `README.md` in that folder |
| Technical agent guidance | local `AGENTS.md` in that folder |
| Cross-cutting architecture note | `docs/*.md` |

## Quick Examples

- New shared checkout domain object: `packages/core/src/Domain/Checkout`
- New default RFC 9421 helper: `packages/core/src/Security`
- New bundle route: `packages/symfony-bundle/src/Controller`
- New default DBAL repository: `packages/symfony-bundle/src/Storage`
- New Shopware-specific cart mapping: not in this repo area, put it in the Shopware plugin
