<?php

declare(strict_types=1);

namespace Ucp\Sdk\Module;

use Ucp\Sdk\Domain\Capability\LocationLookupRequest;
use Ucp\Sdk\Domain\Capability\LocationSearchRequest;
use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Enum\UcpProtocolVersion;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\Operation\OperationCall;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Kernel\Operation\VersionScopedModuleInterface;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Protocol\Version\V20260825\LocationCodec;
use Ucp\Sdk\Provider\LocationProviderInterface;

/**
 * `dev.ucp.common.location.search` and `dev.ucp.common.location.lookup`. Both exist only in
 * 2026-08-25: the 2026-04-08 tree has neither capability. {@see availableIn()} says so, and the
 * registry keeps both out of every 2026-04-08 surface and refuses their requests there with
 * `endpoint_not_found`.
 */
final class LocationModule implements VersionScopedModuleInterface
{
    public const SEARCH = LocationCodec::OPERATION_SEARCH;

    public const LOOKUP = LocationCodec::OPERATION_LOOKUP;

    public const OPERATIONS = [self::SEARCH, self::LOOKUP];

    public function __construct(private readonly LocationProviderInterface $provider)
    {
    }

    public function availableIn(): array
    {
        return [UcpProtocolVersion::V20260825];
    }

    public function capabilities(): array
    {
        return [UcpCapability::LocationSearch->value, UcpCapability::LocationLookup->value];
    }

    public function operations(): array
    {
        return [
            new OperationDefinition(
                self::SEARCH,
                UcpCapability::LocationSearch->value,
                'POST',
                '/locations/search',
                requestSchema: 'common/location_search.json#/$defs/search_request',
                responseSchema: 'common/location_search.json#/$defs/search_response',
                description: 'Search the Business locations by free text, distance, service target and filters.',
                payloadSchema: ['type' => 'object', 'properties' => [
                    'query' => ['type' => 'string'],
                    'context' => ['type' => 'object'],
                    'signals' => ['type' => 'object'],
                    'distance' => ['type' => 'object'],
                    'serves' => ['type' => 'object'],
                    'filters' => ['type' => 'object'],
                    'pagination' => ['type' => 'object'],
                ]],
                toolArgument: 'location',
            ),
            new OperationDefinition(
                self::LOOKUP,
                UcpCapability::LocationLookup->value,
                'POST',
                '/locations/lookup',
                requestSchema: 'common/location_lookup.json#/$defs/lookup_request',
                responseSchema: 'common/location_lookup.json#/$defs/lookup_response',
                description: 'Resolve location identifiers to locations, with optional distance, service target and filters.',
                payloadSchema: ['type' => 'object', 'required' => ['ids'], 'properties' => [
                    'ids' => ['type' => 'array', 'items' => ['type' => 'string'], 'minItems' => 1],
                    'context' => ['type' => 'object'],
                    'signals' => ['type' => 'object'],
                    'distance' => ['type' => 'object'],
                    'serves' => ['type' => 'object'],
                    'filters' => ['type' => 'object'],
                ]],
                toolArgument: 'location',
            ),
        ];
    }

    public function execute(OperationCall $call, object|array $command, RequestContext $context): object
    {
        if ($command instanceof LocationSearchRequest) {
            return $this->provider->search($command, $context);
        }

        if ($command instanceof LocationLookupRequest) {
            return $this->provider->lookup($command, $context);
        }

        throw new UcpProtocolException(ProtocolErrorCode::EndpointNotFound);
    }
}
