<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Tests\Unit\Command;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Tester\CommandTester;
use Ucp\Sdk\Enum\SignatureAlgorithm;
use Ucp\Sdk\Repository\ManagedSigningKeyRepositoryInterface;
use Ucp\Sdk\Repository\Record\SigningKeyRecord;
use Ucp\Sdk\Security\DefaultSigningKeyManager;
use Ucp\Sdk\Symfony\Command\SigningKeyShowPublicCommand;

#[CoversClass(SigningKeyShowPublicCommand::class)]
final class SigningKeyShowPublicCommandTest extends TestCase
{
    private DefaultSigningKeyManager $keyManager;

    private ManagedSigningKeyRepositoryInterface&MockObject $repository;

    private CommandTester $tester;

    protected function setUp(): void
    {
        $this->keyManager = new DefaultSigningKeyManager();
        $this->repository = $this->createMock(ManagedSigningKeyRepositoryInterface::class);
        $this->tester = new CommandTester(new SigningKeyShowPublicCommand($this->repository, $this->keyManager));
    }

    #[Test]
    public function itPrintsOneKeyAsAJwkForTheGivenTenant(): void
    {
        $this->repository->expects(self::once())->method('find')->with('k-1', 'tenant-1')->willReturn($this->record('k-1', SignatureAlgorithm::Es256->value));

        self::assertSame(Command::SUCCESS, $this->tester->execute(['--kid' => ' k-1 ', '--tenant' => ' tenant-1 ']));

        $jwk = json_decode($this->tester->getDisplay(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($jwk);
        self::assertSame('k-1', $jwk['kid']);
        self::assertSame('ES256', $jwk['alg']);
        self::assertArrayNotHasKey('d', $jwk);
    }

    #[Test]
    public function itFailsForAnUnknownKid(): void
    {
        $this->repository->method('find')->willReturn(null);

        self::assertSame(Command::FAILURE, $this->tester->execute(['--kid' => 'missing']));
        self::assertStringContainsString('Signing key "missing" was not found.', $this->tester->getDisplay());
    }

    #[Test]
    public function itFailsForAKeyWithAnUnsupportedAlgorithm(): void
    {
        $this->repository->method('find')->willReturn($this->record('k-rsa', 'RS256'));

        self::assertSame(Command::FAILURE, $this->tester->execute(['--kid' => 'k-rsa']));
        self::assertStringContainsString('Signing key "k-rsa" uses unsupported algorithm "RS256".', $this->tester->getDisplay());
    }

    #[Test]
    public function itPrintsTheActiveKeysAsAJwksAndSkipsUnsupportedAlgorithms(): void
    {
        $this->repository->expects(self::never())->method('find');
        $this->repository->expects(self::once())->method('active')->with(null)->willReturn([
            $this->record('k-es', SignatureAlgorithm::Es256->value),
            $this->record('k-rsa', 'RS256'),
            $this->record('k-ed', SignatureAlgorithm::Ed25519->value),
        ]);

        self::assertSame(Command::SUCCESS, $this->tester->execute(['--kid' => '  ']));

        $jwks = json_decode($this->tester->getDisplay(), true, flags: \JSON_THROW_ON_ERROR);
        self::assertIsArray($jwks);
        self::assertIsArray($jwks['keys']);
        self::assertSame(['k-es', 'k-ed'], array_column($jwks['keys'], 'kid'));
    }

    #[Test]
    public function itPrintsAnEmptyJwksWithoutActiveKeys(): void
    {
        $this->repository->method('active')->with('tenant-1')->willReturn([]);

        self::assertSame(Command::SUCCESS, $this->tester->execute(['--tenant' => 'tenant-1']));
        self::assertSame('{"keys":[]}', trim($this->tester->getDisplay()));
    }

    private function record(string $kid, string $algorithm): SigningKeyRecord
    {
        $generated = $this->keyManager->generate($kid, SignatureAlgorithm::tryFrom($algorithm) ?? SignatureAlgorithm::Es256);

        return new SigningKeyRecord($kid, $generated->publicKeyPem, $generated->privateKeyPem, $algorithm);
    }
}
