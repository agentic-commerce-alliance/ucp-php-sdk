# Symfony Bundle Agent Guide

This package is the Symfony transport and default storage layer for the SDK.

## Main Responsibilities

- load bundle configuration and build the container's `RuntimeConfig` (`RuntimeConfigFactory`)
- alias the core service interfaces to their default implementations
- autoconfigure extension interfaces as tagged services
- register a capability module for every provider service (`RegisterCapabilityModulesPass`)
- mount routes for every shipped protocol version (`Routing\DynamicVersionRouteLoader`); whether a
  version is served is decided per request from the resolved `RuntimeConfig`
- bridge Symfony requests and responses to the core kernel (`Bridge\SymfonyHttpBridge`, a service
  that takes the absolute URI from `Bridge\RequestUriExtractorInterface`)
- validate against the compiled schemas in `packages/core/resources/schema/compiled/<version>`
  (`Validation\OpisSchemaValidator`, which reads `index.json` and throws for a schema reference
  with no compiled entry)
- provide default DBAL storage for SDK state and the console commands

## Tagged Extension Points

Autoconfigured by `UcpSdkExtension`:

- `Ucp\Sdk\Kernel\Operation\CapabilityModuleInterface` -> `ucp_sdk.capability_module`
- `Ucp\Sdk\Provider\Extension\CheckoutExtensionInterface` -> `ucp_sdk.checkout_extension`
- `Ucp\Sdk\Kernel\ResponseSealerInterface` -> `ucp_sdk.response_sealer`
- `Ucp\Sdk\Kernel\Pipeline\PipelineStageInterface` -> `ucp_sdk.pipeline_stage`
- `Ucp\Sdk\Kernel\Operation\TransportBindingInterface` -> `ucp_sdk.transport_binding`
- `Ucp\Sdk\Provider\PaymentHandlerInterface` -> `ucp_sdk.payment_handler`
- `Ucp\Sdk\Provider\Extension\OrderWebhookEnricherInterface` -> `ucp_sdk.webhook_enricher`
- `Ucp\Sdk\Symfony\Bridge\EmbeddedPageRendererInterface` -> `ucp_sdk.embedded_renderer`
- `Ucp\Sdk\Symfony\Bridge\EmbeddedPageAuthenticatorInterface` -> `ucp_sdk.embedded_authenticator`

Provider services (`Ucp\Sdk\Provider\*ProviderInterface` and
`Provider\Extension\CheckoutAp2KeysInterface`) need no tag: `RegisterCapabilityModulesPass`
finds them by interface and registers the matching module. `TokenizationModule` is not
registered automatically.

## Public Service Aliases

Each of these interface ids is an alias a host can replace with its own service:

- `RuntimeConfigResolverInterface` -> `StaticRuntimeConfigResolver`
- `PublicRequestUriResolverInterface` -> `SymfonyPublicRequestUriResolver`
- `Bridge\RequestUriExtractorInterface` -> `Bridge\RawRequestUriExtractor`: the absolute URI
  `SymfonyHttpBridge` puts on `HttpRequest`; replace it when the host rewrites the request path
- `SigningKeyManagerInterface` -> `DefaultSigningKeyManager`
- `SchemaValidatorInterface` -> `OpisSchemaValidator`
- `CapabilityNegotiatorInterface`, `ProfileBuilderInterface`, `AgentProfileFetcherInterface`,
  `AgentKeyDirectoryFetcherInterface`, `OrderWebhookPublisherInterface`
- `ClockInterface`, `EventDispatcherInterface`, `DiagnosticLoggerInterface`,
  `DiscoveryHttpClientInterface`, `WebhookTransportInterface`, `SecretEncryptorInterface`
- every repository interface in `Ucp\Sdk\Repository` -> its `DoctrineDbal*Repository`

## Config Shape

Groups under `ucp_sdk` (see `DependencyInjection/Configuration.php`):

- `tenant_id`
- `protocol`: `base_uri`, `primary_version`, `enabled_versions`, `enabled_capabilities`,
  `external_supported_versions`, `fulfillment_on_catalog`
- `security`: `signature_policy`, `response_signing_enabled`, `signature_max_lifetime_seconds`,
  `platform_policy`, `allowed_profile_hosts`, `allowed_agent_domains`, `max_request_body_bytes`,
  `ap2_enabled`
- `transport`: `enabled`, `endpoints`, `version_endpoints`, `allowed_embedded_origins`,
  `embedded_frame_ancestors`, `embedded_delegations`
- `discovery`: `profile_cache_max_age`, `platform_profile_cache_ttl`,
  `platform_profile_cache_max_entries`, `development_mode`, `budget.*`
- `idempotency`: `required`, `ttl_seconds`, `max_stored_response_bytes`
- `webhooks`: `timeout_seconds`, `max_response_body_bytes`, `max_retries`
- `signing_keys`: `default_kid`, `algorithm` (the default `--alg` of `ucp:signing-keys:generate`), `retired_retention`, and the deprecated, ignored `retire_after`
- `oauth`: `authorization_code_ttl_seconds`, `issuer`
- `storage`: `dsn`, `connection_service`, `encryption_secret`
- `agent_card`: `name`, `description`

`security.signature_policy` takes the `SignaturePolicy` values (`strict`, `log`, `off`).
`transport.enabled` takes the `Transport` values (`rest`, `mcp`, `a2a`, `embedded`).
`security.ap2_enabled` defaults to `false`. AP2 is advertised and active only when it is `true`
and a `CheckoutAp2KeysInterface` service exists. Signing keys are never generated on demand;
provision them with `ucp:signing-keys:generate`.

## Transport Runtime Rules

- Keep REST, A2A, embedded, and MCP routing generic and configuration-driven.
- A2A and embedded requests must be rejected when the transport is not enabled in
  runtime configuration.
- `EmbeddedController` answers a non-allowlisted `Origin` with `403`, always sends a
  `frame-ancestors` CSP (from `transport.embedded_frame_ancestors`, else the allowed embedded
  origins), and never sends `X-Frame-Options`. A refusal made before a runtime configuration
  exists (transport disabled, version not served) has no ancestors to name and sends
  `frame-ancestors 'none'`. Every embedded response also
  sends `Cache-Control: no-store, private`, `Referrer-Policy: no-referrer` and
  `X-Robots-Tag: noindex, nofollow`.
- `EmbeddedPage::read()` fails closed: it refuses with `403 access_denied` until an
  `EmbeddedPageAuthenticatorInterface` service accepts the page load. Do not add a default
  authenticator that accepts everything; the token format is the host's.
- `EmbeddedPage::hostParameters()` is where a renderer or authenticator reads `ec_version`, `ec_auth`,
  `ec_delegate` and `ec_color_scheme` (checkout) or the `ep_*` set (cart, delegate `ep_cart_delegate`).
  Do not re-read those names from `$page->request` in the SDK or the examples.
- Generic MCP profile metadata may live here. The bundle serves no MCP endpoint;
  platform-specific MCP proxies, tools, and platform API wiring belong in downstream
  integrations.
- MCP tool arguments follow the UCP MCP binding: `meta`, `id` where needed, and
  the body as an object named after the resource (`checkout`, `cart`, ...), not
  JSON-string payload arguments. See the root `AGENTS.md`.

## Storage Boundary

`src/Storage` is the default Symfony storage adapter for SDK state:

- signing keys
- idempotency records
- OAuth state
- platform-profile and agent-key-directory caches
- signature replay nonces
- discovery fetch budgets

Every row is scoped by the tenant id. `SchemaBootstrapper` (and `ucp:storage:bootstrap`)
creates missing tables, columns and indexes and never drops or alters anything.

Do not describe this layer as the platform model. Downstream integrations can
replace storage pieces when the default DBAL adapter is not enough.

Example repository replacement:

```php
$services->set(ManagedSigningKeyRepositoryInterface::class, PlatformSigningKeyRepository::class);
```

## Commands

- `ucp:signing-keys:generate`
- `ucp:signing-keys:list`
- `ucp:signing-keys:show-public`
- `ucp:signing-keys:retire`
- `ucp:signing-keys:delete`
- `ucp:storage:bootstrap`
- `ucp:storage:cleanup`
- `ucp:profile:validate`
- `ucp:dev:request`

## QA Boundary

- `Bridge`, `Command`, and `Controller` runtime code are inside the dead-code scan scope.
- `DependencyInjection` and `UcpSdkBundle.php` are treated as config glue and are excluded from
  the bundle runtime coverage band (`tools/report-internal-coverage.php`).
- Keep bundle runtime code referenced through real service wiring, not through artificial
  test-only entrypoints.
- Mark classes that are not extension points `@internal`, as `Bridge`, `Storage`,
  `Validation` and `DependencyInjection` already do for their helpers.

## Do Not Do This

- Do not add Shopware entity mapping here.
- Do not add Shopware-specific MCP runtime code here. Generic transport controllers and
  metadata are allowed when they stay platform-neutral and respect bundle configuration.
- Do not put wire mapping here; it belongs in the core protocol packs.
- Do not require consumers to subclass controllers to customize commerce behavior.

## Related Docs

- [../../docs/storage-adapters.md](../../docs/storage-adapters.md)
- [../../docs/mapping-flow.md](../../docs/mapping-flow.md)
- [../../docs/shopware-plugin-blueprint.md](../../docs/shopware-plugin-blueprint.md)
- [../../docs/qa-dead-code.md](../../docs/qa-dead-code.md)
