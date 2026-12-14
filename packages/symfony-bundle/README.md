# Symfony Bundle

This package exposes the core SDK through Symfony services and HTTP endpoints.

Package name: `ucp-php-sdk/symfony-bundle`

It contains:

- bundle registration and configuration
- routes and controllers for discovery, the REST front controller, OAuth, permalinks, A2A, and embedded surfaces
- automatic wiring of a capability module for every `Ucp\Sdk\Provider\*ProviderInterface` service the host registers
- JSON Schema validation (`OpisSchemaValidator`) against the per-operation schemas compiled from the pinned UCP releases with upstream's `ucp-schema generate-types`
- default storage adapters based on Doctrine DBAL
- signing key and storage cleanup console commands

## How To Use It

Use this package when the host app is Symfony and you want the SDK wired into HTTP endpoints quickly.

Install:

```bash
composer require ucp-php-sdk/symfony-bundle:^1.0
```

The default bundle stack gives you:

- runtime config resolution (`RuntimeConfigResolverInterface`, default `StaticRuntimeConfigResolver`)
- request signature verification and replay protection
- profile building and discovery signing keys
- idempotency handling
- cached remote platform-profile fetches

Basic bundle config:

```php
$container->extension('ucp_sdk', [
    'protocol' => [
        'base_uri' => 'https://merchant.example',
        'enabled_capabilities' => [
            'dev.ucp.shopping.catalog.search',
            'dev.ucp.shopping.catalog.lookup',
            'dev.ucp.shopping.cart',
        ],
    ],
    'security' => [
        'allowed_profile_hosts' => ['merchant.example'],
        'allowed_agent_domains' => ['merchant.example'],
        'signature_policy' => 'log',
    ],
    'discovery' => [
        'development_mode' => false,
    ],
    'transport' => [
        'enabled' => ['rest', 'a2a', 'embedded'],
        'endpoints' => [
            'a2a' => 'https://merchant.example/ucp/a2a',
            'embedded' => 'https://merchant.example/ucp/embedded',
        ],
    ],
    'storage' => [
        'dsn' => 'sqlite:///%kernel.project_dir%/var/ucp_sdk.sqlite',
        'encryption_secret' => '%env(UCP_STORAGE_ENCRYPTION_SECRET)%',
    ],
]);
```

Valid `security.signature_policy` values are `off`, `log`, and `strict`.
Valid `transport.enabled` values are `rest`, `mcp`, `a2a`, and `embedded`; REST is the default.
`protocol.enabled_capabilities` is an allowlist of capability names; the default empty list keeps every registered capability enabled.
When `mcp` is enabled, `transport.endpoints.mcp` is required because the shared SDK advertises MCP metadata only and does not provide a default `/ucp/mcp` runtime endpoint.
`transport.version_endpoints` overrides an endpoint for one protocol version, keyed by version and then transport (`'2026-04-08' => ['mcp' => 'https://merchant.example/ucp/2026-04-08/mcp']`); that version's profile advertises it, and every other version keeps `transport.endpoints`.
`security.platform_policy` decides which agent platforms may interact. The default `listed` refuses every platform whose profile host is not in `security.allowed_profile_hosts`, and an empty list refuses every remote platform. `all` is what the UCP specification describes as the default: any platform with a discoverable profile may interact without prior registration, and `security.allowed_profile_hosts` becomes the registry of pre-approved platforms, which are served without going through discovery. The fetch-safety rules (HTTPS only, no redirects, no loopback, link-local, private or metadata addresses) apply in both modes.
Under `all`, discovery of unknown platforms is bounded by `discovery.budget`: at most `max_fetches_per_window` profile fetches per `window_seconds` across all origins, and a profile URL whose fetch failed is backed off for `backoff_base_seconds`, doubled per consecutive failure up to `backoff_max_seconds`. A rate-limited fetch answers `503` with `Retry-After`; a stale cached copy is served instead when there is one. Listed platforms are never counted. The profile cache itself is bounded by `discovery.platform_profile_cache_max_entries`, default 1000; over the limit, the entries that expired or expire first are dropped.
Set `discovery.development_mode` to `true` only for localhost/plain-HTTP development.
`storage.dsn` defaults to `sqlite:///:memory:`, which keeps no state between processes; set a persistent DSN or `storage.connection_service` in every deployed environment. `storage.encryption_secret` falls back to `%kernel.secret%` when unset, and an empty secret makes the encryptor throw rather than encrypt with a guessable key. Rotating whichever secret is in use makes stored private keys, refresh tokens and idempotent responses unreadable.

Upgrading from 0.0.x: see [docs/upgrading-to-v1.md](../../docs/upgrading-to-v1.md).

## Storage Schema

The default DBAL repositories do not install or migrate tables automatically.
If you use the bundled DBAL storage adapter, run `bin/console ucp:storage:bootstrap`
or call the schema bootstrapper from your install, update, deployment, or startup
lifecycle before handling UCP traffic:

```php
use Ucp\Sdk\Symfony\Storage\SchemaBootstrapper;

final class InstallUcpStorage
{
    public function __construct(private readonly SchemaBootstrapper $bootstrapper)
    {
    }

    public function __invoke(): void
    {
        $this->bootstrapper->ensureSchema();
    }
}
```

`SchemaBootstrapper::ensureSchema()` is idempotent and updates only SDK-owned
tables. It leaves unrelated application tables untouched. It is additive only: it never
changes a primary key and refuses any statement containing `DROP`, so 0.0.x tables need the
manual migration described in [docs/upgrading-to-v1.md](../../docs/upgrading-to-v1.md#storage).

Replace the default storage adapter by binding repository interfaces to your own services.

The default DBAL-backed repositories are only storage adapters for SDK state. They are not the required integration model for Shopware or any other platform.

The bundle runtime classes are part of the dead-code QA scope. Coverage and internal reference checks focus on bridge code, storage, commands, controllers, and the realistic merchant example instead of the exported SDK contracts.

For service tags, config shape, and replacement rules, see [AGENTS.md](AGENTS.md).
