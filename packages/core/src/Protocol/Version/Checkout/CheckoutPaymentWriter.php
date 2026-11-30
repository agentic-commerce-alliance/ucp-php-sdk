<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\Checkout;

use Ucp\Sdk\Domain\Checkout\Payment;
use Ucp\Sdk\Domain\Checkout\PaymentInstrument;
use Ucp\Sdk\Domain\Checkout\PaymentTerm;
use Ucp\Sdk\Domain\Checkout\PostalAddress;
use Ucp\Sdk\Domain\Common\Description;

/**
 * Writes the response `payment` object. A credential is never echoed back: it is the platform's
 * secret to the business, not state the business reports.
 */
final readonly class CheckoutPaymentWriter
{
    public function __construct(private CheckoutWireStyle $style)
    {
    }

    /**
     * @return array<string, mixed>
     */
    public function write(Payment $payment): array
    {
        $wire = ['instruments' => array_map($this->instrument(...), $payment->instruments)];

        if ($this->style->terms) {
            if ($payment->terms !== []) {
                $wire['terms'] = array_map($this->term(...), $payment->terms);
            }

            if ($payment->selectedTermId !== null) {
                $wire['selected_term_id'] = $payment->selectedTermId;
            }
        }

        return $wire;
    }

    /**
     * @return array<string, mixed>
     */
    private function instrument(PaymentInstrument $instrument): array
    {
        $wire = ['id' => $instrument->id, 'handler_id' => $instrument->handlerId, 'type' => $instrument->type];

        $optional = [
            'selected' => $instrument->selected,
            'amount' => $this->style->splitPayments ? $instrument->amount : null,
            'network' => $instrument->network,
            'billing_address' => $instrument->billingAddress === null ? null : $this->address($instrument->billingAddress),
            'display' => $this->display($instrument),
        ];

        foreach ($optional as $key => $value) {
            if ($value !== null) {
                $wire[$key] = $value;
            }
        }

        return $wire + $instrument->extra;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function display(PaymentInstrument $instrument): ?array
    {
        $display = $instrument->display;
        if ($display === null || $display->isEmpty()) {
            return null;
        }

        $wire = array_filter([
            'brand' => $display->brand,
            'last_digits' => $display->lastDigits,
            'expiry_month' => $display->expiryMonth,
            'expiry_year' => $display->expiryYear,
            'card_art' => $display->cardArt,
        ], static fn (mixed $value): bool => $value !== null);

        return $wire + $display->extra;
    }

    /**
     * @return array<string, string>
     */
    private function address(PostalAddress $address): array
    {
        return array_filter([
            'extended_address' => $address->extendedAddress,
            'street_address' => $address->streetAddress,
            'address_locality' => $address->addressLocality,
            'address_region' => $address->addressRegion,
            'address_country' => $address->addressCountry,
            'postal_code' => $address->postalCode,
            'first_name' => $address->firstName,
            'last_name' => $address->lastName,
            'phone_number' => $address->phoneNumber,
        ], static fn (?string $value): bool => $value !== null);
    }

    /**
     * @return array<string, mixed>
     */
    private function term(PaymentTerm $term): array
    {
        $wire = ['id' => $term->id, 'title' => $term->title];
        if ($term->description !== null) {
            $wire['description'] = self::description($term->description);
        }

        $wire['schedules'] = array_map(static function ($schedule): array {
            $entry = ['id' => $schedule->id, 'type' => $schedule->type, 'description' => self::description($schedule->description)];
            if ($schedule->dueAt !== null) {
                $entry['due_at'] = $schedule->dueAt;
            }

            return $entry + ['amount' => $schedule->amount];
        }, $term->schedules);

        return $wire;
    }

    /**
     * `common/types/description.json`: an object of plain, html and markdown renderings.
     *
     * @return array<string, string>
     */
    private static function description(Description $description): array
    {
        return array_filter(['plain' => $description->plain, 'html' => $description->html, 'markdown' => $description->markdown], static fn (?string $value): bool => $value !== null);
    }
}
