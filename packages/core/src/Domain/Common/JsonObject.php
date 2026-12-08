<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * A JSON object, whether or not it has members.
 *
 * PHP cannot tell an empty array that should serialise as `{}` from one that should serialise
 * as `[]`, and `ucp.services`, `ucp.payment_handlers` and the capability maps must be objects
 * even when empty. Wrapping the members states the intent, and `jsonSerialize()` always returns
 * an object, so `json_encode()` can never turn an empty map into a list.
 */
final class JsonObject implements \JsonSerializable
{
    /**
     * @param array<array-key, mixed> $members
     */
    public function __construct(public readonly array $members = [])
    {
        if ($members !== [] && array_is_list($members)) {
            throw new \InvalidArgumentException('A JSON object needs string keys; a list would serialise as a JSON array.');
        }
    }

    public static function empty(): self
    {
        return new self();
    }

    public function isEmpty(): bool
    {
        return $this->members === [];
    }

    /**
     * @return array<array-key, mixed>
     */
    public function toArray(): array
    {
        return $this->members;
    }

    public function jsonSerialize(): \stdClass
    {
        return (object) $this->members;
    }
}
