<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Tests\Integration\Storage;

use PHPUnit\Framework\Attributes\Test;
use Ucp\Sdk\Repository\Record\OAuthStateRecord;
use Ucp\Sdk\Repository\Record\SigningKeyRecord;
use Ucp\Sdk\Repository\Record\SigningKeyStatus;
use Ucp\Sdk\Symfony\Storage\DoctrineDbalOAuthStateRepository;
use Ucp\Sdk\Symfony\Storage\DoctrineDbalSigningKeyRepository;
use Ucp\Sdk\Symfony\Storage\Row;
use Ucp\Sdk\Symfony\Storage\SecretEncryptionException;

final class DoctrineDbalKeyAndOAuthRepositoryTest extends StorageTestCase
{
    private DoctrineDbalSigningKeyRepository $keys;

    private DoctrineDbalOAuthStateRepository $oauth;

    protected function setUp(): void
    {
        parent::setUp();
        $this->keys = new DoctrineDbalSigningKeyRepository($this->connection, $this->encryptor);
        $this->oauth = new DoctrineDbalOAuthStateRepository($this->connection, $this->encryptor, $this->clock, 600);
    }

    #[Test]
    public function aSigningKeyRoundTripsAndItsPrivateKeyIsEncryptedAtRest(): void
    {
        $this->keys->save(new SigningKeyRecord('kid-1', 'PUBLIC', 'PRIVATE-PEM', 'ES256', 'EC', 'sig', SigningKeyStatus::Active, 'P-256', 100));

        $found = $this->keys->find('kid-1');

        self::assertNotNull($found);
        self::assertSame('PRIVATE-PEM', $found->privateKeyPem);
        self::assertSame('PUBLIC', $found->publicKeyPem);
        self::assertSame('P-256', $found->curve);
        self::assertSame(100, $found->createdAt);
        self::assertStringNotContainsString('PRIVATE-PEM', Row::toString($this->connection->fetchOne('SELECT private_key_pem FROM ucp_signing_keys')));
    }

    #[Test]
    public function savingAKeyAgainReplacesIt(): void
    {
        $this->keys->save(new SigningKeyRecord('kid-1', 'PUB', 'PRIV', 'ES256'));
        $this->keys->save(new SigningKeyRecord('kid-1', 'PUB2', 'PRIV2', 'ES256', status: SigningKeyStatus::Retired, retireAt: 50));

        $found = $this->keys->find('kid-1');
        self::assertSame('PRIV2', $found?->privateKeyPem);
        self::assertSame(SigningKeyStatus::Retired, $found->status);
        self::assertSame(50, $found->retireAt);
        self::assertCount(1, $this->keys->all());
    }

    #[Test]
    public function keysAreIsolatedPerTenantAndOnlyPublishedOnesAreActive(): void
    {
        $this->keys->save(new SigningKeyRecord('a', 'P', 'S', 'ES256'));
        $this->keys->save(new SigningKeyRecord('b', 'P', 'S', 'ES256', status: SigningKeyStatus::Retiring));
        $this->keys->save(new SigningKeyRecord('c', 'P', 'S', 'ES256', status: SigningKeyStatus::Retired));
        $this->keys->save(new SigningKeyRecord('a', 'P', 'S-T', 'ES256'), 'tenant-a');

        self::assertCount(3, $this->keys->all());
        self::assertEqualsCanonicalizing(['a', 'b'], array_map(static fn (SigningKeyRecord $k): string => $k->kid, $this->keys->active()));
        self::assertSame('S-T', $this->keys->find('a', 'tenant-a')?->privateKeyPem);
        self::assertSame('S', $this->keys->find('a')?->privateKeyPem);
        self::assertNull($this->keys->find('b', 'tenant-a'));
    }

    #[Test]
    public function aKeyMovedToAnotherKidCannotBeDecrypted(): void
    {
        $this->keys->save(new SigningKeyRecord('a', 'P', 'SECRET-A', 'ES256'));
        $this->keys->save(new SigningKeyRecord('b', 'P', 'SECRET-B', 'ES256'));
        $this->connection->executeStatement('UPDATE ucp_signing_keys SET private_key_pem = (SELECT private_key_pem FROM ucp_signing_keys WHERE kid = :a) WHERE kid = :b', ['a' => 'a', 'b' => 'b']);

        $this->expectException(SecretEncryptionException::class);

        $this->keys->find('b');
    }

    #[Test]
    public function deletingReportsWhetherAKeyExisted(): void
    {
        $this->keys->save(new SigningKeyRecord('a', 'P', 'S', 'ES256'));

        self::assertFalse($this->keys->delete('a', 'tenant-a'));
        self::assertTrue($this->keys->delete('a'));
        self::assertFalse($this->keys->delete('a'));
    }

    #[Test]
    public function onlyKeysRetiredBeforeTheCutoffArePurged(): void
    {
        $this->keys->save(new SigningKeyRecord('old', 'P', 'S', 'ES256', status: SigningKeyStatus::Retired, retireAt: 100));
        $this->keys->save(new SigningKeyRecord('new', 'P', 'S', 'ES256', status: SigningKeyStatus::Retired, retireAt: 300));
        $this->keys->save(new SigningKeyRecord('live', 'P', 'S', 'ES256'));

        $this->keys->purgeRetired(200);

        self::assertEqualsCanonicalizing(['new', 'live'], array_map(static fn (SigningKeyRecord $k): string => $k->kid, $this->keys->all()));
    }

    #[Test]
    public function anAuthorizationCodeCanBeConsumedExactlyOnce(): void
    {
        $this->oauth->save(new OAuthStateRecord('code-1', 'client', 'subject', 'refresh-secret', $this->now + 100));

        $first = $this->oauth->consume('code-1');
        $second = $this->oauth->consume('code-1');

        self::assertSame('client', $first?->clientId);
        self::assertSame('subject', $first->subject);
        self::assertSame('refresh-secret', $first->refreshToken);
        self::assertSame($this->now + 100, $first->expiresAt);
        self::assertNull($second);
    }

    #[Test]
    public function theCodeAndTheRefreshTokenAreNotStoredInPlainText(): void
    {
        $this->oauth->save(new OAuthStateRecord('code-1', 'client', 'subject', 'refresh-secret'));

        $row = $this->connection->fetchAssociative('SELECT * FROM ucp_oauth_state');

        self::assertIsArray($row);
        self::assertStringNotContainsString('code-1', implode('|', array_map(static fn (mixed $value): string => is_scalar($value) ? (string) $value : '', $row)));
        self::assertStringNotContainsString('refresh-secret', implode('|', array_map(static fn (mixed $value): string => is_scalar($value) ? (string) $value : '', $row)));
    }

    #[Test]
    public function aCodeWithoutAnExpiryGetsTheConfiguredTtl(): void
    {
        $this->oauth->save(new OAuthStateRecord('code-1', 'client', 'subject'));

        $this->now += 600;
        self::assertNotNull($this->oauth->consume('code-1'));

        $this->oauth->save(new OAuthStateRecord('code-2', 'client', 'subject'));
        $this->now += 601;
        self::assertNull($this->oauth->consume('code-2'));
    }

    #[Test]
    public function aCodeIsOnlyValidForItsOwnTenant(): void
    {
        $this->oauth->save(new OAuthStateRecord('code-1', 'client', 'subject', null, $this->now + 10), 'tenant-a');

        self::assertNull($this->oauth->consume('code-1'));
        self::assertNull($this->oauth->consume('code-1', 'tenant-b'));
        self::assertNotNull($this->oauth->consume('code-1', 'tenant-a'));
    }

    #[Test]
    public function purgingDropsExpiredAndLongConsumedCodes(): void
    {
        $this->oauth->save(new OAuthStateRecord('expired', 'c', 's', null, $this->now - 10));
        $this->oauth->save(new OAuthStateRecord('consumed', 'c', 's', null, $this->now + 1000));
        $this->oauth->consume('consumed');
        $this->oauth->save(new OAuthStateRecord('live', 'c', 's', null, $this->now + 1000));

        $this->oauth->purgeExpired($this->now + 1);

        self::assertSame(1, $this->rowCount('ucp_oauth_state'));
        self::assertNotNull($this->oauth->consume('live'));
    }
}
