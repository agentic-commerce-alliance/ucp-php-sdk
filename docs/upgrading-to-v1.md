# Upgrading From 0.0.x To 1.0.0

This guide maps the public surface of `0.0.10`, the last 0.0.x release, to 1.0.0. It covers
Composer requirements, configuration, service tags and ids, routes, console commands, classes, and
the storage schema.

v1 is a rework rather than a refactor. The 0.0.x executor, capability, and adapter layers are gone.
A single kernel (`Ucp\Sdk\Kernel\UcpKernel`) runs every transport through the same pipeline stages,
and a single bus (`Ucp\Sdk\Kernel\Operation\UcpOperationBus`) dispatches every operation to a capability
module. Host code implements provider interfaces in `Ucp\Sdk\Provider`, and the bundle wires the
matching module whenever a provider service exists.

Package entry points:

- [packages/core/README.md](../packages/core/README.md)
- [packages/symfony-bundle/README.md](../packages/symfony-bundle/README.md)

**Storage needs a manual migration.** The default DBAL tables change their primary keys, and the
encryption key for stored secrets changes. Read [Storage](#storage) before you deploy v1 against an
existing 0.0.x database.

## Upgrade Order

1. Update the Composer requirements (see [Requirements](#requirements)).
2. Port your platform code from `*AdapterInterface` or `*CapabilityInterface` to
   `Ucp\Sdk\Provider\*ProviderInterface` (see [Integration Model](#integration-model)).
3. Rewrite `config/packages/ucp_sdk.*` into the grouped tree (see [Configuration](#configuration)).
4. Replace tags, service ids, and console invocations in deployment scripts.
5. Migrate storage, regenerate signing keys, and set `ucp_sdk.storage.encryption_secret`
   (see [Storage](#storage)).
6. Run `bin/console ucp:profile:validate` and a conformance run against the upgraded merchant.

## Requirements

| Package | 0.0.10 | 1.0.0 |
|---|---|---|
| `ucp-php-sdk/core` | `php: ^8.1` | `php: ^8.1`; the required extensions are unchanged |
| `ucp-php-sdk/symfony-bundle` | `php: ^8.1` | `php: ^8.1`; adds `ext-ctype` and `opis/json-schema: ^2.3` |

## Integration Model

| 0.0.10 | 1.0.0 |
|---|---|
| Implement `Ucp\Sdk\Contract\*CapabilityInterface`, or implement `Ucp\Sdk\Adapter\*AdapterInterface` and wrap it in `AdapterBacked*Capability` | Implement `Ucp\Sdk\Provider\*ProviderInterface`. `RegisterCapabilityModulesPass` registers the matching `Ucp\Sdk\Module\*Module` automatically |
| Tag a capability with `ucp_sdk.capability` | Register the provider as a service. A fully custom module implements `Ucp\Sdk\Kernel\Operation\CapabilityModuleInterface` and is autoconfigured with `ucp_sdk.capability_module` |
| Tag an adapter with `ucp_sdk.adapter.<name>` | No tag. The pass finds the provider by interface |
| `ShoppingOperationExecutor::execute(ShoppingOperationRequest)` from a custom transport | `UcpOperationBus::execute(OperationCall, RequestContext): OperationResult` |

Modules the bundle wires automatically:

| Provider interface | Module |
|---|---|
| `CatalogProviderInterface` | `CatalogModule` |
| `CartProviderInterface` (plus `DiscountProviderInterface` when present) | `CartModule` |
| `DiscountProviderInterface` | `DiscountModule` |
| `CheckoutProviderInterface` | `CheckoutModule`, with every `ucp_sdk.checkout_extension` service |
| `OrderProviderInterface` | `OrderModule` |
| `IdentityLinkingProviderInterface` | `IdentityLinkingModule` |
| `LocationProviderInterface` | `LocationModule` (new) |
| `AskProviderInterface` (new) | `AskModule` (new) |
| `LoyaltyProviderInterface` | `LoyaltyModule` (new) |
| `PermalinkProviderInterface` | `PermalinkModule` (new) |
| `Provider\Extension\CheckoutAp2KeysInterface` | `Ap2MandateModule` (new) |

A platform that applies discount codes in its cart provider, because they change the totals,
registers `DiscountModule` itself instead of a discount provider; see
[platform-adapters.md](platform-adapters.md#discount-codes).

`TokenizationModule` is not wired automatically. Register it yourself with your
`TokenizationProviderInterface` and the capability name. It implements `CapabilityModuleInterface`
and is therefore autoconfigured.

For reference wiring, see [examples/bootstrap-symfony-app](../examples/bootstrap-symfony-app/README.md)
(one catalog provider) and [examples/merchant-symfony-app](../examples/merchant-symfony-app/README.md)
(the full merchant reference).

### Adapter To Provider

| 0.0.10 adapter | 1.0.0 provider | Method changes |
|---|---|---|
| `Adapter\CatalogAdapterInterface` | `Provider\CatalogProviderInterface` | `search`, `lookup`, `getProduct` become `search`, `lookup`, `product` |
| `Adapter\CartAdapterInterface` | `Provider\CartProviderInterface` | `createCart`, `getCart`, `updateCart`, `cancelCart` become `create`, `get(CartReference)`, `update(id, command)`, `cancel(CartReference)` |
| `Adapter\CheckoutAdapterInterface` | `Provider\CheckoutProviderInterface` | `create`, `get`, `update`, `complete(CheckoutCompleteCommand)`, `cancel`. `complete()` throws `Error\ResourceNotFoundException` for an unknown id itself: the SDK reads the stored session before it only when a guard needs it |
| `Adapter\DiscountAdapterInterface` | `Provider\DiscountProviderInterface` | `applyCartDiscount` becomes `apply(Cart, codes, context): Discounts` |
| `Adapter\OrderAdapterInterface` | `Provider\OrderProviderInterface` | `getOrder(): OrderView` becomes `find(): ?Order` |
| `Adapter\IdentityLinkingAdapterInterface` | `Provider\IdentityLinkingProviderInterface` | `getMetadata`, `authorize`, `issueToken` become `authorizationServerMetadata`, `protectedResourceMetadata`, `scopes`, `providers` |
| `Adapter\PaymentAdapterInterface`, `PaymentAwareCheckoutAdapterInterface` | Removed | Payments go through `Provider\PaymentHandlerInterface` (`descriptor`), the optional `Provider\PaymentProcessorInterface` (`supports`, `process`) and `Provider\TokenizationProviderInterface` |

Read the provider interfaces for exact signatures. They return `Ucp\Sdk\Domain\*` objects.

### Extension Hooks

| 0.0.10 | 1.0.0 |
|---|---|
| `Contract\CheckoutRequestValidatorInterface` (tag `ucp_sdk.checkout_request_validator`) | `Provider\Extension\CheckoutExtensionInterface::guard(object $command, ?StoredCheckout $stored, RequestContext $context)` (tag `ucp_sdk.checkout_extension`, autoconfigured). `$stored` is `null` on create and update; on completion, `$stored->wire()` loads the stored session in its `get_checkout` wire form on first use, so call it only when the check needs it |
| `Contract\CheckoutResponseAugmenterInterface` (tag `ucp_sdk.checkout_response_augmenter`) | No one-to-one replacement. `CheckoutExtensionInterface` is the checkout hook; `Kernel\ResponseSealerInterface` (tag `ucp_sdk.response_sealer`) seals responses. Check both against your augmenter before you port it |
| `Contract\OrderWebhookEnricherInterface` (tag `ucp_sdk.order_webhook_enricher`) | `Provider\Extension\OrderWebhookEnricherInterface::extend(Order, UcpProtocolVersion): array` (tag `ucp_sdk.webhook_enricher`, autoconfigured) |
| `Contract\PaymentMandateVerifierInterface` (tag `ucp_sdk.payment_mandate_verifier`) | `Provider\Extension\PaymentMandateVerifierInterface::verify()`, passed to `Ap2MandateModule` |
| `Contract\PaymentHandlerInterface` (tag `ucp_sdk.payment_handler`) | `Provider\PaymentHandlerInterface` (tag `ucp_sdk.payment_handler`, autoconfigured) |
| Embedded page renderer (tag `ucp_sdk.embedded_renderer`) | `Ucp\Sdk\Symfony\Bridge\EmbeddedPageRendererInterface` (tag `ucp_sdk.embedded_renderer`, autoconfigured) |
| none: the renderer checked its own token before reading the resource | `Ucp\Sdk\Symfony\Bridge\EmbeddedPageAuthenticatorInterface` (tag `ucp_sdk.embedded_authenticator`, autoconfigured); `EmbeddedPage::read()` refuses with `403 access_denied` until one accepts the load |
| `Contract\ProfileContributorInterface` (tag `ucp_sdk.profile_contributor`) | Removed, no direct replacement. Replace `Service\ProfileBuilderInterface` to change the profile |
| `Contract\ProfileSigningKeyProviderInterface` (tag `ucp_sdk.profile_signing_key_provider`) | Removed, no direct replacement. Published keys come from `ManagedSigningKeyRepositoryInterface` |
| (none) | `Kernel\Pipeline\PipelineStageInterface` (tag `ucp_sdk.pipeline_stage`) and `Kernel\Operation\TransportBindingInterface` (tag `ucp_sdk.transport_binding`) |

## Configuration

The flat `ucp_sdk` tree is now grouped. It mirrors `Ucp\Sdk\Config\RuntimeConfig` one to one.

| 0.0.10 key | 1.0.0 key |
|---|---|
| `version` | `protocol.primary_version` |
| (none) | `protocol.enabled_versions` (defaults to the primary version only) |
| `base_uri` (default `null`) | `protocol.base_uri` (default `''`; empty derives the base URI from the request) |
| `supported_versions` | `protocol.external_supported_versions` |
| `enabled_capabilities` | `protocol.enabled_capabilities` |
| `signature_policy` | `security.signature_policy` |
| `response_signing.enabled` | `security.response_signing_enabled` |
| `signature_max_lifetime_seconds` | `security.signature_max_lifetime_seconds` |
| `platform_policy` | `security.platform_policy` |
| `allowed_profile_hosts` | `security.allowed_profile_hosts` |
| `allowed_agent_domains` | `security.allowed_agent_domains` |
| `max_request_body_bytes` | `security.max_request_body_bytes` |
| `ap2.enabled` | `security.ap2_enabled`, default `false`. AP2 now needs it set to `true` as well as a `CheckoutAp2KeysInterface` service |
| `transports` | `transport.enabled` |
| `transport_endpoints` | `transport.endpoints` |
| `allowed_embedded_origins` | `transport.allowed_embedded_origins` |
| `profile_fetching_development_mode` | `discovery.development_mode` |
| `negotiation_session_ttl` | Removed together with negotiation-session storage, which nothing read |
| `profile_cache_max_age`, `platform_profile_cache_ttl`, `platform_profile_cache_max_entries` | `discovery.*` with the same names |
| `discovery.max_fetches_per_window`, `discovery.window_seconds`, `discovery.backoff_base_seconds`, `discovery.backoff_max_seconds` | `discovery.budget.*` with the same names |
| `idempotency_required` | `idempotency.required` |
| `idempotency_ttl` | `idempotency.ttl_seconds` |
| `idempotency.max_stored_response_bytes` | unchanged |
| `webhooks.timeout` | `webhooks.timeout_seconds` |
| `webhooks.max_response_body_bytes` | unchanged |
| (none) | `webhooks.max_retries` (default `3`) |
| `signing_keys.auto_generate` | Removed. Keys are never generated on demand; provision them with `ucp:signing-keys:generate` |
| `signing_keys.default_kid` | unchanged as the kid the SDK prefers when it signs responses and webhooks; without an active key of that kid it uses another active key. No longer the default `--kid` of `ucp:signing-keys:generate`, which now generates a kid: pass `--kid <default_kid>`, or set `default_kid` to the kid the command prints |
| `signing_keys.algorithm` | unchanged: the default `--alg` of `ucp:signing-keys:generate` |
| `signing_keys.retire_after` | Deprecated and ignored; setting it triggers a deprecation notice. 0.0.10's generate command set the new key's `retire_at` from it. 1.0.0 keeps a key active until you run `ucp:signing-keys:retire` |
| `signing_keys.retired_key_retention` | `signing_keys.retired_retention` |
| `oauth.authorization_code_ttl` | `oauth.authorization_code_ttl_seconds` |
| (none) | `oauth.issuer` |
| `legacy_routes.catalog_product_get` | Removed together with the route |
| `storage.dsn` (default `sqlite:///%kernel.project_dir%/var/ucp_sdk.sqlite`) | `storage.dsn` (default `sqlite:///:memory:`) |
| (none) | `storage.connection_service`, `storage.encryption_secret` |
| (none) | `tenant_id`, `agent_card.name`, `agent_card.description` |

Two defaults need attention:

- `storage.dsn` now defaults to an in-memory SQLite database, which loses all state between
  processes. Set a persistent DSN, or point `storage.connection_service` at an existing DBAL
  connection.
- `storage.encryption_secret` falls back to `%kernel.secret%` when unset, as 0.0.10 did. An
  empty secret makes the encryptor throw instead of falling back to a built-in value.

Enabling `mcp` in `transport.enabled` still requires `transport.endpoints.mcp`.

## Runtime Configuration And Request Context

| 0.0.10 | 1.0.0 |
|---|---|
| `UcpSdkConfiguration` | `Config\RuntimeConfig`, available as a service |
| `Model\Config\RuntimeConfiguration` | `Config\RuntimeConfig`, built with `RuntimeConfig::builder($baseUri)->withProtocol(...)->withSecurity(...)->...->build()`, or derived from the configured service with `$runtimeConfig->toBuilder()->...->build()`; change single fields of a group with its withers, such as `$runtimeConfig->security->withSignaturePolicy(...)` |
| `RuntimeConfigurationResolverInterface::resolve(HttpRequest): RuntimeConfiguration` | `Service\RuntimeConfigResolverInterface::resolve(HttpRequest): RuntimeConfig` (default `StaticRuntimeConfigResolver`) |
| `HttpRequestContextFactoryInterface`, `DefaultHttpRequestContextFactory` | Removed. The kernel builds `Kernel\RequestContext`. Override the public request URI through `Service\PublicRequestUriResolverInterface::resolve(HttpRequest): string` |
| `Model\RequestContext` | `Kernel\RequestContext` |

## Service Ids

| 0.0.10 | 1.0.0 |
|---|---|
| `ucp_sdk.connection` | `ucp_sdk.storage.connection` |
| (none) | `ucp_sdk.discovery.profile_documents`, `ucp_sdk.discovery.key_documents` |

Interface aliases in v1: `RuntimeConfigResolverInterface` to `StaticRuntimeConfigResolver`,
`PublicRequestUriResolverInterface` to `SymfonyPublicRequestUriResolver`, `SchemaValidatorInterface`
to `OpisSchemaValidator`, and each repository interface to its `DoctrineDbal*` implementation.

## Routes

Import the routes exactly as before:

```php
$routes->import('@UcpSdkBundle/Resources/config/routes.php');
```

The file now loads routes from `DynamicVersionRouteLoader` (type `ucp_sdk`) instead of attribute
controllers. The controllers are `RestFrontController`, `DiscoveryController`, `A2aController`,
`EmbeddedController`, `OAuthController`, and `PermalinkController`.

| Route | Change |
|---|---|
| `GET /ucp/v1/catalog/product/{id}` | Removed. Use `POST /ucp/v1/catalog/product` |
| `GET /ucp/v1/orders` | Removed. Only `GET /ucp/v1/orders/{id}` remains |
| `PATCH` on `/ucp/v1/carts/{id}` and `/ucp/v1/checkout-sessions/{id}` | Removed. Use `PUT` |
| `/ucp/v1/oauth/authorize` | Accepts `GET` and `POST`. `404` without an `IdentityLinkingAuthorizationInterface` service |
| `/ucp/v1/oauth/token` | `404` without an `IdentityLinkingAuthorizationInterface` service. Requires `redirect_uri` and client authentication with a method the metadata advertises; `401 invalid_client` otherwise. `grant_type=refresh_token` only with an `IdentityLinkingRefreshInterface` service and `refresh_token` in `grant_types_supported` |
| `/ucp/v1/oauth/revoke` | New (RFC 7009). `404` without an `IdentityLinkingAuthorizationInterface` service. Same client authentication as the token endpoint; `200` for a revoked or unknown token |
| `/.well-known/oauth-authorization-server` | `404` while identity linking is not registered or not served |
| `/.well-known/oauth-protected-resource` | New. `404` while identity linking is not registered or not served |
| `/ucp/v1/permalink/{items}` | New |
| `/ucp/v1/locations/search`, `/ucp/v1/locations/lookup` | New |
| `/detokenize` | New |
| `/ucp/embedded/{type}/{id}` | `type` is `cart`, `checkout`, or the new `payment-action` |
| `/.well-known/ucp/{version}`, `/ucp/{version}/v1/{path}`, `/ucp/{version}/agent-card.json`, `/ucp/{version}/a2a`, `/ucp/{version}/embedded/{type}/{id}` | New, for each non-primary version in `protocol.enabled_versions` |

## Console Commands

| 0.0.10 | 1.0.0 |
|---|---|
| `ucp:signing-keys:generate --kid --algorithm --retire-after --tenant` | `ucp:signing-keys:generate --kid --alg --tenant`. `--alg` still defaults to `signing_keys.algorithm`. `--kid` defaults to a generated `ucp-<date>-<hex>` id instead of `signing_keys.default_kid`. `--retire-after` is gone |
| `ucp:signing-keys:retire --kid=<kid>` | `ucp:signing-keys:retire <kid> [--grace-seconds] [--tenant]` |
| `ucp:signing-keys:delete --kid=<kid>` | `ucp:signing-keys:delete <kid> [--tenant]` |
| `ucp:signing-keys:list` | adds `--tenant` |
| `ucp:signing-keys:show-public` | adds `--kid` and `--tenant` |
| `ucp:storage:cleanup` | unchanged |
| `ucp:storage:cleanup-signature-nonces --older-than-seconds` | Removed. `ucp:storage:cleanup` purges nonces |
| `ucp:dev:request <operation> --id --base-uri` | `ucp:dev:request <method> <path> [--body] [--header] [--transport] [--spec-version]` |
| (none) | `ucp:storage:bootstrap` |
| (none) | `ucp:profile:validate [--tenant]` |

## Storage

### What changed

Table names are unchanged. Every primary key now starts with `tenant_id` (decision S1 in the
[v1 decisions log](v1-decisions-log.md)):

| Table | 0.0.10 primary key | 1.0.0 primary key |
|---|---|---|
| `ucp_signing_keys` | `(tenant_identifier, kid)` | `(tenant_id, kid)`; `created_at` and `retire_at` become `bigint` |
| `ucp_idempotency` | `(idempotency_key)` | `(tenant_id, agent_profile_hash, operation, idempotency_key)`; adds `created_at` |
| `ucp_oauth_state` | `(code_hash)` | `(tenant_id, code_hash)`; `subject` is `text` instead of `varchar(500)` |
| `ucp_platform_profile_cache` | `(uri)` | `(tenant_id, uri)`; `expires_at` is a non-null `bigint` |
| `ucp_agent_key_directory_cache` | `(uri)` | `(tenant_id, uri)`; adds `etag`; `expires_at` is a non-null `bigint` |
| `ucp_signature_nonces` | `(scope, kid, signature_hash)` | `(tenant_id, scope, kid, signature_hash)`; adds a nullable `expires_at`, and a row without one is purged 600 seconds after its `created_at` |
| `ucp_discovery_windows` | `(window_start)` | `(tenant_id, window_start)` |
| `ucp_discovery_backoff` | `(uri)` | `(tenant_id, uri)` |

`ucp_negotiation_sessions` is gone: 1.0.0 neither creates nor reads it. The bootstrapper never
drops a table, so an existing one stays behind; drop it by hand once you no longer roll back.

`SchemaBootstrapper::ensureSchema()` and `ucp:storage:bootstrap` are additive only. They create
missing tables, add missing columns, and add missing indexes. They never change a primary key and
refuse to run any statement that contains `DROP`
([#260](https://github.com/agentic-commerce-alliance/ucp-php-sdk/issues/260)). Against 0.0.x
tables they therefore stop before any statement: `IncompatibleStorageSchemaException` names every
table whose primary key differs from the table above, and `ucp:storage:bootstrap` exits with
status 1. Migrate first (see [Migration](#migration)).

Stored secrets are also sealed with a new key:

- 0.0.10 encrypted private keys with `DefaultPrivateKeyEncryptor`, derived from `%kernel.secret%`.
- 1.0.0 encrypts private keys, OAuth refresh tokens, and stored idempotent response bodies with
  `DefaultSecretEncryptor`, derived from `ucp_sdk.storage.encryption_secret` (or `%kernel.secret%`
  when it is unset) with a different HKDF context.

v1 cannot decrypt anything 0.0.10 wrote.

### Migration

All default SDK tables hold either cache data, short-lived replay or idempotency state, or secrets
v1 cannot read. The migration therefore recreates them rather than converting rows.

1. Back up the database.
2. Drop or rename every `ucp_*` table listed above.
3. Set `ucp_sdk.storage.encryption_secret` to a real secret, or leave it unset to use
   `%kernel.secret%`.
4. Point the SDK at the database the 0.0.10 install used: set `ucp_sdk.storage.dsn`, or
   `ucp_sdk.storage.connection_service` to the id of an existing DBAL connection. 0.0.10 defaulted
   `storage.dsn` to `sqlite:///%kernel.project_dir%/var/ucp_sdk.sqlite`; 1.0.0 defaults it to
   `sqlite:///:memory:`. An install that relied on the old default and skips this step runs steps 5
   and 6 against a database that is gone when the command exits, and its first webhook fails with
   "No active signing key is stored".
5. Run `bin/console ucp:storage:bootstrap`, or call `SchemaBootstrapper::ensureSchema()` from your
   install or update lifecycle.
6. Generate a signing key with `bin/console ucp:signing-keys:generate`. Pass
   `--kid <signing_keys.default_kid>` to keep the kid your configuration names; without it the
   command generates one. `--alg` defaults to `signing_keys.algorithm`. The new key has a new public
   JWK, so platforms that cached your profile pick it up when their cache expires.

What is lost:

- Signing keys. Platforms that pinned the old `kid` see a new one.
- OAuth authorization codes and refresh tokens. Linked buyers must authorize again.
- Idempotency records. A retry of a request first sent to 0.0.x is treated as a new request.
- Profile caches, negotiation sessions, nonces, and discovery budget state. These rebuild on demand.

If you replaced the repository interfaces with your own storage, apply the same key changes there.
The v1 repository interfaces are tenant-scoped; port your implementations against them.

## Class And Interface Map

The tables below list every class, interface, trait and enum of the 0.0.10 stable surface that
does not exist under the same name in 1.0.0, with its replacement or "Removed". The 0.0.10 stable
surface, as its `AGENTS.md` and public API snapshot record it, is `Ucp\Sdk\Adapter`, `Contract`, `Model`, `Enum`, `Exception`, `Event`, `Repository` and
`Service`, plus the bundle outside `Ucp\Sdk\Symfony\Bridge`, `EventListener` and `Internal`. The
list was derived by comparing the declarations at the `0.0.10` tag with 1.0.0, not picked by hand.
Of those 182 types, the 32 not listed kept their name and namespace; their members may still have
changed. Names are relative to `Ucp\Sdk\`.

A type that moved under the same short name usually changed its members too, so check the
constructor of the replacement. Read the provider interfaces for exact signatures, and
[Adapter To Provider](#adapter-to-provider) for the method changes.

### Adapter

| 0.0.10 | 1.0.0 |
|---|---|
| `Adapter\AdapterBackedCartCapability` | `Module\CartModule` |
| `Adapter\AdapterBackedCatalogCapability` | `Module\CatalogModule` |
| `Adapter\AdapterBackedCheckoutCapability` | `Module\CheckoutModule` |
| `Adapter\AdapterBackedDiscountCapability` | `Module\DiscountModule` |
| `Adapter\AdapterBackedIdentityLinkingCapability` | `Module\IdentityLinkingModule` |
| `Adapter\AdapterBackedOrderCapability` | `Module\OrderModule` |
| `Adapter\AdapterBackedTokenizationCapability` | `Module\TokenizationModule`, registered by hand |
| `Adapter\CartAdapterInterface` | `Provider\CartProviderInterface` |
| `Adapter\CatalogAdapterInterface` | `Provider\CatalogProviderInterface` |
| `Adapter\CheckoutAdapterInterface` | `Provider\CheckoutProviderInterface` |
| `Adapter\DiscountAdapterInterface` | `Provider\DiscountProviderInterface` |
| `Adapter\IdentityLinkingAdapterInterface` | `Provider\IdentityLinkingProviderInterface` |
| `Adapter\OrderAdapterInterface` | `Provider\OrderProviderInterface` |
| `Adapter\PaymentAdapterInterface` | Removed. Payments go through `Provider\PaymentHandlerInterface`, `Provider\PaymentProcessorInterface` and `Provider\TokenizationProviderInterface` |
| `Adapter\PaymentAwareCheckoutAdapterInterface` | Removed, as `PaymentAdapterInterface` |

### Contract

| 0.0.10 | 1.0.0 |
|---|---|
| `Contract\CapabilityInterface` | `Kernel\Operation\CapabilityModuleInterface` |
| `Contract\CartCapabilityInterface` | `Provider\CartProviderInterface`; the bundle wires `Module\CartModule` |
| `Contract\CatalogCapabilityInterface` | `Provider\CatalogProviderInterface`; the bundle wires `Module\CatalogModule` |
| `Contract\CheckoutCapabilityInterface` | `Provider\CheckoutProviderInterface`; the bundle wires `Module\CheckoutModule` |
| `Contract\CheckoutRequestValidatorInterface` | `Provider\Extension\CheckoutExtensionInterface::guard()` (see [Extension Hooks](#extension-hooks)) |
| `Contract\CheckoutResponseAugmenterInterface` | No one-to-one replacement: `Provider\Extension\CheckoutExtensionInterface` or `Kernel\ResponseSealerInterface` (see [Extension Hooks](#extension-hooks)) |
| `Contract\DiscountCapabilityInterface` | `Provider\DiscountProviderInterface`; the bundle wires `Module\DiscountModule` |
| `Contract\IdentityLinkingCapabilityInterface` | `Provider\IdentityLinkingProviderInterface`; the bundle wires `Module\IdentityLinkingModule` |
| `Contract\OrderCapabilityInterface` | `Provider\OrderProviderInterface`; the bundle wires `Module\OrderModule` |
| `Contract\OrderWebhookEnricherInterface` | `Provider\Extension\OrderWebhookEnricherInterface` |
| `Contract\PaymentAwareCheckoutCapabilityInterface` | Removed. Payments go through `Provider\PaymentHandlerInterface` and `Provider\PaymentProcessorInterface` |
| `Contract\PaymentHandlerInterface` | `Provider\PaymentHandlerInterface` |
| `Contract\PaymentMandateVerifierInterface` | `Provider\Extension\PaymentMandateVerifierInterface` |
| `Contract\ProfileContributorInterface` | Removed. Replace `Service\ProfileBuilderInterface` to change the profile |
| `Contract\ProfileSigningKeyProviderInterface` | Removed. Published keys come from `Repository\ManagedSigningKeyRepositoryInterface` |
| `Contract\TokenizationCapabilityInterface` | `Provider\TokenizationProviderInterface` with `Module\TokenizationModule`, registered by hand |

### Enum

| 0.0.10 | 1.0.0 |
|---|---|
| `Enum\AdjustmentStatus` | `Enum\OrderAdjustmentStatus` |
| `Enum\CheckoutStatus` | `Domain\Checkout\CheckoutStatus` |

### Event

| 0.0.10 | 1.0.0 |
|---|---|
| `Event\CheckoutRequestReceivedEvent` | Removed |
| `Event\CheckoutResponsePreparedEvent` | Removed |
| `Event\OrderWebhookDispatchEvent` | `Event\OrderWebhookDispatchedEvent` |
| `Event\PaymentMandateVerificationEvent` | Removed |
| `Event\ProfileBuiltEvent` | Removed |

### Exception

| 0.0.10 | 1.0.0 |
|---|---|
| `Exception\AgentProfileException` | `Error\UcpProtocolException` with `ProtocolErrorCode::ProfileUnreachable`, `ProfileMalformed`, or `ServiceUnavailable` when the discovery budget is spent |
| `Exception\ConfigurationException` | Removed. Invalid configuration throws `\InvalidArgumentException` when the config object is built |
| `Exception\IdempotencyConflictException` | `Error\UcpProtocolException` with `ProtocolErrorCode::IdempotencyConflict`, thrown by `Kernel\Pipeline\IdempotencyStage` |
| `Exception\NegotiationException` | `Error\UcpProtocolException` with `ProtocolErrorCode::VersionUnsupported` or `ProtocolErrorCode::CapabilitiesIncompatible` |
| `Exception\OAuthException` | `Error\BearerChallengeException` (`identityRequired()`, `insufficientScope()`) for a missing or insufficient buyer token |
| `Exception\ResourceNotFoundException` | `Error\ResourceNotFoundException` |
| `Exception\SignatureException` | `Security\Exception\SecurityException` and its subclasses. It does not extend `Error\UcpProtocolException` |
| `Exception\UcpException` | `Error\UcpProtocolException`, which carries an `Error\ProtocolErrorCode`. Security failures throw `Security\Exception\SecurityException`, which does not extend it |
| `Exception\UnsupportedCapabilityException` | `Error\UcpProtocolException` with `ProtocolErrorCode::EndpointNotFound`, which the kernel throws for an operation no module serves |
| `Exception\ValidationException` | `Error\UcpProtocolException` with `ProtocolErrorCode::InvalidRequest`; a refusal the buyer can act on is an `Error\BusinessOutcomeException` |

### Model

| 0.0.10 | 1.0.0 |
|---|---|
| `Model\Cart\Cart` | `Domain\Cart\Cart` |
| `Model\Cart\CartCreateRequest` | `Domain\Cart\CartCreateCommand`. `$discountCodes` is `null` when the request carried no `discounts.codes`, which keeps the cart's codes, and `[]` when it cleared them |
| `Model\Cart\CartUpdateRequest` | `Domain\Cart\CartUpdateCommand`, with the same `$discountCodes` meaning |
| `Model\Catalog\CatalogLookupRequest` | `Domain\Catalog\CatalogLookupQuery` |
| `Model\Catalog\CatalogLookupResponse` | `Domain\Catalog\CatalogLookupResult` |
| `Model\Catalog\CatalogProductRequest` | `Domain\Catalog\ProductQuery` |
| `Model\Catalog\CatalogProductResponse` | `Domain\Catalog\ProductDetail` |
| `Model\Catalog\CatalogSearchRequest` | `Domain\Catalog\CatalogSearchQuery` |
| `Model\Catalog\CatalogSearchResponse` | `Domain\Catalog\CatalogSearchResult` |
| `Model\Catalog\Product` | `Domain\Catalog\Product` |
| `Model\Checkout\BuyerConsent` | `Domain\Common\BuyerConsent` |
| `Model\Checkout\Checkout` | `Domain\Checkout\Checkout`. Discounts go in `Checkout::$discounts` (`Domain\Cart\Discounts`, as on the cart); `Checkout` throws `\InvalidArgumentException` for a `discounts` member in `$extensions` |
| `Model\Checkout\CheckoutCompleteRequest` | `Domain\Checkout\CheckoutCompleteCommand` |
| `Model\Checkout\CheckoutCreateRequest` | `Domain\Checkout\CheckoutCreateCommand`. `$discountCodes` carries `discounts.codes` with the cart's `null` and `[]` meaning; `discounts` is no longer in `$extensions` |
| `Model\Checkout\CheckoutUpdateRequest` | `Domain\Checkout\CheckoutUpdateCommand`, with the same `$discountCodes` meaning |
| `Model\Checkout\ConsentPurpose` | `Domain\Common\ConsentPurpose` |
| `Model\Checkout\DiscountCode` | Removed. Codes are `Domain\Cart\Discounts::$codes` |
| `Model\Checkout\FulfillmentSelection` | Removed. Fulfillment travels in `Checkout::$extensions` under its wire name |
| `Model\Checkout\OrderConfirmation` | `Domain\Checkout\OrderConfirmation` |
| `Model\Checkout\PaymentInstrument` | `Domain\Checkout\PaymentInstrument` |
| `Model\Common\Buyer` | `Domain\Common\Buyer` |
| `Model\Common\LineItem` | `Domain\Common\LineItem` |
| `Model\Common\Link` | `Domain\Common\Link` |
| `Model\Common\Measure` | `Domain\Common\Measure` |
| `Model\Common\Media` | `Domain\Common\Media` |
| `Model\Common\Message` | `Domain\Common\Message` |
| `Model\Common\MonetaryAmount` | `Domain\Common\Money` (`$amount` in minor units and `$currency`) |
| `Model\Common\Money` | `Domain\Common\Total`: one totals entry (`$type`, signed `$amount` in minor units, `$displayText`). `Domain\Common\Money` is the price type that replaces `MonetaryAmount` |
| `Model\Common\Signals` | `Domain\Common\Signals` |
| `Model\Common\UcpErrorDescriptor` | `Error\ProtocolErrorCatalog::resolve()`, which returns an `Error\ProtocolError`; per code, `Error\ProtocolErrorDescriptor` |
| `Model\Common\Unit` | `Domain\Common\Unit` |
| `Model\Common\UnitPrice` | `Domain\Common\UnitPrice` |
| `Model\Config\DiscoveryBudget` | `Config\DiscoveryBudget` |
| `Model\Config\RuntimeConfiguration` | `Config\RuntimeConfig` (see [Runtime Configuration And Request Context](#runtime-configuration-and-request-context)) |
| `Model\Http\HttpRequest` | `Domain\Http\HttpRequest` |
| `Model\Http\HttpResponse` | `Domain\Http\HttpResponse` |
| `Model\Http\HttpResponseChunkInterface` | Removed with `Service\HttpClientInterface` |
| `Model\Http\HttpResponseInterface` | Removed with `Service\HttpClientInterface`. `Service\DiscoveryHttpClientInterface` returns a `Service\DiscoveryHttpResponse` |
| `Model\IdempotencyRecord` | `Repository\Record\IdempotencyRecord` |
| `Model\Identity\OAuthAuthorizationRequest` | `Domain\Capability\OAuthAuthorizationRequest` |
| `Model\Identity\OAuthMetadata` | `Domain\Capability\OAuthServerMetadata` |
| `Model\Identity\OAuthTokenRequest` | Removed. `Symfony\Controller\OAuthController` reads the token request and passes `Domain\Capability\OAuthGrant` to `Provider\IdentityLinkingAuthorizationInterface::issueTokens()` or `Domain\Capability\OAuthRefreshRequest` to `Provider\IdentityLinkingRefreshInterface::refreshTokens()` |
| `Model\Identity\OAuthTokenResponse` | `Domain\Capability\OAuthTokenResponse` |
| `Model\Negotiation\NegotiatedCapabilities` | `Domain\Negotiation\NegotiationResult` |
| `Model\Negotiation\NegotiationSession` | Removed. Nothing read a stored session |
| `Model\OAuthState` | `Repository\Record\OAuthStateRecord` |
| `Model\Order\Adjustment` | `Domain\Order\OrderAdjustment` |
| `Model\Order\AdjustmentLineItem` | `Domain\Order\OrderLineQuantity` |
| `Model\Order\OrderView` | `Domain\Order\Order` |
| `Model\Profile\CachedPlatformProfile` | `Repository\Record\CachedDocument` |
| `Model\Profile\CapabilityDescriptor` | Removed. A module names its capability ids in `Kernel\Operation\CapabilityModuleInterface::capabilities()`; a published capability is a `Domain\Profile\ProfileEntity` |
| `Model\Profile\CapabilityRequirements` | `Domain\Negotiation\VersionRequirements` |
| `Model\Profile\PaymentHandlerDescriptor` | `Domain\Checkout\PaymentHandlerDescriptor` |
| `Model\Profile\PlatformProfile` | `Domain\Profile\PlatformProfile` |
| `Model\Profile\ProfileBuildInput` | Removed. `Service\ProfileBuilderInterface::build()` takes the `Config\RuntimeConfig` |
| `Model\Profile\ServiceEndpoint` | Removed. A published service is a `Domain\Profile\ProfileEntity`; endpoints come from `transport.endpoints` |
| `Model\Profile\VersionRange` | `Domain\Negotiation\VersionConstraint` |
| `Model\Protocol\UcpEnvelope` | Removed. The protocol pack writes the `ucp` envelope into `Kernel\Operation\OperationResult::$body` |
| `Model\Protocol\UcpOperationPayload` | Removed. Modules return `Domain` objects, which the protocol pack encodes |
| `Model\Protocol\UcpOperationResponse` | `Kernel\Operation\OperationResult` |
| `Model\RequestContext` | `Kernel\RequestContext` |
| `Model\Security\AgentKeyDirectory` | `Domain\Security\AgentKeyDirectory` |
| `Model\Security\ManagedSigningKey` | `Domain\Security\ManagedSigningKey` |
| `Model\Security\MerchantAuthorizationVerificationResult` | `Domain\Security\MandateVerificationResult` |
| `Model\Security\PublicSigningKey` | `Domain\Security\PublicSigningKey` |
| `Model\Security\SignatureVerificationResult` | `Domain\Security\SignatureVerificationResult` |
| `Model\Webhook\OrderWebhookPayload` | Removed. `Service\OrderWebhookPublisherInterface::publish()` takes the `Domain\Order\Order` |
| `Model\Webhook\WebhookDispatchResult` | `Domain\Webhook\WebhookDispatchResult` |

### Repository

| 0.0.10 | 1.0.0 |
|---|---|
| `Repository\NegotiationSessionRepositoryInterface` | Removed with negotiation-session storage |
| `Repository\RevalidatingPlatformProfileCacheRepositoryInterface` | `Repository\PlatformProfileCacheRepositoryInterface`, whose `Repository\Record\CachedDocument` carries the `etag` |
| `Repository\TenantAwareManagedSigningKeyRepositoryInterface` | `Repository\ManagedSigningKeyRepositoryInterface`, whose methods take the tenant id |

### Service

| 0.0.10 | 1.0.0 |
|---|---|
| `Service\CapabilityRegistryInterface` | Removed. Capabilities come from the registered modules; `Kernel\Operation\OperationRegistry` holds their operations |
| `Service\DeterministicJsonInterface` | `Security\JcsCanonicalizer` |
| `Service\HttpClientInterface` | `Service\DiscoveryHttpClientInterface` for profile and key fetches, `Service\WebhookTransportInterface` for webhook delivery |
| `Service\HttpRequestContextFactoryInterface` | Removed. The kernel builds `Kernel\RequestContext`; override the public request URI with `Service\PublicRequestUriResolverInterface` |
| `Service\IdempotencyServiceInterface` | `Kernel\Pipeline\IdempotencyStage`, storing through `Repository\IdempotencyRepositoryInterface` |
| `Service\MerchantAuthorizationServiceInterface` | Removed. AP2 runs through `Module\Ap2MandateModule` and `Security\SdJwtMandateVerifier` |
| `Service\PaymentHandlerRegistryInterface` | Removed. Register each `Provider\PaymentHandlerInterface` as a service (tag `ucp_sdk.payment_handler`, autoconfigured) |
| `Service\PolicyAwareAgentProfileFetcherInterface` | `Service\AgentProfileFetcherInterface`, whose `fetch()` takes the `Config\RuntimeConfig` |
| `Service\ProtocolValidatorInterface` | Removed. The bus validates through `Service\SchemaValidatorInterface` |
| `Service\RequestScopedAgentProfileFetcherInterface` | `Service\AgentProfileFetcherInterface` |
| `Service\RequestSignatureServiceInterface` | `Security\SignatureVerificationService` with `Security\Rfc9421RequestVerifier`; signing with `Security\Rfc9421RequestSigner` |
| `Service\ResponseSignatureServiceInterface` | `Security\Rfc9421ResponseSigner` |
| `Service\RuntimeConfigurationResolverInterface` | `Service\RuntimeConfigResolverInterface` |
| `Service\SignatureReplayGuardInterface` | `Repository\SignatureNonceRepositoryInterface::consume()` |

### Symfony bundle

| 0.0.10 | 1.0.0 |
|---|---|
| `Symfony\Command\DeleteSigningKeyCommand` | `Symfony\Command\SigningKeyDeleteCommand` |
| `Symfony\Command\GenerateSigningKeyCommand` | `Symfony\Command\SigningKeyGenerateCommand` |
| `Symfony\Command\InteractsWithSigningKeyTenant` | Removed |
| `Symfony\Command\ListSigningKeysCommand` | `Symfony\Command\SigningKeyListCommand` |
| `Symfony\Command\PurgeSignatureNoncesCommand` | Removed. `Symfony\Command\StorageCleanupCommand` purges nonces |
| `Symfony\Command\RetireSigningKeyCommand` | `Symfony\Command\SigningKeyRetireCommand` |
| `Symfony\Command\ShowPublicSigningKeysCommand` | `Symfony\Command\SigningKeyShowPublicCommand` |
| `Symfony\Controller\CartController` | `Symfony\Controller\RestFrontController`, which serves every REST operation |
| `Symfony\Controller\CatalogController` | `Symfony\Controller\RestFrontController` |
| `Symfony\Controller\CheckoutController` | `Symfony\Controller\RestFrontController` |
| `Symfony\Controller\OrderController` | `Symfony\Controller\RestFrontController` |
| `Symfony\Controller\ProfileController` | `Symfony\Controller\DiscoveryController` |
| `Symfony\Controller\TokenizationController` | `Symfony\Controller\RestFrontController` |
| `Symfony\Operation\ShoppingOperationExecutor` | `Kernel\Operation\UcpOperationBus` |
| `Symfony\Operation\ShoppingOperationRequest` | `Kernel\Operation\OperationCall` |
| `Symfony\Operation\ShoppingOperationToolSchemas` | `Kernel\Operation\ToolDescriptorGenerator` |
| `Symfony\UcpSdkConfiguration` | `Config\RuntimeConfig` |

### Classes That Were Internal In 0.0.10

0.0.10 marked `Ucp\Sdk\Internal`, `Ucp\Sdk\Symfony\Bridge`, `Ucp\Sdk\Symfony\EventListener` and
`Ucp\Sdk\Symfony\Internal` internal. For code that referenced their classes anyway:

| 0.0.10 | 1.0.0 |
|---|---|
| `Internal\Configuration\StaticRuntimeConfigurationResolver` | `Symfony\Bridge\StaticRuntimeConfigResolver`, the default `Service\RuntimeConfigResolverInterface` |
| `Internal\Service\DefaultHttpRequestContextFactory` | Removed (see [Runtime Configuration And Request Context](#runtime-configuration-and-request-context)) |
| `Internal\Security\DefaultJsonCanonicalization` | `Security\JcsCanonicalizer` |
| `Internal\Security\ContentDigestService`, `DefaultSigningKeyManager`, `EcPublicKeyPem`, `EcdsaSignatureCodec`, `Ed25519KeyCodec`, `HttpMessageSigner`, `JwkThumbprint`, `SignatureComponentResolver`, `SpecialUseAddress` | Same names in `Ucp\Sdk\Security` |
| `Internal\Service\UrlSafetyValidator`, `ValidatedProfileUri` | Same names in `Ucp\Sdk\Security` |
| `Internal\Validation\GeneratedSchemaValidator`, `SchemaDirectoryLocator` | `Symfony\Validation\OpisSchemaValidator`, behind `Service\SchemaValidatorInterface` |
| `Symfony\Bridge\HttpPayloadMapper` | The protocol packs' wire codecs in `Protocol\Version\*`, used by `Kernel\Operation\RestTransportBinding` |
| `Symfony\Bridge\DoctrineDbal\*`, `Symfony\Bridge\DefaultStorage\*` | `Symfony\Storage\*`, for example `Symfony\Storage\SchemaBootstrapper` |
| `Symfony\Bridge\DefaultStorage\DefaultPrivateKeyEncryptor` | `Symfony\Storage\DefaultSecretEncryptor` |
| `Symfony\Bridge\SymfonyEventDispatcher` | `Symfony\Bridge\SymfonyEventDispatcherBridge` |
| `Symfony\Bridge\SymfonyHttpClient` | `Symfony\Bridge\SymfonyDiscoveryHttpClient` and `Symfony\Bridge\SymfonyWebhookTransport` |
| `Symfony\Bridge\UcpResponseFactory` | Removed |
| `Symfony\EventListener\*` | Removed. Their work moved into kernel pipeline stages |
| `Symfony\Internal\OriginMatcher` | `Symfony\Bridge\OriginMatcher` |

For an MCP endpoint built on the kernel, see
[ReferenceMcpController](../examples/merchant-symfony-app/src/Controller/ReferenceMcpController.php).
