<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\Checkout;

use Ucp\Sdk\Domain\Checkout\Buyer;
use Ucp\Sdk\Domain\Checkout\BuyerConsent;
use Ucp\Sdk\Domain\Checkout\Link;
use Ucp\Sdk\Domain\Common\JsonObject;

final readonly class CheckoutBuyerWriter
{
    public function __construct(private CheckoutWireStyle $style)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function write(Buyer $buyer): array
    {
        $wire = array_filter([
            'first_name' => $buyer->firstName,
            'last_name' => $buyer->lastName,
            'email' => $buyer->email,
            'phone_number' => $buyer->phoneNumber,
        ], static fn (?string $value): bool => $value !== null);

        if ($buyer->consent !== null) {
            $wire['consent'] = $this->consent($buyer->consent);
        }

        return $wire + $buyer->extra;
    }

    private function consent(BuyerConsent $consent): JsonObject
    {
        $wire = [];
        foreach ($consent->purposes as $purpose) {
            if (! $this->style->richConsent) {
                if (in_array($purpose->key, CheckoutBuyerReader::LEGACY_PURPOSES, true)) {
                    $wire[$purpose->key] = $purpose->granted;
                }

                continue;
            }

            $entry = ['granted' => $purpose->granted];
            foreach (['source' => $purpose->source, 'description' => $purpose->description] as $key => $value) {
                if ($value !== null) {
                    $entry[$key] = $value;
                }
            }

            if ($purpose->links !== []) {
                $entry['links'] = array_map(static fn (Link $link): array => array_filter(
                    ['type' => $link->type, 'url' => $link->url, 'title' => $link->title],
                    static fn (?string $value): bool => $value !== null,
                ), $purpose->links);
            }

            if ($purpose->segments !== []) {
                $entry['segments'] = $purpose->segments;
            }

            $wire[$purpose->key] = $entry;
        }

        return new JsonObject($wire);
    }
}
