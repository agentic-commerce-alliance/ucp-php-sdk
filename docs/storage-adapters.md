# Storage Adapters

The Symfony bundle ships a default storage adapter based on Doctrine DBAL.

## What It Stores

- managed signing keys
- idempotency records
- OAuth state
- platform-profile cache (with each entry's freshness and `ETag`, so the fetcher can revalidate with `If-None-Match`)
- agent signing-key directory cache
- discovery budget windows and per-URL backoff
- negotiation sessions
- signature replay nonces

Sensitive default-storage records are protected:

- managed private keys are encrypted at rest
- OAuth refresh tokens are encrypted at rest
- stored idempotent response bodies are encrypted at rest

Encrypted values in the default DBAL storage adapter fail closed. If an encrypted
refresh token, managed private key, or idempotent response body cannot be decoded
with the current `storage.encryption_secret` and encryption context, the repository raises
the decrypt error instead of treating the stored value as plaintext.

The default encryptor (`DefaultSecretEncryptor`) derives its key from
`storage.encryption_secret`. Changing `storage.encryption_secret` without re-encrypting existing SDK storage rows makes those
encrypted rows unreadable. Rotate that secret only with an explicit migration
plan, or purge short-lived SDK state such as OAuth state and idempotency rows
where losing replay or cache state is acceptable.

## What It Does Not Store

The default storage adapter is not the commerce-platform model.

It should not own:

- product data
- cart state
- order state
- customer state
- sales-channel configuration

Those concerns belong to the host platform or plugin.

## Replacement Pattern

Replace repository interfaces, not bundle controllers.

Examples:

- `ManagedSigningKeyRepositoryInterface`
- `PlatformProfileCacheRepositoryInterface`
- `SignatureNonceRepositoryInterface`

The merchant example app shows this boundary by keeping SDK state in SQLite while merchant state stays in JSON files.

## Schema Lifecycle

`SchemaBootstrapper` is public API. Its contract covers *when* it may be called as well as how:
it must stay idempotent and additive, because adopters run it on every upgrade against storage
that already holds data. A change that is safe on an empty schema and not on a populated one
breaks installations rather than requests.


The default DBAL repositories expect their tables to exist before they are used.
They do not install or migrate the schema from request-time repository
constructors.

If you use the default DBAL storage adapter, run `bin/console ucp:storage:bootstrap`, or the
schema bootstrapper during your app install, update, deployment, or startup lifecycle:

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

`ensureSchema()` compares the current SDK-owned DBAL schema with the desired SDK
schema and applies the necessary changes. Tables outside the SDK schema are left
untouched. It never drops anything or changes a primary key, so tables created by 0.0.x need
the manual migration in [upgrading-to-v1.md](upgrading-to-v1.md#storage).

Before it runs any statement, `ensureSchema()` compares the primary key of every existing SDK
table with the one the SDK needs (column order and case do not matter). A table with another
primary key, or none, makes it throw `Ucp\Sdk\Symfony\Storage\IncompatibleStorageSchemaException`,
naming each such table with its live and its expected key; nothing has changed then.
`ucp:storage:bootstrap` prints the same message and exits with status 1. Every 0.0.x table fails
this check, so a skipped migration fails the deployment instead of the first request that relies
on the new key.

Key columns that receive a value a platform chose (the signature's key URI, kid and nonce in
`ucp_signature_nonces`, the operation and resource id in `ucp_idempotency`, the profile and key
directory URIs in the caches and in `ucp_discovery_backoff`) store it unchanged when it fits the
column and as `sha256:` plus its hex SHA-256 digest when it does not. A replacement repository
whose storage has length limits needs the same rule.

## Retention And Cleanup

The default storage adapter keeps TTL-based records for:

- OAuth authorization codes
- idempotency rows
- negotiation sessions
- platform-profile cache rows
- signature replay nonces

Use `ucp:storage:cleanup` to purge expired rows and old retired signing keys in one run.

For Shopware plugins, prefer plugin-owned tables or DAL-backed replacements
where SDK state needs to live with other Shopware-managed data. Keep
sales-channel UCP configuration in the plugin, not in the shared SDK storage
adapter.
