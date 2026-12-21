<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Unit\Domain\Security;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Ucp\Sdk\Domain\Security\AgentKeyDirectory;
use Ucp\Sdk\Domain\Security\PublicSigningKey;
use Ucp\Sdk\Security\Exception\InvalidKeyMaterialException;

#[CoversClass(AgentKeyDirectory::class)]
final class AgentKeyDirectoryTest extends TestCase
{
    private const P256 = [
        'kty' => 'EC',
        'crv' => 'P-256',
        'x' => 'MKBCTNIcKUSDii11ySs3526iDZ8AiTo7Tu6KPAqv7D4',
        'y' => '4Etl6SRW2YiLUrN5vfvVHuhp7x8PxltmWWlbbM4IFyM',
        'kid' => 'good',
    ];

    public function testSupportedKeysAreKeptAndUnsupportedOnesAreRemembered(): void
    {
        $directory = AgentKeyDirectory::fromArray('https://agent.example/keys', ['keys' => [
            self::P256,
            ['kty' => 'RSA', 'crv' => 'x', 'kid' => 'legacy-rsa'],
            ['kty' => 'RSA'],
            ['kty' => 'RSA', 'kid' => ''],
            'not-an-entry',
        ]]);

        self::assertSame('https://agent.example/keys', $directory->uri);
        self::assertCount(1, $directory->keys);
        self::assertSame('good', $directory->keys[0]->kid);
        self::assertSame(['legacy-rsa'], $directory->unsupportedKeyIds);
    }

    public function testDocumentWithoutAKeysListYieldsAnEmptyDirectory(): void
    {
        $directory = AgentKeyDirectory::fromArray('https://agent.example/keys', ['keys' => 'nope']);

        self::assertSame([], $directory->keys);
        self::assertSame([], $directory->unsupportedKeyIds);
    }

    public function testPrivateMaterialInAPublishedSetFailsTheWholeDocument(): void
    {
        $this->expectException(InvalidKeyMaterialException::class);
        $this->expectExceptionMessage('A published key must not carry the private member "d".');

        AgentKeyDirectory::fromArray('https://agent.example/keys', ['keys' => [self::P256 + ['d' => 'x']]]);
    }

    public function testDirectoryRendersItsKeysAsAJwks(): void
    {
        $key = PublicSigningKey::fromJwk(self::P256);

        $directory = new AgentKeyDirectory('https://agent.example/keys', [$key]);

        self::assertSame(['keys' => [$key->toJwk()]], $directory->toArray());
        self::assertSame(['keys' => []], (new AgentKeyDirectory('https://agent.example/keys'))->toArray());
    }
}
