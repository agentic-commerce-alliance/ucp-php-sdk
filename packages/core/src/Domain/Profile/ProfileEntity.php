<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Profile;

use Ucp\Sdk\Domain\Common\JsonObject;

/**
 * One entry of a profile registry: a service, a capability or a payment handler.
 *
 * `$name` is the reverse-domain key the entry is registered under. The members the SDK reasons
 * about are typed; everything else the document carried (`transport`, `endpoint`,
 * `available_instruments`, vendor members) stays in `$members`, so a decoded profile loses
 * nothing a peer published.
 */
final class ProfileEntity
{
    /**
     * @param list<string>         $extends parent capability names
     * @param array<string, mixed> $members every other member, as published
     */
    public function __construct(
        public readonly string $name,
        public readonly string $version,
        public readonly ?string $id = null,
        public readonly ?string $spec = null,
        public readonly ?string $schema = null,
        public readonly ?JsonObject $config = null,
        public readonly array $extends = [],
        public readonly array $members = [],
    ) {
        if ($name === '' || $version === '') {
            throw new \InvalidArgumentException('A profile entity needs a name and a version.');
        }
    }

    public function member(string $name): mixed
    {
        return $this->members[$name] ?? null;
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        $entry = ['version' => $this->version];

        foreach (['id' => $this->id, 'spec' => $this->spec, 'schema' => $this->schema] as $member => $value) {
            if ($value !== null) {
                $entry[$member] = $value;
            }
        }

        if ($this->extends !== []) {
            $entry['extends'] = $this->extends;
        }

        if ($this->config !== null) {
            $entry['config'] = $this->config;
        }

        return $entry + $this->members;
    }
}
