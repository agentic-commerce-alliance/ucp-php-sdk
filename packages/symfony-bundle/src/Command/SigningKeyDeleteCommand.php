<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Ucp\Sdk\Repository\ManagedSigningKeyRepositoryInterface;

#[AsCommand(name: 'ucp:signing-keys:delete', description: 'Delete a managed UCP signing key from storage.')]
final class SigningKeyDeleteCommand extends Command
{
    public function __construct(private readonly ManagedSigningKeyRepositoryInterface $repository)
    {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('kid', InputArgument::REQUIRED, 'Key identifier to delete')
            ->addOption('tenant', null, InputOption::VALUE_REQUIRED, 'Optional tenant identifier');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $kid = trim((string) (is_string($input->getArgument('kid')) ? $input->getArgument('kid') : ''));
        $tenantOpt = $input->getOption('tenant');
        $tenant = is_string($tenantOpt) && trim($tenantOpt) !== '' ? trim($tenantOpt) : null;

        if ($this->repository->delete($kid, $tenant)) {
            $output->writeln(sprintf('Deleted signing key <info>%s</info>.', $kid));

            return Command::SUCCESS;
        }

        $output->writeln(sprintf('<error>Signing key "%s" was not found.</error>', $kid));

        return Command::FAILURE;
    }
}
