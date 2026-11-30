# Getting Started

This guide takes you from `composer require` to your first working UCP request. It is
the fastest path for a developer who is new to this SDK.

## What is UCP?

UCP (Unified Commerce Protocol) is an open protocol that lets autonomous agents and
external clients discover and use a merchant's commerce capabilities — catalog, cart,
checkout, tokenization, identity linking, and order read — over a standard contract,
instead of every integration being bespoke. This SDK implements the merchant side of
that protocol in PHP.

- Protocol target in this repo: **`2026-08-25`**
- Specification: <https://ucp.dev/specification/overview/>

You expose your commerce backend by implementing **provider interfaces** (e.g.
`Ucp\Sdk\Provider\CatalogProviderInterface`); the SDK handles discovery, negotiation, request
signing, idempotency, validation, and transport.

Upgrading from 0.0.x? Read [upgrading-to-v1.md](upgrading-to-v1.md) first.

## Requirements

- PHP **8.2+** (both the core and the bundle require `^8.2`)
- For the Symfony path: Symfony **6.4** or **7.x**
- A PDO-compatible database for default storage (SQLite is fine for local development;
  MySQL/PostgreSQL for production)

## Which path should I take?

| You are building... | Use |
|---|---|
| A Symfony application | **Path A — Symfony bundle** (recommended; does the HTTP wiring for you) |
| A non-Symfony app, or embedding the protocol into another framework | **Path B — framework-free core** (you wire transport and storage yourself) |

A runnable reference for Path A lives in
[`examples/bootstrap-symfony-app`](../examples/bootstrap-symfony-app/README.md).

---

## Path A — Symfony bundle

### 1. Install

```bash
composer require ucp-php-sdk/symfony-bundle:^0.0.1
```

This pulls in `ucp-php-sdk/core` automatically.

### 2. Register the bundle

```php
// config/bundles.php
return [
    // ...
    Ucp\Sdk\Symfony\UcpSdkBundle::class => ['all' => true],
];
```

### 3. Configure the SDK

```yaml
# config/packages/ucp_sdk.yaml
ucp_sdk:
    protocol:
        base_uri: '%env(UCP_BASE_URI)%'        # public base URL of this service
    security:
        platform_policy: 'listed'               # listed (only allowed_profile_hosts) | all (any platform with a valid profile)
        allowed_profile_hosts: ['your-host']    # the gate under `listed`, the pre-approved fast lane under `all`
        signature_policy: 'log'                 # off | log | strict (start with log locally)
    storage:
        dsn: 'sqlite:///%kernel.project_dir%/var/ucp_sdk.sqlite'  # or a MySQL/PostgreSQL DSN
        encryption_secret: '%env(UCP_STORAGE_ENCRYPTION_SECRET)%'
```

Defaults you should know (full list in the [README "Runtime Defaults"](../README.md#runtime-defaults)):

- `transport.enabled` defaults to `[rest]`. `a2a`/`embedded` routes return 404 until explicitly enabled.
- `protocol.enabled_capabilities` empty = every registered capability is enabled.
- `protocol.primary_version` defaults to the newest protocol version this release serves and
  only accepts versions it ships schemas for, so a typo fails when the container is built
  rather than on the first validated request.
- `storage.dsn` defaults to in-memory SQLite; set it outside local development.
  `storage.encryption_secret` falls back to `%kernel.secret%` when unset, and the container
  refuses to encrypt storage when both are empty.

### 4. Bootstrap the storage schema (do not skip this)

The default DBAL repositories **do not** create their schema on construction. Run
`bin/console ucp:storage:bootstrap` (or call `SchemaBootstrapper::ensureSchema()`) once during
install/deploy, otherwise the first request fails with "no such table" errors.

```php
use Ucp\Sdk\Symfony\Storage\SchemaBootstrapper;

/** @var SchemaBootstrapper $bootstrapper */
$bootstrapper = $container->get(SchemaBootstrapper::class);
$bootstrapper->ensureSchema();
```

The bootstrap example runs the console command in its
[quickstart](../examples/bootstrap-symfony-app/README.md). In a real app, prefer a
deploy/migration step.

### 5. Implement one provider

Register a service that implements a provider interface from `Ucp\Sdk\Provider`. The bundle
finds it and wires the matching capability module (`CatalogModule` for
`CatalogProviderInterface`), so no tag is needed:

```php
<?php

declare(strict_types=1);

namespace App\Ucp;

use Ucp\Sdk\Domain\Catalog\CatalogLookupQuery;
use Ucp\Sdk\Domain\Catalog\CatalogLookupResult;
use Ucp\Sdk\Domain\Catalog\CatalogSearchQuery;
use Ucp\Sdk\Domain\Catalog\CatalogSearchResult;
use Ucp\Sdk\Domain\Catalog\Product;
use Ucp\Sdk\Domain\Catalog\ProductDetail;
use Ucp\Sdk\Domain\Catalog\ProductQuery;
use Ucp\Sdk\Domain\Catalog\ProductVariant;
use Ucp\Sdk\Domain\Common\Description;
use Ucp\Sdk\Domain\Common\Money;
use Ucp\Sdk\Error\ResourceNotFoundException;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Provider\CatalogProviderInterface;

final readonly class CatalogProvider implements CatalogProviderInterface
{
    public function search(CatalogSearchQuery $query, RequestContext $context): CatalogSearchResult
    {
        // Replace with a real query against your catalog.
        return new CatalogSearchResult([$this->demoProduct()]);
    }

    public function lookup(CatalogLookupQuery $query, RequestContext $context): CatalogLookupResult
    {
        return new CatalogLookupResult(\in_array('prod-1', $query->ids, true) ? [$this->demoProduct()] : []);
    }

    public function product(ProductQuery $query, RequestContext $context): ProductDetail
    {
        if ($query->id !== 'prod-1') {
            throw ResourceNotFoundException::forResource('product', $query->id);
        }

        return new ProductDetail($this->demoProduct());
    }

    private function demoProduct(): Product
    {
        $description = new Description('Demo product.');

        return new Product('prod-1', 'Demo Product', $description, [
            new ProductVariant('sku-1', 'Demo Product', $description, new Money(1999, 'USD')),
        ]);
    }
}
```

`Money` takes minor units. The runnable version of this class is the bootstrap example's
[MinimalCatalogProvider](../examples/bootstrap-symfony-app/src/MinimalCatalogProvider.php).

For more extension points (cart, checkout, checkout extensions, payment handlers, webhook
enrichers, custom capability modules) see [extension-contract.md](extension-contract.md) and
[platform-adapters.md](platform-adapters.md).

### 6. Run it and make your first request

Discovery document (lists the capabilities you registered):

```bash
curl http://127.0.0.1:8080/.well-known/ucp
```

You should see the `dev.ucp.shopping.catalog.search` and `dev.ucp.shopping.catalog.lookup`
capabilities advertised. From there, clients call the REST operations under `/ucp/v1/*`.

To see the whole thing wired end-to-end, run the example app:

```bash
docker compose build php
docker compose run --rm php composer install
php examples/bootstrap-symfony-app/bin/console ucp:storage:bootstrap
php examples/bootstrap-symfony-app/bin/console ucp:signing-keys:generate
UCP_BASE_URI=http://127.0.0.1:8080 php -S 127.0.0.1:8080 -t examples/bootstrap-symfony-app/public examples/bootstrap-symfony-app/public/index.php
curl http://127.0.0.1:8080/.well-known/ucp
```

---

## Path B — framework-free core

Install the core only:

```bash
composer require ucp-php-sdk/core:^0.0.1
```

The core gives you the domain objects, provider interfaces, capability modules, the
`UcpKernel` pipeline (signing, negotiation, idempotency) and the `UcpOperationBus`. It does **not** ship an HTTP
server or storage — you provide those:

1. Implement the provider interfaces in `Ucp\Sdk\Provider\*` (same as Path A step 5) and
   construct the matching modules from `Ucp\Sdk\Module\*` yourself.
2. Implement the storage `Ucp\Sdk\Repository\*Interface` contracts (or port the Symfony
   bundle's DBAL implementations) — see [storage-adapters.md](storage-adapters.md).
3. Wire request handling: hand each HTTP request to `UcpKernel::handle()` as a
   `TransportRequest`, which runs the pipeline (signing, negotiation, idempotency) and
   dispatches to the modules. `UcpOperationBus::execute()` with a `RequestContext` and an
   `OperationCall` runs one operation without that pipeline. The request/response flow is described in
   [concepts-and-flows.md](concepts-and-flows.md).

The Symfony bundle is the reference implementation of this wiring; read its
`UcpSdkExtension` and controllers to see how the pieces connect.

---

## Common pitfalls

For a fuller list with causes and fixes, see [troubleshooting.md](troubleshooting.md).

- **"no such table" on first request** — you skipped `ucp:storage:bootstrap`
  (Path A step 4) or the equivalent repository schema setup (Path B).
- **Signatures rejected** — `security.signature_policy: strict` requires an active signing key.
  Start with `log` locally; generate a key before going live
  (`bin/console ucp:signing-keys:generate` in the bundle).
- **A2A / embedded routes return 404** — those transports are off by default; enable them
  in `transport.enabled`.
- **Remote profile fetch blocked** — add the host to `security.allowed_profile_hosts`, or set `security.platform_policy: all` to accept any platform with a valid profile.

## Where to go next

- [troubleshooting.md](troubleshooting.md) — common failure modes and fixes
- [concepts-and-flows.md](concepts-and-flows.md) — how requests flow through the SDK
- [extension-contract.md](extension-contract.md) — every extension point
- [security-model.md](security-model.md) — signing, nonces, authorization
- [production-operator-checklist.md](production-operator-checklist.md) — before you go live
