<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\Checkout;

use Ucp\Sdk\Domain\Checkout\Payment;
use Ucp\Sdk\Domain\Checkout\PaymentInstrument;
use Ucp\Sdk\Domain\Checkout\PaymentInstrumentDisplay;
use Ucp\Sdk\Domain\Checkout\PostalAddress;

/**
 * Reads the request `payment` object. The credential is kept exactly as sent: under AP2 it holds
 * the `payment_mandate` the payment handler verifies.
 */
final readonly class CheckoutPaymentReader
{
    private const INSTRUMENT_KEYS = ['id', 'handler_id', 'type', 'credential', 'display', 'billing_address', 'selected', 'amount', 'network'];

    public function __construct(private CheckoutWireStyle $style)
    {
    }

    /**
     * @param array<string, mixed> $parent
     */
    public function read(array $parent, bool $required): ?Payment
    {
        if (! array_key_exists('payment', $parent)) {
            if ($required) {
                throw WireInput::fail('/payment', '"payment" is required.');
            }

            return null;
        }

        $payment = WireInput::object($parent['payment'], '/payment');
        $instruments = [];
        foreach (WireInput::list($payment['instruments'] ?? [], '/payment/instruments') as $index => $raw) {
            $instruments[] = $this->instrument(WireInput::object($raw, '/payment/instruments/' . $index), '/payment/instruments/' . $index);
        }

        return new Payment(
            $instruments,
            [],
            $this->style->terms ? WireInput::optString($payment, 'selected_term_id', '/payment') : null,
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    private function instrument(array $raw, string $path): PaymentInstrument
    {
        return new PaymentInstrument(
            WireInput::string($raw, 'id', $path),
            WireInput::string($raw, 'handler_id', $path),
            WireInput::string($raw, 'type', $path),
            WireInput::optObject($raw, 'credential', $path),
            $this->display($raw, $path),
            $this->address($raw, $path),
            WireInput::optBool($raw, 'selected', $path),
            $this->style->splitPayments ? WireInput::optInt($raw, 'amount', $path) : null,
            WireInput::optString($raw, 'network', $path),
            array_diff_key($raw, array_flip(self::INSTRUMENT_KEYS)),
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    private function display(array $raw, string $path): ?PaymentInstrumentDisplay
    {
        $display = WireInput::optObject($raw, 'display', $path);
        if ($display === null) {
            return null;
        }

        $path .= '/display';

        return new PaymentInstrumentDisplay(
            WireInput::optString($display, 'brand', $path),
            WireInput::optString($display, 'last_digits', $path),
            WireInput::optInt($display, 'expiry_month', $path),
            WireInput::optInt($display, 'expiry_year', $path),
            WireInput::optString($display, 'card_art', $path),
            array_diff_key($display, array_flip(['brand', 'last_digits', 'expiry_month', 'expiry_year', 'card_art'])),
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    private function address(array $raw, string $path): ?PostalAddress
    {
        $address = WireInput::optObject($raw, 'billing_address', $path);
        if ($address === null) {
            return null;
        }

        $path .= '/billing_address';

        return new PostalAddress(
            WireInput::optString($address, 'extended_address', $path),
            WireInput::optString($address, 'street_address', $path),
            WireInput::optString($address, 'address_locality', $path),
            WireInput::optString($address, 'address_region', $path),
            WireInput::optString($address, 'address_country', $path),
            WireInput::optString($address, 'postal_code', $path),
            WireInput::optString($address, 'first_name', $path),
            WireInput::optString($address, 'last_name', $path),
            WireInput::optString($address, 'phone_number', $path),
        );
    }
}
