<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Tests\Unit\DependencyInjection;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Ucp\Sdk\Symfony\DependencyInjection\UcpSdkExtension;
use Ucp\Sdk\Symfony\Storage\DefaultSecretEncryptor;
use Ucp\Sdk\Symfony\Storage\SecretEncryptionException;
use Ucp\Sdk\Symfony\Storage\SecretEncryptorInterface;

#[CoversClass(UcpSdkExtension::class)]
final class UcpSdkExtensionStorageSecretTest extends TestCase
{
    #[Test]
    public function withoutAnEncryptionSecretTheKernelSecretEncryptsStorage(): void
    {
        $encryptor = $this->encryptor(kernelSecret: 'installation-secret', config: []);

        $cipherText = $encryptor->encrypt('private-key', 'signing-key');

        self::assertSame('private-key', (new DefaultSecretEncryptor('installation-secret'))->decrypt($cipherText, 'signing-key'));
    }

    #[Test]
    public function aConfiguredEncryptionSecretWinsOverTheKernelSecret(): void
    {
        $encryptor = $this->encryptor(kernelSecret: 'installation-secret', config: ['storage' => ['encryption_secret' => 'storage-secret']]);

        $cipherText = $encryptor->encrypt('private-key', 'signing-key');

        self::assertSame('private-key', (new DefaultSecretEncryptor('storage-secret'))->decrypt($cipherText, 'signing-key'));
    }

    #[Test]
    public function anEmptyKernelSecretRefusesToEncryptInsteadOfUsingAPublicDefault(): void
    {
        $this->expectException(SecretEncryptionException::class);

        $this->encryptor(kernelSecret: '', config: []);
    }

    /**
     * @param array<string, mixed> $config
     */
    private function encryptor(string $kernelSecret, array $config): SecretEncryptorInterface
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.secret', $kernelSecret);
        $container->setParameter('kernel.debug', false);
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.project_dir', sys_get_temp_dir());
        $container->setParameter('kernel.cache_dir', sys_get_temp_dir());
        (new UcpSdkExtension())->load([$config], $container);
        $container->getAlias(SecretEncryptorInterface::class)->setPublic(true);
        $container->compile();

        $encryptor = $container->get(SecretEncryptorInterface::class);
        self::assertInstanceOf(SecretEncryptorInterface::class, $encryptor);

        return $encryptor;
    }
}
