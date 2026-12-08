<?php

declare(strict_types=1);

namespace Ucp\Example\Merchant\State;

/**
 * Atomic file-locked JSON persistence for merchant domain state (carts, checkouts, orders) and the
 * demo's issued access tokens.
 *
 * Keeps commerce domain state cleanly separated from the SDK's Doctrine DBAL infrastructure tables.
 */
final class MerchantStateStore
{
    private readonly string $filePath;

    public function __construct(string $stateDir)
    {
        $this->filePath = rtrim($stateDir, '/') . '/merchant-state.json';
    }

    /**
     * @template T
     *
     * @param callable(array<string, array<string, array<string, mixed>>>): T $callback
     *
     * @return T
     */
    public function read(callable $callback): mixed
    {
        $state = $this->loadUnlocked();

        return $callback($state);
    }

    /**
     * @template T
     *
     * @param callable(array<string, array<string, array<string, mixed>>>&): T $callback
     *
     * @return T
     */
    public function transaction(callable $callback): mixed
    {
        $dir = \dirname($this->filePath);

        if (! is_dir($dir)) {
            mkdir($dir, 0o777, true);
        }

        $lockHandle = fopen($this->filePath . '.lock', 'c+');

        if ($lockHandle === false) {
            throw new \RuntimeException(sprintf('Unable to open lock file for "%s".', $this->filePath));
        }

        try {
            flock($lockHandle, \LOCK_EX);
            $state = $this->loadUnlocked();
            $result = $callback($state);
            $encoded = json_encode($state, \JSON_THROW_ON_ERROR | \JSON_PRETTY_PRINT | \JSON_UNESCAPED_SLASHES);
            $tmp = $this->filePath . '.' . bin2hex(random_bytes(6)) . '.tmp';
            file_put_contents($tmp, $encoded);
            rename($tmp, $this->filePath);

            return $result;
        } finally {
            flock($lockHandle, \LOCK_UN);
            fclose($lockHandle);
        }
    }

    public function nextId(string $prefix): string
    {
        return $prefix . '_' . bin2hex(random_bytes(6));
    }

    /**
     * @return array<string, array<string, array<string, mixed>>>
     */
    private function loadUnlocked(): array
    {
        $empty = ['carts' => [], 'checkouts' => [], 'orders' => [], 'access_tokens' => []];

        if (! is_file($this->filePath)) {
            return $empty;
        }

        $raw = file_get_contents($this->filePath);

        if (! is_string($raw) || trim($raw) === '') {
            return $empty;
        }

        $decoded = json_decode($raw, true);

        if (! is_array($decoded)) {
            return $empty;
        }

        foreach (array_keys($empty) as $bucket) {
            if (is_array($decoded[$bucket] ?? null)) {
                /** @var array<string, array<string, mixed>> $entries */
                $entries = $decoded[$bucket];
                $empty[$bucket] = $entries;
            }
        }

        return $empty;
    }
}
