<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Bridge;

use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Kernel\Operation\A2aTransportBinding;
use Ucp\Sdk\Kernel\Operation\OperationRegistry;
use Ucp\Sdk\Protocol\ProtocolPackRegistry;
use Ucp\Sdk\Service\ProfileBuilderInterface;

/**
 * Builds the spec-compliant A2A Agent Card document (`/.well-known/agent-card.json` and
 * `/ucp/{version}/agent-card.json`) declaring UCP extensions and operation skills (#239).
 *
 * @internal
 */
final class A2aAgentCardBuilder
{
    /**
     * The A2A protocol release this card and the `message/send` binding follow. `protocolVersion`
     * names A2A's version, not UCP's: the UCP release is in the extension URI.
     */
    private const A2A_PROTOCOL_VERSION = '0.3.0';

    public function __construct(
        private readonly ProtocolPackRegistry $packs,
        private readonly ProfileBuilderInterface $profiles,
        private readonly OperationRegistry $operations,
        private readonly string $agentName = 'Universal Commerce Protocol Merchant',
        private readonly string $agentDescription = 'Commerce agent supporting UCP capabilities.',
    ) {
    }

    /**
     * @return array<string, mixed>
     */
    public function build(RuntimeConfig $config, UcpProtocolVersion $version): array
    {
        $pack = $this->packs->get($version);
        $profile = $this->profiles->build($config, $pack);
        $base = rtrim($config->protocol->baseUri, '/');
        $isPrimary = $version === $config->protocol->primaryVersion;
        $rpcUrl = $isPrimary ? $base . '/ucp/a2a' : $base . '/ucp/' . $version->value . '/a2a';

        $capabilities = [];

        foreach ($profile->capabilities as $name => $entries) {
            $capabilities[$name] = array_map(static fn ($entry): array => ['version' => $entry->version], $entries);
        }

        $skills = [];

        foreach ($this->operations->servedDefinitions($version, $config->protocol->enabledCapabilities) as $definition) {
            $skills[] = [
                'id' => $definition->name,
                'name' => $definition->name,
                'description' => $definition->description !== '' ? $definition->description : $definition->name,
                'tags' => [$definition->capability],
            ];
        }

        return [
            'name' => $this->agentName,
            'description' => $this->agentDescription,
            'url' => $rpcUrl,
            'version' => $version->value,
            'protocolVersion' => self::A2A_PROTOCOL_VERSION,
            'defaultInputModes' => ['application/json'],
            'defaultOutputModes' => ['application/json'],
            'capabilities' => [
                'streaming' => false,
                'pushNotifications' => false,
                'stateTransitionHistory' => false,
                'extensions' => [
                    [
                        'uri' => A2aTransportBinding::extensionUri($version),
                        'description' => 'Universal Commerce Protocol business capabilities.',
                        'params' => [
                            'capabilities' => $capabilities,
                        ],
                    ],
                ],
            ],
            'skills' => $skills,
        ];
    }
}
