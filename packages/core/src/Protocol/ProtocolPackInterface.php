<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol;

use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Enum\UcpProtocolVersion;

/**
 * Everything specific to one UCP spec version: its wire codecs, its pinned schemas, its capability
 * spellings. The kernel stays version-neutral and asks the pack bound to the request.
 */
interface ProtocolPackInterface
{
    public function version(): UcpProtocolVersion;

    public function spec(): ProtocolSpecMetadata;

    public function profileCodec(): ProfileWireCodecInterface;

    public function wireDecoder(): WireDecoderInterface;

    public function wireEncoder(): WireEncoderInterface;

    /**
     * Directory holding the pinned schema tree of this version.
     */
    public function schemaRootDirectory(): string;

    /**
     * The id this version uses on the wire for a capability (2026-04-08 spelled AP2 differently).
     */
    public function mapCapabilityName(UcpCapability $capability): string;

    public function resolveOperationSchema(string $operation, SchemaDirection $direction): SchemaReference;
}
