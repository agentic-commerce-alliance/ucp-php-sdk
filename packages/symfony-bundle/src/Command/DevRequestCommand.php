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
use Ucp\Sdk\Domain\Http\HttpRequest;
use Ucp\Sdk\Domain\Http\TransportRequest;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Kernel\UcpKernel;

#[AsCommand(name: 'ucp:dev:request', description: 'Dispatch a synthetic UCP request through UcpKernel for local diagnostics.')]
final class DevRequestCommand extends Command
{
    public function __construct(
        private readonly UcpKernel $kernel,
        private readonly RuntimeConfig $config,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addArgument('method', InputArgument::REQUIRED, 'HTTP method (GET, POST, PUT, DELETE)')
            ->addArgument('path', InputArgument::REQUIRED, 'Request path (e.g. /ucp/v1/catalog/search)')
            ->addOption('body', 'b', InputOption::VALUE_REQUIRED, 'Raw JSON request body', '')
            ->addOption('header', 'H', InputOption::VALUE_REQUIRED | InputOption::VALUE_IS_ARRAY, 'Additional header in "Name: Value" form')
            ->addOption('transport', 't', InputOption::VALUE_REQUIRED, 'Transport: rest or a2a', Transport::Rest->value)
            ->addOption('spec-version', null, InputOption::VALUE_REQUIRED, 'Optional route protocol version (e.g. 2026-04-08)');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $transport = $this->parseTransport($input->getOption('transport'));

        if ($transport === null) {
            $output->writeln('<error>Unknown transport. Expected rest or a2a.</error>');

            return Command::FAILURE;
        }

        try {
            $routeVersion = $this->parseRouteVersion($input->getOption('spec-version'));
        } catch (\InvalidArgumentException $e) {
            $output->writeln(sprintf('<error>%s</error>', $e->getMessage()));

            return Command::FAILURE;
        }

        $request = $this->buildHttpRequest($input);
        $response = $this->kernel->handle(new TransportRequest($transport, $request, $routeVersion));
        $this->renderResponse($output, $response->response->statusCode, $response->response->headers, $response->response->body);

        return $response->response->statusCode >= 500 ? Command::FAILURE : Command::SUCCESS;
    }

    private function parseTransport(mixed $raw): ?Transport
    {
        return is_string($raw) ? Transport::tryFrom(strtolower(trim($raw))) : null;
    }

    private function parseRouteVersion(mixed $raw): ?UcpProtocolVersion
    {
        if (! is_string($raw) || trim($raw) === '') {
            return null;
        }

        $version = UcpProtocolVersion::tryFrom(trim($raw));

        if ($version === null) {
            throw new \InvalidArgumentException(sprintf('Unknown protocol version "%s".', $raw));
        }

        return $version;
    }

    private function buildHttpRequest(InputInterface $input): HttpRequest
    {
        $rawMethod = $input->getArgument('method');
        $rawPath = $input->getArgument('path');
        $rawBody = $input->getOption('body');

        $method = is_string($rawMethod) ? strtoupper(trim($rawMethod)) : 'GET';
        $path = is_string($rawPath) ? '/' . ltrim($rawPath, '/') : '/';
        $uri = rtrim($this->config->protocol->baseUri, '/') . $path;
        $body = is_string($rawBody) ? $rawBody : '';

        return new HttpRequest($method, $uri, $this->parseHeaders($input->getOption('header')), [], $body);
    }

    /**
     * @return array<string, string>
     */
    private function parseHeaders(mixed $rawHeaders): array
    {
        $headers = ['Content-Type' => 'application/json'];

        if (! is_array($rawHeaders)) {
            return $headers;
        }

        foreach ($rawHeaders as $header) {
            if (is_string($header) && str_contains($header, ':')) {
                [$name, $value] = explode(':', $header, 2);
                $headers[trim($name)] = trim($value);
            }
        }

        return $headers;
    }

    /**
     * @param array<string, string> $headers
     */
    private function renderResponse(OutputInterface $output, int $statusCode, array $headers, string $body): void
    {
        $output->writeln(sprintf('<info>HTTP %d</info>', $statusCode));

        foreach ($headers as $name => $value) {
            $output->writeln(sprintf('%s: %s', $name, $value));
        }

        $output->writeln('');
        $output->writeln($body);
    }
}
