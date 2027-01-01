<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\Checkout;

use Ucp\Sdk\Domain\Common\Buyer;
use Ucp\Sdk\Domain\Common\BuyerConsent;
use Ucp\Sdk\Domain\Common\JsonObject;
use Ucp\Sdk\Domain\Common\Link;

final class CheckoutBuyerWriter
{
    public function __construct(private readonly CheckoutWireStyle $style)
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

        return $wire + $buyer->extensions;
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

            $entry = $this->entry($purpose->granted, $purpose->source, $purpose->description, $purpose->links);

            if ($purpose->segments !== []) {
                $segments = [];
                foreach ($purpose->segments as $segment) {
                    $segments[$segment->key] = $this->entry($segment->granted, $segment->source, $segment->description, $segment->links);
                }

                $entry['segments'] = $segments;
            }

            $wire[$purpose->key] = $entry;
        }

        return new JsonObject($wire);
    }

    /**
     * The members a `consent_purpose` and a `consent_segment` share.
     *
     * @param list<Link> $links
     *
     * @return array<string, mixed>
     */
    private function entry(bool $granted, ?string $source, ?string $description, array $links): array
    {
        $entry = ['granted' => $granted];
        foreach (['source' => $source, 'description' => $description] as $key => $value) {
            if ($value !== null) {
                $entry[$key] = $value;
            }
        }

        if ($links !== []) {
            $entry['links'] = array_map(static fn (Link $link): array => array_filter(
                ['id' => $link->id, 'type' => $link->type, 'url' => $link->url, 'title' => $link->title],
                static fn (?string $value): bool => $value !== null,
            ), $links);
        }

        return $entry;
    }
}
