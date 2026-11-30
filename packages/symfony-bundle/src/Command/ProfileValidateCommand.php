<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Command;

use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Protocol\ProtocolPackRegistry;
use Ucp\Sdk\Protocol\SchemaDirection;
use Ucp\Sdk\Protocol\SchemaReference;
use Ucp\Sdk\Service\ProfileBuilderInterface;
use Ucp\Sdk\Service\SchemaValidatorInterface;
use Ucp\Sdk\Symfony\Bridge\PublishedSigningKeysResolver;

#[AsCommand(name: 'ucp:profile:validate', description: 'Build and validate this business\'s UCP discovery profile(s) against the pinned Draft 2020-12 schemas.')]
final class ProfileValidateCommand extends Command
{
    public function __construct(
        private readonly RuntimeConfig $config,
        private readonly ProtocolPackRegistry $packs,
        private readonly ProfileBuilderInterface $profiles,
        private readonly SchemaValidatorInterface $validator,
        private readonly PublishedSigningKeysResolver $publishedKeys,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this->addOption('tenant', null, InputOption::VALUE_REQUIRED, 'Optional tenant identifier');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $tenant = $this->resolveTenant($input);
        $directory = $this->publishedKeys->resolve($this->config->protocol->baseUri, $tenant);
        $valid = true;

        foreach ($this->config->protocol->enabledVersions as $version) {
            $pack = $this->packs->get($version);
            $profile = $this->profiles->build($this->config, $pack, $directory);
            $encoded = $pack->profileCodec()->encode($profile);
            $schemaPath = $version === UcpProtocolVersion::V20260408
                ? 'discovery/profile.json#/$defs/business_profile'
                : 'profile.json#/$defs/business_schema';

            $violations = $this->validator->validate($version, new SchemaReference($schemaPath, SchemaDirection::Response, 'discovery'), $encoded);

            if ($violations === []) {
                $output->writeln(sprintf('<info>[OK]</info> UCP %s business profile is schema-valid (%d signing key(s)).', $version->value, count($directory->keys)));
                continue;
            }

            $valid = false;
            $output->writeln(sprintf('<error>[FAIL]</error> UCP %s business profile has %d violation(s):', $version->value, count($violations)));

            foreach ($violations as $violation) {
                $output->writeln(sprintf('  - %s: %s', $violation->path, $violation->message));
            }
        }

        return $valid ? Command::SUCCESS : Command::FAILURE;
    }

    private function resolveTenant(InputInterface $input): ?string
    {
        $raw = $input->getOption('tenant');

        return is_string($raw) && trim($raw) !== '' ? trim($raw) : $this->config->tenantId;
    }
}
