<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Capability;

/**
 * The browser answer to a permalink. The spec forbids permanent redirects, so the status is
 * always 303 See Other, and the response must not be cached or leak the permalink URL.
 */
final class PermalinkRedirect
{
    public const STATUS = 303;

    public function __construct(public readonly string $location)
    {
        if ($location === '' || preg_match('/[\x00-\x1f\x7f]/', $location) === 1) {
            throw new \InvalidArgumentException('A permalink redirect needs a destination without control characters.');
        }
    }

    /**
     * @return array<string, string>
     */
    public function headers(): array
    {
        return [
            'Location' => $this->location,
            'Cache-Control' => 'no-store',
            'Referrer-Policy' => 'no-referrer',
        ];
    }
}
