<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\V20260825;

use Ucp\Sdk\Domain\Capability\GeoPoint;
use Ucp\Sdk\Domain\Capability\Location;
use Ucp\Sdk\Domain\Capability\LocationDistance;
use Ucp\Sdk\Domain\Capability\LocationLookupRequest;
use Ucp\Sdk\Domain\Capability\LocationLookupResult;
use Ucp\Sdk\Domain\Capability\LocationMatch;
use Ucp\Sdk\Domain\Capability\LocationPage;
use Ucp\Sdk\Domain\Capability\LocationSearchRequest;
use Ucp\Sdk\Domain\Capability\LocationSearchResult;
use Ucp\Sdk\Domain\Common\Message;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\Operation\OperationDefinition;
use Ucp\Sdk\Module\LocationModule;
use Ucp\Sdk\Protocol\WireDecoderInterface;
use Ucp\Sdk\Protocol\WireEncoderInterface;

/**
 * Wire codec of `dev.ucp.common.location_search` and `dev.ucp.common.location_lookup`, which exist
 * only from 2026-08-25 (`schemas/common/location_search.json`, `location_lookup.json`). There is no
 * 2026-04-08 counterpart: that tree has neither schema.
 */
final class LocationCodec implements WireDecoderInterface, WireEncoderInterface
{
    public function __construct(
        private readonly CommonCodec $common = new CommonCodec(),
    ) {
    }

    public function supports(OperationDefinition $operation): bool
    {
        return in_array($operation->name, LocationModule::OPERATIONS, true);
    }

    public function decode(OperationDefinition $operation, array $payload): object
    {
        $distance = $this->distance($payload['distance'] ?? null);
        $serves = $this->objectOrNull($payload['serves'] ?? null, 'serves');
        $context = $this->objectOrNull($payload['context'] ?? null, 'context');
        $context = $context === null ? null : $this->common->decodeContext($context, '/context');
        $signals = $this->objectOrNull($payload['signals'] ?? null, 'signals');
        $signals = $signals === null ? null : $this->common->decodeSignals($signals);
        $filters = $this->objectOrNull($payload['filters'] ?? null, 'filters') ?? [];

        if ($operation->name === LocationModule::LOOKUP) {
            return new LocationLookupRequest($this->ids($payload['ids'] ?? null), $context, $signals, $distance, $serves, $filters);
        }

        $query = $this->query($payload['query'] ?? null);
        [$cursor, $limit] = $this->pagination($payload['pagination'] ?? null);

        return new LocationSearchRequest($query, $context, $signals, $distance, $serves, $filters, $cursor, $limit);
    }

    public function encode(OperationDefinition $operation, object $result): array
    {
        if ($result instanceof LocationSearchResult) {
            $body = ['locations' => array_map($this->location(...), $result->locations)];
            if ($result->pagination !== null) {
                $body['pagination'] = $this->page($result->pagination);
            }

            return $this->withMessages($body, $result->messages);
        }

        if ($result instanceof LocationLookupResult) {
            $body = ['locations' => array_map($this->match(...), $result->matches)];

            return $this->withMessages($body, $result->messages);
        }

        throw new \LogicException(sprintf('Operation "%s" cannot encode %s.', $operation->name, $result::class));
    }

    /**
     * @return array<string, mixed>
     */
    private function match(LocationMatch $match): array
    {
        return [...$this->location($match->location), 'inputs' => array_map(static fn (string $id): array => ['id' => $id], $match->inputs)];
    }

    /**
     * @return array<string, mixed>
     */
    private function location(Location $location): array
    {
        $wire = ['id' => $location->id, 'name' => $location->name];
        if ($location->address !== []) {
            $wire['address'] = $location->address;
        }

        if ($location->geo !== null) {
            $wire['geo'] = ['latitude' => $location->geo->latitude, 'longitude' => $location->geo->longitude];
        }

        if ($location->amenities !== []) {
            $wire['amenities'] = array_map(static fn (string $description): array => ['description' => $description], $location->amenities);
        }

        if ($location->hours !== []) {
            $wire['hours'] = $location->hours;
        }

        if ($location->exceptionHours !== []) {
            $wire['exception_hours'] = $location->exceptionHours;
        }

        if ($location->timezone !== null) {
            $wire['timezone'] = $location->timezone;
        }

        return [...$location->extensions, ...$wire];
    }

    /**
     * @return array<string, mixed>
     */
    private function page(LocationPage $page): array
    {
        $wire = ['has_next_page' => $page->hasNextPage];
        if ($page->cursor !== null) {
            $wire['cursor'] = $page->cursor;
        }

        if ($page->totalCount !== null) {
            $wire['total_count'] = $page->totalCount;
        }

        return $wire;
    }

    /**
     * @param array<string, mixed> $body
     * @param list<Message>        $messages
     *
     * @return array<string, mixed>
     */
    private function withMessages(array $body, array $messages): array
    {
        if ($messages !== []) {
            $body['messages'] = array_map($this->common->encodeMessage(...), $messages);
        }

        return $body;
    }

    private function distance(mixed $value): ?LocationDistance
    {
        if ($value === null) {
            return null;
        }

        $center = is_array($value) ? ($value['center'] ?? null) : null;
        $max = is_array($value) ? ($value['max'] ?? null) : null;
        $latitude = is_array($center) ? ($center['latitude'] ?? null) : null;
        $longitude = is_array($center) ? ($center['longitude'] ?? null) : null;

        if (! is_numeric($max) || ! is_numeric($latitude) || ! is_numeric($longitude)) {
            throw $this->invalid('distance', 'distance needs a numeric center.latitude, center.longitude and max.');
        }

        try {
            return new LocationDistance(new GeoPoint((float) $latitude, (float) $longitude), (float) $max);
        } catch (\InvalidArgumentException $e) {
            throw $this->invalid('distance', $e->getMessage());
        }
    }

    /**
     * @return list<string>
     */
    private function ids(mixed $ids): array
    {
        if (! is_array($ids) || $ids === [] || array_filter($ids, is_string(...)) !== $ids) {
            throw $this->invalid('ids', 'ids must be a non-empty list of strings.');
        }

        return array_values($ids);
    }

    private function query(mixed $query): ?string
    {
        if ($query !== null && ! is_string($query)) {
            throw $this->invalid('query', 'query must be a string.');
        }

        return $query;
    }

    /**
     * @return array{?string, ?int}
     */
    private function pagination(mixed $value): array
    {
        $pagination = $this->objectOrNull($value, 'pagination') ?? [];
        $cursor = $pagination['cursor'] ?? null;
        $limit = $pagination['limit'] ?? null;
        if (($cursor !== null && ! is_string($cursor)) || ($limit !== null && (! is_int($limit) || $limit < 1))) {
            throw $this->invalid('pagination', 'pagination needs a string cursor and an integer limit of at least 1.');
        }

        return [$cursor, $limit];
    }

    /**
     * @return array<string, mixed>|null
     */
    private function objectOrNull(mixed $value, string $field): ?array
    {
        if ($value === null) {
            return null;
        }

        if (! is_array($value) || ($value !== [] && array_is_list($value))) {
            throw $this->invalid($field, sprintf('%s must be an object.', $field));
        }

        $object = [];
        foreach ($value as $key => $member) {
            $object[(string) $key] = $member;
        }

        return $object;
    }

    private function invalid(string $field, string $content): UcpProtocolException
    {
        return new UcpProtocolException(ProtocolErrorCode::InvalidRequest, $content, details: [['path' => $field, 'content' => $content]]);
    }
}
