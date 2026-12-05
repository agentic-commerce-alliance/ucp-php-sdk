<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Ucp\Sdk\Symfony\Storage\StorageCleanupService;

#[AsCommand(name: 'ucp:storage:cleanup', description: 'Purge expired OAuth codes, idempotency rows, cached profiles, nonces, and retired signing keys.')]
final class StorageCleanupCommand extends Command
{
    public function __construct(private readonly StorageCleanupService $cleanup)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $this->cleanup->cleanup();
        $output->writeln('<info>UCP storage cleanup completed.</info>');

        return Command::SUCCESS;
    }
}
