# Core Package

This package is the framework-free heart of the SDK.

Package name: `ucp-php-sdk/core`

It contains:

- immutable UCP models and enums
- provider, payment handler, and extension contracts
- request context, security, negotiation, validation, and webhook service interfaces
- repository interfaces for SDK infrastructure state
- capability modules that serve each capability from the provider a platform integration implements
- one protocol pack per supported UCP version (`2026-08-25` and `2026-04-08`), with the upstream schemas pinned and compiled for each

## How To Use It

Use this package when you want to build UCP support without taking a dependency on Symfony HTTP wiring.

Install:

```bash
composer require ucp-php-sdk/core:^1.0
```

Recommended integration pattern:

1. Implement the provider interfaces in `Ucp\Sdk\Provider`, such as `CatalogProviderInterface` or `CheckoutProviderInterface`.
2. Return the public `Ucp\Sdk\Domain\*` objects from those providers.
3. Wrap each provider in its capability module from `Ucp\Sdk\Module`. The Symfony bundle does this automatically for every provider service it finds; without the bundle, construct the module yourself.
4. Dispatch operations through `Ucp\Sdk\Kernel\Operation\UcpOperationBus`, either from the Symfony bundle or from your own transport layer.

Example:

```php
$module = new OrderModule($orderProvider);
```

A fully custom capability implements `Ucp\Sdk\Kernel\Operation\CapabilityModuleInterface` directly.

Upgrading from 0.0.x: see [docs/upgrading-to-v1.md](../../docs/upgrading-to-v1.md).

This package must stay shop-agnostic. Do not put Shopware or other platform entity classes here.

Use `ManagedSigningKey`, `PublicSigningKey`, and `ManagedSigningKeyRepositoryInterface` for signing-key lifecycle work.

SDK-local canonical JSON (RFC 8785) is produced by `Ucp\Sdk\Security\JcsCanonicalizer`.

Schema layout notes:

- `resources/schema/pinned/<version>` contains the committed upstream schema snapshot for each servable version, with its original folder layout. Each protocol pack points at its own version's root.
- It is the only schema source in the repository. `resources/schema/compiled/<version>` is generated from it by upstream's `ucp-schema generate-types`, one type per direction and operation, and is what `Ucp\Sdk\Symfony\Validation\OpisSchemaValidator` validates against; `resources/schema/ucp-lock.json` pins the generator and both trees. See [resources/schema/README.md](resources/schema/README.md) for how a release is pinned and compiled.

Internal runtime code under `src/Internal` is covered by the dead-code and coverage QA gates. Public contracts and DTOs are not treated as dead code just because the repo does not instantiate them directly.

For technical structure, stable API notes, and agent examples, see [AGENTS.md](AGENTS.md).
