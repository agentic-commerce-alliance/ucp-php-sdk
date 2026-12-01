# UCP PHP SDK

UCP PHP SDK for Symfony and plain PHP.

This repo contains the shared SDK, a Symfony bundle, two example apps, local Docker tooling, and the docs needed to build future platform integrations on top.

## Read this first

**New to UCP?** UCP (Unified Commerce Protocol) is an open protocol that lets agents and external clients discover and use a merchant's commerce capabilities — catalog, cart, checkout, tokenization, identity linking, and order read — over a standard contract. This SDK implements the merchant side in PHP. Spec: <https://ucp.dev/specification/overview/> (protocol target `2026-08-25`).

**Want to integrate?** Start with the **[Getting Started guide](docs/getting-started.md)** — it takes you from `composer require` to your first request, for both the Symfony bundle and the framework-free core. Then run an [example app](#example-apps).

For technical notes and agent-facing examples, see [AGENTS.md](AGENTS.md).

Project policies:

- contribution workflow: [CONTRIBUTING.md](CONTRIBUTING.md)
- vulnerability reporting: [SECURITY.md](SECURITY.md)

## Packages

- `ucp-php-sdk/monorepo` is the root workspace package for this repo.
- `ucp-php-sdk/core` is the framework-free core package.
- `ucp-php-sdk/symfony-bundle` is the Symfony integration package.

External consumers should install the core package or the Symfony bundle directly. The root package is the workspace package for this monorepo.

More detail:

- [packages/README.md](packages/README.md)
- [packages/core/README.md](packages/core/README.md)
- [packages/symfony-bundle/README.md](packages/symfony-bundle/README.md)

## Main Idea

The shared SDK owns protocol work:

- UCP domain objects, provider interfaces, and protocol packs per version
- the kernel pipeline: request context, signing, idempotency, negotiation, and validation
- capability modules that call the host's `Ucp\Sdk\Provider\*ProviderInterface` services

The Symfony bundle owns HTTP wiring:

- routes and controllers
- default storage adapters based on Doctrine DBAL
- console commands for signing keys
- one aggregate cleanup command for retained SDK state
- generic A2A and embedded endpoints when those transports are enabled in runtime configuration

Commerce platforms implement the provider interfaces in `Ucp\Sdk\Provider`; the bundle registers the matching capability module for each provider service it finds. A fully custom capability implements `Ucp\Sdk\Kernel\Operation\CapabilityModuleInterface` instead. A Shopware plugin such as `SwagAgenticCommerce` should stay DAL-first and use the shared SDK through the public contracts. The SDK now keeps full UCP transport parity at the generic layer: REST runtime, A2A runtime, embedded transport hooks/controllers, and MCP profile metadata. Shopware-specific MCP tooling and DAL wiring still belong in the Shopware plugin.

## Quickstart

This section sets up the local development toolchain. To integrate the SDK into your own application instead, follow the [Getting Started guide](docs/getting-started.md).

Build the local toolchain and install dependencies:

```bash
docker compose build php
docker compose run --rm php composer install
```

Run the tests:

```bash
docker compose run --rm php composer test
```

## Install

Current release track: `0.0.10`.

Release organization:

- GitHub Releases are the source of truth for version-specific release notes.
- [docs/release-process.md](docs/release-process.md) describes how releases are prepared and what each GitHub Release should contain.
- Release Drafter keeps an upcoming draft release current on `main`.

Framework-free install:

```bash
composer require ucp-php-sdk/core:^0.0.10
```

Symfony install:

```bash
composer require ucp-php-sdk/symfony-bundle:^0.0.10
```

Run the full QA pipeline:

```bash
docker compose run --rm php composer qa
```

Generate coverage and dead-code reports:

```bash
docker compose run --rm php composer coverage
docker compose run --rm php composer coverage:internal
docker compose run --rm php composer coverage:gate
docker compose run --rm php composer dead-code
docker compose run --rm php composer unused-deps
docker compose run --rm php composer mutation
docker compose run --rm php composer mutation:changed
docker compose run --rm php composer mutation:gate
docker compose run --rm php composer mutation:full
docker compose run --rm php composer mutation:security
```

`composer mutation:security` is a focused, opt-in mutation run over the crypto and signing code in `packages/core/src/Security` (the security-critical paths the main mutation config excludes for speed). It enforces an 85% MSI on that code and is not part of the `qa` gate; run it when changing signing, canonicalization, or key-management logic.

`composer qa` now enforces both the internal coverage gate and the fast scoped mutation gate. Use `composer mutation:changed` for a fast local diff-based mutation run over changed files and related tests, and `composer mutation:full` for the slower broad sweep.

Mutation runs use a fixed local default of `7` Infection workers. Override that per run with `MUTATION_THREADS`, for example `docker compose run --rm -e MUTATION_THREADS=4 php composer mutation:full`. CI and release workflows pin `MUTATION_THREADS=4` to match the runner's 4 vCPUs. Mutation runs also raise the Infection process to `512M`, since the container ships no `php.ini` and Infection's teardown needs more headroom than PHP's `128M` default leaves.

## Runtime Defaults

- OAuth authorization codes are single-use and expire after `600` seconds by default.
- Request bodies are capped at `262144` bytes by default.
- Stored idempotent response bodies are capped at `262144` bytes by default.
- `security.signature_policy` accepts `off`, `log`, or `strict`.
- `transport.enabled` defaults to `rest`; valid values are `rest`, `mcp`, `a2a`, and `embedded`.
- `protocol.enabled_capabilities` defaults to an empty list, which means every registered capability is enabled. Configure capability names to expose and dispatch only that allowlist.
- `transport.endpoints` can override generated profile endpoints per transport.
- `transport.version_endpoints` overrides them for one protocol version (`'2026-04-08' => ['mcp' => '...']`), for a host that serves another endpoint per version.
- `mcp` is metadata-only in the shared SDK and must provide `transport.endpoints.mcp`; the SDK does not generate or handle a default `/ucp/mcp` runtime endpoint.
- Webhook publishing requires an existing active signing key. Generate one before sending live webhooks.
- The default DBAL storage schema is not created from repository constructors. Run `bin/console ucp:storage:bootstrap`, or call `SchemaBootstrapper::ensureSchema()` from your install, update, deployment, or startup lifecycle, before using the default repositories.
- Expired SDK state can be purged with `docker compose run --rm php php bin/console ucp:storage:cleanup`.
- `storage.dsn` defaults to in-memory SQLite and `storage.encryption_secret` to a development placeholder. Set both for any deployed environment.
- SDK-local canonical JSON (RFC 8785) is produced by `Ucp\Sdk\Security\JcsCanonicalizer`.

For live deployments and release readiness, use the [production operator checklist](docs/production-operator-checklist.md).

## Security

- Vulnerability reporting policy: [SECURITY.md](SECURITY.md)

## Example Apps

- [examples/bootstrap-symfony-app/README.md](examples/bootstrap-symfony-app/README.md) is the smallest useful bundle integration.
- [examples/merchant-symfony-app/README.md](examples/merchant-symfony-app/README.md) is the more realistic merchant reference with catalog, cart, checkout, order read, identity linking, AP2 mandates, and order webhook flows. It does not implement tokenization.

## Architecture Docs

- [docs/upgrading-to-v1.md](docs/upgrading-to-v1.md) (0.0.x to 1.0.0 migration)
- [docs/getting-started.md](docs/getting-started.md)
- [docs/troubleshooting.md](docs/troubleshooting.md)
- [docs/concepts-and-flows.md](docs/concepts-and-flows.md)
- [docs/extension-contract.md](docs/extension-contract.md)
- [docs/platform-adapters.md](docs/platform-adapters.md)
- [docs/full-ucp-parity-plan.md](docs/full-ucp-parity-plan.md)
- [docs/mapping-flow.md](docs/mapping-flow.md)
- [docs/repo-layout.md](docs/repo-layout.md)
- [docs/release-process.md](docs/release-process.md)
- [docs/production-operator-checklist.md](docs/production-operator-checklist.md)
- [docs/storage-adapters.md](docs/storage-adapters.md)
- [docs/security-model.md](docs/security-model.md)
- [docs/shopware-plugin-blueprint.md](docs/shopware-plugin-blueprint.md)
- [docs/qa-dead-code.md](docs/qa-dead-code.md)

## Scope

Current protocol target: UCP `2026-08-25`.

Measured against an external conformance agent rather than self-declared — see
[docs/conformance.md](docs/conformance.md) for how it is run and what CI enforces.

In scope:

- discovery
- catalog
- cart
- checkout
- tokenization
- identity linking
- order read
- outbound order webhooks
- A2A
- embedded transport hooks
- MCP profile metadata when an explicit MCP endpoint is provided by the adopter

> **MCP is metadata-only.** The shared SDK advertises MCP profile metadata but does **not** generate or handle a runtime `/ucp/mcp` endpoint. You must supply one via `transport.endpoints.mcp`. A working MCP runtime is the adopter's responsibility — in Shopware it depends on the 6.7 core Store API MCP endpoint, which is a prerequisite that may not exist yet. Do not expect a live MCP transport from this package alone. See [docs/full-ucp-parity-plan.md](docs/full-ucp-parity-plan.md).

Out of scope in this shared SDK:

- Shopware-specific MCP tools and Store API wiring
- Shopware admin UI and DAL definitions
- full AP2 credential stack
