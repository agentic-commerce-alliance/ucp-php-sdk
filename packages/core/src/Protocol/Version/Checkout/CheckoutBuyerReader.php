<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\Checkout;

use Ucp\Sdk\Domain\Common\Buyer;
use Ucp\Sdk\Domain\Common\BuyerConsent;
use Ucp\Sdk\Domain\Common\ConsentPurpose;
use Ucp\Sdk\Domain\Common\ConsentSegment;
use Ucp\Sdk\Domain\Common\Link;
use Ucp\Sdk\Protocol\Version\Shared\WireInput;

/**
 * Reads `buyer`, including `buyer.consent` in either version's shape.
 */
final class CheckoutBuyerReader
{
    public const LEGACY_PURPOSES = ['analytics', 'preferences', 'marketing', 'sale_of_data'];

    public function __construct(private readonly CheckoutWireStyle $style)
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
            WireInput::optionalString($buyer, 'first_name', $path),
            WireInput::optionalString($buyer, 'last_name', $path),
            WireInput::optionalString($buyer, 'email', $path),
            WireInput::optionalString($buyer, 'phone_number', $path),
            WireInput::remainder($buyer, ['first_name', 'last_name', 'email', 'phone_number', 'consent']),
            $this->consent($buyer, $path),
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
                WireInput::requiredBool($entry, 'granted', $at),
                WireInput::optionalString($entry, 'source', $at),
                WireInput::optionalString($entry, 'description', $at),
                $this->links($entry, $at),
                $this->segments($entry, $at),
            );
        }

        return $purposes;
    }

    /**
     * @param array<string, mixed> $entry
     *
     * @return list<ConsentSegment>
     */
    private function segments(array $entry, string $path): array
    {
        $segments = [];
        foreach (WireInput::optionalObject($entry, 'segments', $path) ?? [] as $key => $raw) {
            $at = $path . '/segments/' . $key;
            $segment = WireInput::object($raw, $at);
            $segments[] = new ConsentSegment(
                (string) $key,
                WireInput::requiredBool($segment, 'granted', $at),
                WireInput::optionalString($segment, 'source', $at),
                WireInput::optionalString($segment, 'description', $at),
                $this->links($segment, $at),
            );
        }

        return $segments;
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
            $links[] = new Link(
                WireInput::nonEmptyString($link, 'type', $at),
                WireInput::nonEmptyString($link, 'url', $at),
                WireInput::optionalString($link, 'title', $at),
                WireInput::optionalString($link, 'id', $at),
            );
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
                $purposes[] = new ConsentPurpose($key, WireInput::requiredBool($consent, $key, $path . '/consent'));
            }
        }

        return $purposes;
    }
}
