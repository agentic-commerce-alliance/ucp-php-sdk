<?php

declare(strict_types=1);

namespace Ucp\Sdk\Provider\Extension;

/**
 * The stored checkout session a `complete_checkout` request addresses, loaded on first use.
 *
 * `CheckoutModule` hands one to every `CheckoutExtensionInterface` guard of a completion. Nothing is
 * read from the host's provider until a guard calls `wire()`, and every later call, from the same
 * guard or another one, gets the same array without a second read. A completion whose guards never
 * look at the stored session therefore reaches `CheckoutProviderInterface::complete()` without a
 * `get()` before it.
 *
 * A plain class around a closure rather than a native lazy object, because the SDK supports PHP 8.1.
 */
final class StoredCheckout
{
    /** @var array<array-key, mixed>|null */
    private ?array $wire = null;

    /**
     * @param \Closure(): array<array-key, mixed> $load reads the session and returns its wire form
     */
    public function __construct(private readonly \Closure $load)
    {
    }

    /**
     * A stored session whose wire form is already known, for hosts and tests that call a guard
     * directly.
     *
     * @param array<array-key, mixed> $wire
     */
    public static function fromWire(array $wire): self
    {
        return new self(static fn (): array => $wire);
    }

    /**
     * The stored session as it would go on the wire for `get_checkout`, so a guard compares what
     * the platform saw. Loads it on the first call; a load that throws is retried on the next call.
     *
     * @return array<array-key, mixed>
     */
    public function wire(): array
    {
        return $this->wire ??= ($this->load)();
    }
}
