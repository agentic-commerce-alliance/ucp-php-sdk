<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Ucp\Sdk\Domain\Security\ManagedSigningKey;
use Ucp\Sdk\Enum\SignatureAlgorithm;
use Ucp\Sdk\Internal\Json;
use Ucp\Sdk\Repository\ManagedSigningKeyRepositoryInterface;
use Ucp\Sdk\Service\SigningKeyManagerInterface;

#[AsCommand(name: 'ucp:signing-keys:show-public', description: 'Output published UCP signing keys as a JWK or JWKS JSON document.')]
final class SigningKeyShowPublicCommand extends Command
{
    public function __construct(
        private readonly ManagedSigningKeyRepositoryInterface $repository,
        private readonly SigningKeyManagerInterface $keyManager,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('kid', null, InputOption::VALUE_REQUIRED, 'Optional single key identifier')
            ->addOption('tenant', null, InputOption::VALUE_REQUIRED, 'Optional tenant identifier');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $rawKid = $input->getOption('kid');
        $kid = is_string($rawKid) && trim($rawKid) !== '' ? trim($rawKid) : null;
        $rawTenant = $input->getOption('tenant');
        $tenant = is_string($rawTenant) && trim($rawTenant) !== '' ? trim($rawTenant) : null;

        if ($kid !== null) {
            $record = $this->repository->find($kid, $tenant);

            if ($record === null) {
                $output->writeln(sprintf('<error>Signing key "%s" was not found.</error>', $kid));

                return Command::FAILURE;
            }

            $alg = SignatureAlgorithm::tryFrom($record->algorithm);

            if ($alg === null) {
                $output->writeln(sprintf('<error>Signing key "%s" uses unsupported algorithm "%s".</error>', $kid, $record->algorithm));

                return Command::FAILURE;
            }

            $jwk = $this->keyManager->toPublicKey(new ManagedSigningKey($record->kid, $alg, $record->publicKeyPem, $record->privateKeyPem, $record->status->value))->toJwk();
            $output->writeln(Json::encode($jwk));

            return Command::SUCCESS;
        }

        $keys = [];

        foreach ($this->repository->active($tenant) as $record) {
            $alg = SignatureAlgorithm::tryFrom($record->algorithm);

            if ($alg !== null) {
                $keys[] = $this->keyManager->toPublicKey(new ManagedSigningKey($record->kid, $alg, $record->publicKeyPem, $record->privateKeyPem, $record->status->value))->toJwk();
            }
        }

        $output->writeln(Json::encode(['keys' => $keys]));

        return Command::SUCCESS;
    }
}
