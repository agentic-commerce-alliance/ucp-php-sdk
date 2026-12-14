<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputArgument;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Repository\ManagedSigningKeyRepositoryInterface;
use Ucp\Sdk\Repository\Record\SigningKeyRecord;
use Ucp\Sdk\Repository\Record\SigningKeyStatus;
use Ucp\Sdk\Service\ClockInterface;
use Ucp\Sdk\Service\SystemClock;

#[AsCommand(name: 'ucp:signing-keys:retire', description: 'Mark an active UCP signing key as retiring with a publication grace window.')]
final class SigningKeyRetireCommand extends Command
{
    public function __construct(
        private readonly ManagedSigningKeyRepositoryInterface $repository,
        private readonly RuntimeConfig $config,
        private readonly ClockInterface $clock = new SystemClock(),
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('kid', InputArgument::REQUIRED, 'Key identifier to retire')
            ->addOption('grace-seconds', null, InputOption::VALUE_REQUIRED, 'Seconds to keep publishing the key before full retirement')
            ->addOption('tenant', null, InputOption::VALUE_REQUIRED, 'Optional tenant identifier');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $rawKid = $input->getArgument('kid');
        $kid = is_string($rawKid) ? trim($rawKid) : '';
        $rawTenant = $input->getOption('tenant');
        $tenant = is_string($rawTenant) && trim($rawTenant) !== '' ? trim($rawTenant) : null;

        $record = $this->repository->find($kid, $tenant);

        if ($record === null) {
            $output->writeln(sprintf('<error>Signing key "%s" was not found.</error>', $kid));

            return Command::FAILURE;
        }

        $rawGrace = $input->getOption('grace-seconds');
        $now = $this->clock->now();

        if (is_string($rawGrace) && ctype_digit($rawGrace)) {
            $grace = (int) $rawGrace;
            $retireAt = $now->getTimestamp() + $grace;
        } else {
            $retireAt = $now->add(new \DateInterval($this->config->signingKeys->retiredRetention))->getTimestamp();
            $grace = max(0, $retireAt - $now->getTimestamp());
        }

        $status = $grace > 0 ? SigningKeyStatus::Retiring : SigningKeyStatus::Retired;

        $this->repository->save(new SigningKeyRecord(
            $record->kid,
            $record->publicKeyPem,
            $record->privateKeyPem,
            $record->algorithm,
            $record->keyType,
            $record->use,
            $status,
            $record->curve,
            $record->createdAt,
            $retireAt,
        ), $tenant);

        $output->writeln(sprintf('Marked signing key <info>%s</info> as <comment>%s</comment> (retire_at=%s).', $kid, $status->value, gmdate('c', $retireAt)));

        return Command::SUCCESS;
    }
}
