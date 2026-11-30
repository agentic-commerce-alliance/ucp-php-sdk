<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\Checkout;

use Ucp\Sdk\Domain\Checkout\Buyer;
use Ucp\Sdk\Domain\Checkout\BuyerConsent;
use Ucp\Sdk\Domain\Checkout\ConsentPurpose;
use Ucp\Sdk\Domain\Checkout\Link;

/**
 * Reads `buyer`, including `buyer.consent` in either version's shape.
 */
final readonly class CheckoutBuyerReader
{
    public const LEGACY_PURPOSES = ['analytics', 'preferences', 'marketing', 'sale_of_data'];

    public function __construct(private CheckoutWireStyle $style)
    {
    }

    /**
     * @param array<string, mixed> $parent
     */
    public function read(array $parent, string $path): ?Buyer
    {
        if (! array_key_exists('buyer', $parent)) {
            return null;
        }

        $path .= '/buyer';
        $buyer = WireInput::object($parent['buyer'], $path);

        return new Buyer(
            WireInput::optString($buyer, 'first_name', $path),
            WireInput::optString($buyer, 'last_name', $path),
            WireInput::optString($buyer, 'email', $path),
            WireInput::optString($buyer, 'phone_number', $path),
            $this->consent($buyer, $path),
            array_diff_key($buyer, array_flip(['first_name', 'last_name', 'email', 'phone_number', 'consent'])),
        );
    }

    /**
     * @param array<string, mixed> $buyer
     */
    private function consent(array $buyer, string $path): ?BuyerConsent
    {
        if (! array_key_exists('consent', $buyer)) {
            return null;
        }

        $consent = WireInput::object($buyer['consent'], $path . '/consent');

        return new BuyerConsent($this->style->richConsent ? $this->richPurposes($consent, $path) : $this->legacyPurposes($consent, $path));
    }

    /**
     * @param array<string, mixed> $consent
     *
     * @return list<ConsentPurpose>
     */
    private function richPurposes(array $consent, string $path): array
    {
        $purposes = [];
        foreach ($consent as $key => $entry) {
            $at = $path . '/consent/' . $key;
            $entry = WireInput::object($entry, $at);
            $purposes[] = new ConsentPurpose(
                (string) $key,
                WireInput::bool($entry, 'granted', $at),
                WireInput::optString($entry, 'source', $at),
                WireInput::optString($entry, 'description', $at),
                $this->links($entry, $at),
                WireInput::optObject($entry, 'segments', $at) ?? [],
            );
        }

        return $purposes;
    }

    /**
     * @param array<string, mixed> $entry
     *
     * @return list<Link>
     */
    private function links(array $entry, string $path): array
    {
        $links = [];
        foreach (WireInput::list($entry['links'] ?? [], $path . '/links') as $index => $raw) {
            $at = $path . '/links/' . $index;
            $link = WireInput::object($raw, $at);
            $links[] = new Link(WireInput::string($link, 'type', $at), WireInput::string($link, 'url', $at), WireInput::optString($link, 'title', $at));
        }

        return $links;
    }

    /**
     * @param array<string, mixed> $consent
     *
     * @return list<ConsentPurpose>
     */
    private function legacyPurposes(array $consent, string $path): array
    {
        $purposes = [];
        foreach (self::LEGACY_PURPOSES as $key) {
            if (array_key_exists($key, $consent)) {
                $purposes[] = new ConsentPurpose($key, WireInput::bool($consent, $key, $path . '/consent'));
            }
        }

        return $purposes;
    }
}
