<?php

declare(strict_types=1);

namespace Ucp\Tests\PHPStan\Fixture\Watched;

final class Bags
{
    /** @var array<string, mixed> */
    public array $documented = [];

    public array $native = [];

    /** @var list<array<string, mixed>> */
    public array $nested = [];

    /** @var array<string, mixed>|null */
    public ?array $nullable = null;

    /** @var array<string, string> */
    public array $typed = [];

    /** @var list<Bags> */
    public array $objects = [];

    /** @var array<string, mixed> */
    protected array $inherited = [];

    /** @var array<string, mixed> */
    private array $hidden = [];

    /**
     * @param array<string, mixed> $promoted
     * @param array<string, mixed> $privatePromoted
     */
    public function __construct(
        public readonly array $promoted = [],
        private readonly array $privatePromoted = [],
    ) {
    }

    /**
     * @param array<string, mixed>  $payload
     * @param array<string, string> $headers
     *
     * @return array<string, mixed>
     */
    public function encode(array $payload, array $headers): array
    {
        return $payload + $headers + $this->hidden + $this->privatePromoted;
    }

    /**
     * @param array<string, mixed> $payload
     */
    private function ignored(array $payload): void
    {
    }
}
