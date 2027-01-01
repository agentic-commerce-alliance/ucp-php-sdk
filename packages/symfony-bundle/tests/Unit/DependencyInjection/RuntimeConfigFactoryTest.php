<?php

declare(strict_types=1);

namespace Ucp\Sdk\Symfony\Tests\Unit\DependencyInjection;

use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Config\Definition\Processor;
use Ucp\Sdk\Config\RuntimeConfig;
use Ucp\Sdk\Enum\Transport;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Symfony\DependencyInjection\Configuration;
use Ucp\Sdk\Symfony\DependencyInjection\RuntimeConfigFactory;

#[CoversClass(Configuration::class)]
#[CoversClass(RuntimeConfigFactory::class)]
final class RuntimeConfigFactoryTest extends TestCase
{
    #[Test]
    public function aVersionKeyedEndpointKeepsItsDashedVersion(): void
    {
        $config = $this->runtimeConfig([
            'transport' => [
                'endpoints' => ['mcp' => 'https://shop.test/ucp/mcp'],
                'version_endpoints' => ['2026-04-08' => ['mcp' => 'https://shop.test/ucp/2026-04-08/mcp']],
            ],
        ]);

        self::assertSame('https://shop.test/ucp/2026-04-08/mcp', $config->transport->endpointFor(Transport::Mcp, UcpProtocolVersion::V20260408));
        self::assertSame('https://shop.test/ucp/mcp', $config->transport->endpointFor(Transport::Mcp, UcpProtocolVersion::V20260825));
    }

    #[Test]
    public function theEmbeddedOriginsFrameAncestorsAndDelegationsAreReadApart(): void
    {
        $config = $this->runtimeConfig([
            'transport' => [
                'allowed_embedded_origins' => ['https://agent.shop.test'],
                'embedded_frame_ancestors' => ['https://host.shop.test'],
                'embedded_delegations' => ['window.open'],
            ],
        ]);

        self::assertSame(['https://agent.shop.test'], $config->transport->allowedEmbeddedOrigins);
        self::assertSame(['https://host.shop.test'], $config->transport->embeddedFrameAncestors);
        self::assertSame(['window.open'], $config->transport->embeddedDelegations);
    }

    #[Test]
    public function anExternalSupportedVersionKeepsItsDashedVersion(): void
    {
        $config = $this->runtimeConfig([
            'protocol' => ['external_supported_versions' => ['2025-12-01' => 'https://shop.test/.well-known/ucp/2025-12-01']],
        ]);

        self::assertSame(['2025-12-01' => 'https://shop.test/.well-known/ucp/2025-12-01'], $config->protocol->externalSupportedVersions);
    }

    #[Test]
    public function fulfillmentStaysOffCatalogUnlessTheBusinessOptsIn(): void
    {
        self::assertFalse($this->runtimeConfig([])->protocol->fulfillmentOnCatalog);
        self::assertTrue($this->runtimeConfig(['protocol' => ['fulfillment_on_catalog' => true]])->protocol->fulfillmentOnCatalog);
    }

    /**
     * @param array<string, mixed> $bundleConfig
     */
    private function runtimeConfig(array $bundleConfig): RuntimeConfig
    {
        /** @var array<string, mixed> $processed */
        $processed = (new Processor())->processConfiguration(new Configuration(), [$bundleConfig]);

        return RuntimeConfigFactory::create($processed);
    }
}
