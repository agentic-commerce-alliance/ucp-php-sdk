<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version;

use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Protocol\ProfileWireCodecInterface;
use Ucp\Sdk\Protocol\ProtocolPackInterface;
use Ucp\Sdk\Protocol\ProtocolSpecMetadata;
use Ucp\Sdk\Protocol\SchemaDirection;
use Ucp\Sdk\Protocol\SchemaReference;
use Ucp\Sdk\Protocol\WireDecoderInterface;
use Ucp\Sdk\Protocol\WireEncoderInterface;

/**
 * Shared base for concrete versioned UCP protocol packs.
 *
 * @internal
 */
abstract class AbstractProtocolPack implements ProtocolPackInterface
{
    public function __construct(
        private readonly ProtocolSpecMetadata $spec,
        private readonly ProfileWireCodecInterface $profileCodec,
        private readonly WireDecoderInterface $decoder,
        private readonly WireEncoderInterface $encoder,
        private readonly string $schemaRoot,
    ) {
    }

    public function spec(): ProtocolSpecMetadata
    {
        return $this->spec;
    }

    public function profileCodec(): ProfileWireCodecInterface
    {
        return $this->profileCodec;
    }

    public function wireDecoder(): WireDecoderInterface
    {
        return $this->decoder;
    }

    public function wireEncoder(): WireEncoderInterface
    {
        return $this->encoder;
    }

    public function schemaRootDirectory(): string
    {
        return $this->schemaRoot;
    }

    public function mapCapabilityName(UcpCapability $capability): string
    {
        return $capability->value;
    }

    public function resolveOperationSchema(string $operation, SchemaDirection $direction): SchemaReference
    {
        $map = $direction === SchemaDirection::Request ? $this->requestSchemas() : $this->responseSchemas();

        if (! isset($map[$operation])) {
            throw new \InvalidArgumentException(sprintf(
                'No %s schema is registered in pack %s for operation "%s".',
                $direction->value,
                $this->version()->value,
                $operation,
            ));
        }

        return new SchemaReference($map[$operation], $direction, $operation);
    }

    /**
     * @return array<string, string>
     */
    abstract protected function requestSchemas(): array;

    /**
     * @return array<string, string>
     */
    abstract protected function responseSchemas(): array;
}
