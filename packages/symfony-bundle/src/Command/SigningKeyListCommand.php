<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Helper\Table;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Ucp\Sdk\Domain\Security\ManagedSigningKey;
use Ucp\Sdk\Enum\SignatureAlgorithm;
use Ucp\Sdk\Repository\ManagedSigningKeyRepositoryInterface;
use Ucp\Sdk\Service\SigningKeyManagerInterface;

#[AsCommand(name: 'ucp:signing-keys:list', description: 'List managed UCP signing keys and their RFC 7638 thumbprints.')]
final class SigningKeyListCommand extends Command
{
    public function __construct(
        private readonly ManagedSigningKeyRepositoryInterface $repository,
        private readonly SigningKeyManagerInterface $keyManager,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('tenant', null, InputOption::VALUE_REQUIRED, 'Optional tenant identifier');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $rawTenant = $input->getOption('tenant');
        $tenant = is_string($rawTenant) && trim($rawTenant) !== '' ? trim($rawTenant) : null;
        $records = $this->repository->all($tenant);

        if ($records === []) {
            $output->writeln('<comment>No signing keys stored.</comment>');

            return Command::SUCCESS;
        }

        $table = new Table($output);
        $table->setHeaders(['KID', 'Algorithm', 'Status', 'Thumbprint', 'Created', 'Retire At']);

        foreach ($records as $record) {
            $alg = SignatureAlgorithm::tryFrom($record->algorithm);
            $thumbprint = $alg !== null
                ? $this->keyManager->toPublicKey(new ManagedSigningKey($record->kid, $alg, $record->publicKeyPem, $record->privateKeyPem, $record->status->value))->thumbprint
                : 'n/a';

            $table->addRow([
                $record->kid,
                $record->algorithm,
                $record->status->value,
                $thumbprint,
                $record->createdAt !== null ? gmdate('c', $record->createdAt) : '-',
                $record->retireAt !== null ? gmdate('c', $record->retireAt) : '-',
            ]);
        }

        $table->render();

        return Command::SUCCESS;
    }
}
