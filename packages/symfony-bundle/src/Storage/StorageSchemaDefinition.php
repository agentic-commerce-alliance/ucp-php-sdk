<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Storage;

use Doctrine\DBAL\Schema\Schema;
use Doctrine\DBAL\Schema\SchemaConfig;
use Doctrine\DBAL\Schema\Table;

/**
 * The complete SDK storage contract, in one place so a migration has one source of truth.
 *
 * Every table carries `tenant_id` as the first part of its primary key (the empty string stands
 * for "no tenant"). Key columns are sized so that the widest composite key stays below the 3072
 * byte InnoDB limit at four bytes per character: the idempotency key is the widest at
 * (128 + 128 + 128 + 255) characters.
 *
 * @internal
 */
final class StorageSchemaDefinition
{
    /**
     * @param list<string> $namespaces
     */
    public function createSchema(SchemaConfig $schemaConfig, array $namespaces = []): Schema
    {
        $schema = new Schema([], [], $schemaConfig, $namespaces);

        $this->defineSigningKeys($schema);
        $this->defineIdempotency($schema);
        $this->defineOauthState($schema);
        $this->definePlatformProfileCache($schema);
        $this->defineAgentKeyDirectoryCache($schema);
        $this->defineNegotiationSessions($schema);
        $this->defineSignatureNonces($schema);
        $this->defineDiscoveryWindows($schema);
        $this->defineDiscoveryBackoff($schema);

        return $schema;
    }

    /**
     * Names of the tables this definition owns, lower-cased and unqualified like introspection
     * returns them, so the bootstrapper can reflect only these and leave every other table alone.
     *
     * @return list<string>
     */
    public function tableNames(): array
    {
        $names = [];
        foreach ($this->createSchema(new SchemaConfig())->getTables() as $table) {
            $names[] = strtolower($table->getName());
        }

        return $names;
    }

    private function defineSigningKeys(Schema $schema): void
    {
        $table = $schema->createTable('ucp_signing_keys');
        $this->tenant($table);
        $table->addColumn('kid', 'string', ['length' => 191]);
        $table->addColumn('public_key_pem', 'text');
        $table->addColumn('private_key_pem', 'text');
        $table->addColumn('algorithm', 'string', ['length' => 64]);
        $table->addColumn('key_type', 'string', ['length' => 32, 'default' => 'EC']);
        $table->addColumn('key_use', 'string', ['length' => 32, 'default' => 'sig']);
        $table->addColumn('status', 'string', ['length' => 16, 'default' => 'active']);
        $table->addColumn('curve', 'string', ['length' => 32, 'notnull' => false]);
        $table->addColumn('created_at', 'bigint', ['notnull' => false]);
        $table->addColumn('retire_at', 'bigint', ['notnull' => false]);
        $table->setPrimaryKey(['tenant_id', 'kid']);
        $table->addIndex(['status', 'retire_at'], 'idx_ucp_signing_keys_status_retire_at');
    }

    private function defineIdempotency(Schema $schema): void
    {
        $table = $schema->createTable('ucp_idempotency');
        $this->tenant($table);
        $table->addColumn('agent_profile_hash', 'string', ['length' => 128]);
        $table->addColumn('operation', 'string', ['length' => 128]);
        $table->addColumn('idempotency_key', 'string', ['length' => 255]);
        $table->addColumn('fingerprint', 'string', ['length' => 255]);
        $table->addColumn('status', 'string', ['length' => 16]);
        $table->addColumn('status_code', 'integer', ['notnull' => false]);
        $table->addColumn('response_body', 'text', ['notnull' => false]);
        $table->addColumn('replayable', 'smallint', ['default' => 1]);
        $table->addColumn('created_at', 'bigint', ['default' => 0]);
        $table->addColumn('expires_at', 'bigint');
        $table->setPrimaryKey(['tenant_id', 'agent_profile_hash', 'operation', 'idempotency_key']);
        $table->addIndex(['expires_at'], 'idx_ucp_idempotency_expires_at');
    }

    private function defineOauthState(Schema $schema): void
    {
        $table = $schema->createTable('ucp_oauth_state');
        $this->tenant($table);
        $table->addColumn('code_hash', 'string', ['length' => 191]);
        $table->addColumn('client_id', 'string', ['length' => 500]);
        $table->addColumn('subject', 'string', ['length' => 500]);
        $table->addColumn('refresh_token', 'text', ['notnull' => false]);
        $table->addColumn('expires_at', 'bigint');
        $table->addColumn('consumed_at', 'bigint', ['notnull' => false]);
        $table->addColumn('created_at', 'bigint');
        $table->setPrimaryKey(['tenant_id', 'code_hash']);
        $table->addIndex(['expires_at'], 'idx_ucp_oauth_state_expires_at');
    }

    private function definePlatformProfileCache(Schema $schema): void
    {
        $table = $schema->createTable('ucp_platform_profile_cache');
        $this->cachedDocument($table);
        $table->addIndex(['expires_at'], 'idx_ucp_platform_profile_cache_expires_at');
    }

    private function defineAgentKeyDirectoryCache(Schema $schema): void
    {
        $table = $schema->createTable('ucp_agent_key_directory_cache');
        $this->cachedDocument($table);
        $table->addIndex(['expires_at'], 'idx_ucp_agent_key_directory_cache_expires_at');
    }

    private function defineNegotiationSessions(Schema $schema): void
    {
        $table = $schema->createTable('ucp_negotiation_sessions');
        $this->tenant($table);
        $table->addColumn('id', 'string', ['length' => 191]);
        $table->addColumn('platform_profile_uri', 'string', ['length' => 500]);
        $table->addColumn('protocol_version', 'string', ['length' => 64]);
        $table->addColumn('active_capabilities', 'text');
        $table->addColumn('payment_handler_ids', 'text', ['notnull' => false]);
        $table->addColumn('last_used_at', 'bigint', ['notnull' => false]);
        $table->addColumn('expires_at', 'bigint', ['notnull' => false]);
        $table->setPrimaryKey(['tenant_id', 'id']);
        $table->addIndex(['tenant_id', 'platform_profile_uri'], 'idx_ucp_negotiation_sessions_profile_uri');
        $table->addIndex(['expires_at'], 'idx_ucp_negotiation_sessions_expires_at');
    }

    private function defineSignatureNonces(Schema $schema): void
    {
        $table = $schema->createTable('ucp_signature_nonces');
        $this->tenant($table);
        $table->addColumn('scope', 'string', ['length' => 128]);
        $table->addColumn('kid', 'string', ['length' => 128]);
        $table->addColumn('signature_hash', 'string', ['length' => 128]);
        $table->addColumn('created_at', 'bigint');
        $table->addColumn('expires_at', 'bigint', ['notnull' => false]);
        $table->setPrimaryKey(['tenant_id', 'scope', 'kid', 'signature_hash']);
        $table->addIndex(['created_at'], 'idx_ucp_signature_nonces_created_at');
        $table->addIndex(['expires_at'], 'idx_ucp_signature_nonces_expires_at');
    }

    private function defineDiscoveryWindows(Schema $schema): void
    {
        $table = $schema->createTable('ucp_discovery_windows');
        $this->tenant($table);
        $table->addColumn('window_start', 'bigint');
        $table->addColumn('fetches', 'integer', ['default' => 0]);
        $table->setPrimaryKey(['tenant_id', 'window_start']);
    }

    private function defineDiscoveryBackoff(Schema $schema): void
    {
        $table = $schema->createTable('ucp_discovery_backoff');
        $this->tenant($table);
        $table->addColumn('uri', 'string', ['length' => 500]);
        $table->addColumn('failures', 'integer', ['default' => 0]);
        $table->addColumn('retry_after', 'bigint');
        $table->setPrimaryKey(['tenant_id', 'uri']);
        $table->addIndex(['retry_after'], 'idx_ucp_discovery_backoff_retry_after');
    }

    private function tenant(Table $table): void
    {
        $table->addColumn('tenant_id', 'string', ['length' => TenantKey::MAX_LENGTH, 'default' => '']);
    }

    private function cachedDocument(Table $table): void
    {
        $this->tenant($table);
        $table->addColumn('uri', 'string', ['length' => 500]);
        $table->addColumn('payload', 'text');
        $table->addColumn('expires_at', 'bigint');
        $table->addColumn('etag', 'string', ['length' => 255, 'notnull' => false]);
        $table->setPrimaryKey(['tenant_id', 'uri']);
    }
}
