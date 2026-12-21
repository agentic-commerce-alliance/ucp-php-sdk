<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol;

use Ucp\Sdk\Config\ProtocolConfig;
use Ucp\Sdk\Enum\UcpProtocolVersion;

/**
 * The protocol packs this installation ships, one per spec version.
 */
final class ProtocolPackRegistry
{
    /**
     * @var array<string, ProtocolPackInterface>
     */
    private array $packs = [];

    /**
     * @param iterable<ProtocolPackInterface> $packs
     */
    public function __construct(iterable $packs)
    {
        foreach ($packs as $pack) {
            $key = $pack->version()->value;

            if (isset($this->packs[$key])) {
                throw new \InvalidArgumentException(sprintf('Two protocol packs claim version %s.', $key));
            }

            $this->packs[$key] = $pack;
        }
    }

    public function has(UcpProtocolVersion $version): bool
    {
        return isset($this->packs[$version->value]);
    }

    /**
     * @throws \OutOfBoundsException when no pack is registered for the version
     */
    public function get(UcpProtocolVersion $version): ProtocolPackInterface
    {
        return $this->packs[$version->value] ?? throw new \OutOfBoundsException(sprintf('No protocol pack is registered for version %s.', $version->value));
    }

    /**
     * @return list<ProtocolPackInterface>
     */
    public function all(): array
    {
        return array_values($this->packs);
    }

    /**
     * Packs for the versions the configuration serves, in the configuration's order.
     *
     * @return list<ProtocolPackInterface>
     */
    public function servedBy(ProtocolConfig $config): array
    {
        $served = [];

        foreach ($config->enabledVersions as $version) {
            if (isset($this->packs[$version->value])) {
                $served[] = $this->packs[$version->value];
            }
        }

        return $served;
    }
}
