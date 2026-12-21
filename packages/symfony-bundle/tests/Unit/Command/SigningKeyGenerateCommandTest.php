<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Tests\Unit\Command;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Config\SigningKeyConfig;
use Ucp\Sdk\Enum\SignatureAlgorithm;
use Ucp\Sdk\Repository\ManagedSigningKeyRepositoryInterface;
use Ucp\Sdk\Repository\Record\SigningKeyRecord;
use Ucp\Sdk\Security\DefaultSigningKeyManager;
use Ucp\Sdk\Service\SystemClock;
use Ucp\Sdk\Symfony\Command\SigningKeyGenerateCommand;

#[CoversClass(SigningKeyGenerateCommand::class)]
final class SigningKeyGenerateCommandTest extends TestCase
{
    private ManagedSigningKeyRepositoryInterface&MockObject $repository;

    private ?SigningKeyRecord $saved = null;

    protected function setUp(): void
    {
        $this->repository = $this->createMock(ManagedSigningKeyRepositoryInterface::class);
        $this->repository->method('save')->willReturnCallback(function (SigningKeyRecord $record): void {
            $this->saved = $record;
        });
    }

    #[Test]
    public function itGeneratesAnEs256KeyWithoutAConfiguredAlgorithm(): void
    {
        $tester = new CommandTester(new SigningKeyGenerateCommand(new DefaultSigningKeyManager(), $this->repository));

        self::assertSame(Command::SUCCESS, $tester->execute(['--kid' => 'k-1']));
        self::assertSame('ES256', $this->saved?->algorithm);
    }

    #[Test]
    public function itDefaultsToTheConfiguredAlgorithm(): void
    {
        $config = RuntimeConfig::builder('https://shop.example')
            ->withSigningKeys(new SigningKeyConfig(algorithm: SignatureAlgorithm::Es384))
            ->build();
        $tester = new CommandTester(new SigningKeyGenerateCommand(new DefaultSigningKeyManager(), $this->repository, new SystemClock(), $config));

        self::assertSame(Command::SUCCESS, $tester->execute(['--kid' => 'k-1']));
        self::assertSame('ES384', $this->saved?->algorithm);
        self::assertSame('P-384', $this->saved->curve);
        self::assertStringContainsString('Generated signing key k-1 (ES384)', $tester->getDisplay());
    }

    #[Test]
    public function theAlgOptionOverridesTheConfiguredAlgorithm(): void
    {
        $config = RuntimeConfig::builder('https://shop.example')
            ->withSigningKeys(new SigningKeyConfig(algorithm: SignatureAlgorithm::Es384))
            ->build();
        $tester = new CommandTester(new SigningKeyGenerateCommand(new DefaultSigningKeyManager(), $this->repository, new SystemClock(), $config));

        self::assertSame(Command::SUCCESS, $tester->execute(['--kid' => 'k-1', '--alg' => 'Ed25519']));
        self::assertSame('EdDSA', $this->saved?->algorithm);
    }

    #[Test]
    public function itGeneratesAKidInsteadOfUsingTheConfiguredDefaultKid(): void
    {
        $config = RuntimeConfig::builder('https://shop.example')
            ->withSigningKeys(new SigningKeyConfig(defaultKid: 'shop-1'))
            ->build();
        $tester = new CommandTester(new SigningKeyGenerateCommand(new DefaultSigningKeyManager(), $this->repository, new SystemClock(), $config));

        self::assertSame(Command::SUCCESS, $tester->execute([]));
        self::assertMatchesRegularExpression('/^ucp-\d{8}-[0-9a-f]{8}$/', (string) $this->saved?->kid);
    }
}
