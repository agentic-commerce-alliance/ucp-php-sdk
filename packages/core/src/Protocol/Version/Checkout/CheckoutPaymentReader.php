<?php

declare(strict_types=1);

namespace Ucp\Sdk\Protocol\Version\Checkout;

use Ucp\Sdk\Domain\Checkout\Payment;
use Ucp\Sdk\Domain\Checkout\PaymentInstrument;
use Ucp\Sdk\Domain\Checkout\PaymentInstrumentDisplay;
use Ucp\Sdk\Domain\Common\Address;
use Ucp\Sdk\Protocol\Version\Shared\WireInput;

/**
 * Reads the request `payment` object. The credential is kept exactly as sent: under AP2 it holds
 * the `payment_mandate` the payment handler verifies.
 */
final class CheckoutPaymentReader
{
    private const INSTRUMENT_KEYS = ['id', 'handler_id', 'type', 'credential', 'display', 'billing_address', 'selected', 'amount', 'network'];

    public function __construct(private readonly CheckoutWireStyle $style)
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
            $this->style->terms ? WireInput::optionalString($payment, 'selected_term_id', '/payment') : null,
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    private function instrument(array $raw, string $path): PaymentInstrument
    {
        return new PaymentInstrument(
            WireInput::nonEmptyString($raw, 'id', $path),
            WireInput::nonEmptyString($raw, 'handler_id', $path),
            WireInput::nonEmptyString($raw, 'type', $path),
            WireInput::optionalObject($raw, 'credential', $path),
            $this->display($raw, $path),
            $this->address($raw, $path),
            WireInput::optionalBool($raw, 'selected', $path),
            $this->style->splitPayments ? WireInput::optionalInt($raw, 'amount', $path) : null,
            WireInput::optionalString($raw, 'network', $path),
            array_diff_key($raw, array_flip(self::INSTRUMENT_KEYS)),
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    private function display(array $raw, string $path): ?PaymentInstrumentDisplay
    {
        $display = WireInput::optionalObject($raw, 'display', $path);
        if ($display === null) {
            return null;
        }

        $path .= '/display';

        return new PaymentInstrumentDisplay(
            WireInput::optionalString($display, 'brand', $path),
            WireInput::optionalString($display, 'last_digits', $path),
            WireInput::optionalInt($display, 'expiry_month', $path),
            WireInput::optionalInt($display, 'expiry_year', $path),
            WireInput::optionalString($display, 'card_art', $path),
            array_diff_key($display, array_flip(['brand', 'last_digits', 'expiry_month', 'expiry_year', 'card_art'])),
        );
    }

    /**
     * @param array<string, mixed> $raw
     */
    private function address(array $raw, string $path): ?Address
    {
        $address = WireInput::optionalObject($raw, 'billing_address', $path);
        if ($address === null) {
            return null;
        }

        $path .= '/billing_address';

        return new Address(
            WireInput::optionalString($address, 'street_address', $path),
            WireInput::optionalString($address, 'extended_address', $path),
            WireInput::optionalString($address, 'address_locality', $path),
            WireInput::optionalString($address, 'address_region', $path),
            WireInput::optionalString($address, 'address_country', $path),
            WireInput::optionalString($address, 'postal_code', $path),
            WireInput::optionalString($address, 'first_name', $path),
            WireInput::optionalString($address, 'last_name', $path),
            WireInput::optionalString($address, 'phone_number', $path),
            WireInput::optionalString($address, 'company', $path),
        );
    }
}
