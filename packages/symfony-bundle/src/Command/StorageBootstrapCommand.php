<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Output\OutputInterface;
use Ucp\Sdk\Symfony\Storage\IncompatibleStorageSchemaException;
use Ucp\Sdk\Symfony\Storage\SchemaBootstrapper;

#[AsCommand(name: 'ucp:storage:bootstrap', description: 'Create or additively update UCP SDK storage tables without dropping host columns or indexes.')]
final class StorageBootstrapCommand extends Command
{
    public function __construct(private readonly SchemaBootstrapper $bootstrapper)
    {
        parent::__construct();
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        try {
            $this->bootstrapper->ensureSchema();
        } catch (IncompatibleStorageSchemaException $e) {
            $output->writeln('<error>The UCP storage schema was not changed.</error>');
            $output->writeln($e->getMessage(), OutputInterface::OUTPUT_RAW);

            return Command::FAILURE;
        }

        $output->writeln('<info>UCP storage schema is up to date.</info>');

        return Command::SUCCESS;
    }
}
