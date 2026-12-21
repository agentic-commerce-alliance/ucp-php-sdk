<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Enum\SignatureAlgorithm;
use Ucp\Sdk\Repository\ManagedSigningKeyRepositoryInterface;
use Ucp\Sdk\Repository\Record\SigningKeyRecord;
use Ucp\Sdk\Repository\Record\SigningKeyStatus;
use Ucp\Sdk\Service\ClockInterface;
use Ucp\Sdk\Service\SigningKeyManagerInterface;
use Ucp\Sdk\Service\SystemClock;

#[AsCommand(name: 'ucp:signing-keys:generate', description: 'Generate and persist a new UCP signing key (ES256, ES384, or Ed25519).')]
final class SigningKeyGenerateCommand extends Command
{
    private readonly SignatureAlgorithm $defaultAlgorithm;

    /**
     * @param ?RuntimeConfig $config the configured runtime config; its `signing_keys.algorithm` is
     *                               the `--alg` default. Without it the default is ES256.
     */
    public function __construct(
        private readonly SigningKeyManagerInterface $keyManager,
        private readonly ManagedSigningKeyRepositoryInterface $repository,
        private readonly ClockInterface $clock = new SystemClock(),
        ?RuntimeConfig $config = null,
    ) {
        // configure() runs inside parent::__construct() and reads the default.
        $this->defaultAlgorithm = $config?->signingKeys->algorithm ?? SignatureAlgorithm::Es256;

        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('kid', null, InputOption::VALUE_REQUIRED, 'Key identifier (defaults to a generated id)')
            ->addOption('alg', null, InputOption::VALUE_REQUIRED, 'Signature algorithm: ES256, ES384, or EdDSA (Ed25519); defaults to signing_keys.algorithm', $this->defaultAlgorithm->value)
            ->addOption('tenant', null, InputOption::VALUE_REQUIRED, 'Optional tenant identifier');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $rawAlg = $input->getOption('alg');
        $algValue = is_string($rawAlg) ? trim($rawAlg) : $this->defaultAlgorithm->value;

        if (strcasecmp($algValue, 'Ed25519') === 0) {
            $algValue = SignatureAlgorithm::Ed25519->value;
        }

        $algorithm = SignatureAlgorithm::tryFrom($algValue);

        if ($algorithm === null) {
            $output->writeln(sprintf('<error>Unsupported algorithm "%s". Expected ES256, ES384, or EdDSA/Ed25519.</error>', $algValue));

            return Command::FAILURE;
        }

        $rawKid = $input->getOption('kid');
        $kid = is_string($rawKid) && trim($rawKid) !== '' ? trim($rawKid) : 'ucp-' . $this->clock->now()->format('Ymd') . '-' . bin2hex(random_bytes(4));
        $tenant = $this->optionalString($input->getOption('tenant'));

        $key = $this->keyManager->generate($kid, $algorithm);
        $publicKey = $this->keyManager->toPublicKey($key);

        $this->repository->save(new SigningKeyRecord(
            $key->kid,
            $key->publicKeyPem,
            $key->privateKeyPem,
            $algorithm->value,
            $algorithm === SignatureAlgorithm::Ed25519 ? 'OKP' : 'EC',
            'sig',
            SigningKeyStatus::Active,
            $algorithm->curve(),
            $this->clock->now()->getTimestamp(),
        ), $tenant);

        $output->writeln(sprintf('Generated signing key <info>%s</info> (%s)', $key->kid, $algorithm->value));
        $output->writeln(sprintf('Thumbprint (RFC 7638): <comment>%s</comment>', $publicKey->thumbprint));

        return Command::SUCCESS;
    }

    private function optionalString(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
