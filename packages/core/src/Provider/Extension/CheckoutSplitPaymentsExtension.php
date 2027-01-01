<?php

declare(strict_types=1);

namespace Ucp\Sdk\Provider\Extension;

use Ucp\Sdk\Domain\Checkout\CheckoutCompleteCommand;
use Ucp\Sdk\Domain\Checkout\CheckoutCreateCommand;
use Ucp\Sdk\Domain\Checkout\CheckoutUpdateCommand;
use Ucp\Sdk\Domain\Checkout\Payment;
use Ucp\Sdk\Domain\Checkout\SplitPaymentConfig;
use Ucp\Sdk\Enum\UcpCapability;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * Enforces the shape of a payment that uses more than one instrument.
 *
 * One instrument is always fine. Several need `dev.ucp.common.payment.split_payments` to have been
 * negotiated and, if the business publishes `allowed_combinations`, the instrument types have to fit
 * one of them. When the stored session is known, the stated amounts must not exceed the checkout
 * total, and must reach it when every instrument states one.
 *
 * An instrument without an `amount` is an open-amount instrument: the provider works out its
 * contribution in array order, up to what remains of the total, and reports it as the response
 * `amount`. Zero is a valid contribution.
 */
final class CheckoutSplitPaymentsExtension implements CheckoutExtensionInterface
{
    public function __construct(private readonly ?SplitPaymentConfig $config = null)
    {
    }

    public function guard(object $command, ?StoredCheckout $stored, RequestContext $context): void
    {
        $payment = $this->payment($command);
        if ($payment === null || count($payment->instruments) < 2) {
            return;
        }

        if (! CheckoutNegotiation::isNegotiated($context, UcpCapability::PaymentSplitPayments)) {
            throw $this->invalid('Several payment instruments need the split_payments capability to be negotiated.');
        }

        $this->assertStatedAmounts($payment, $stored);

        if ($this->config !== null && ! $this->config->allows($payment->instruments)) {
            throw $this->invalid('The instrument types are not an allowed combination.', '/payment/instruments');
        }
    }

    private function payment(object $command): ?Payment
    {
        return $command instanceof CheckoutCreateCommand || $command instanceof CheckoutUpdateCommand || $command instanceof CheckoutCompleteCommand
            ? $command->payment
            : null;
    }

    /**
     * Reads the stored session only here, so a single-instrument payment never loads it.
     */
    private function assertStatedAmounts(Payment $payment, ?StoredCheckout $stored): void
    {
        $total = $stored === null ? null : $this->total($stored->wire());
        if ($total === null) {
            return;
        }

        $sum = 0;
        $hasOpenAmount = false;
        foreach ($payment->instruments as $instrument) {
            $sum += $instrument->amount ?? 0;
            $hasOpenAmount = $hasOpenAmount || $instrument->amount === null;
        }

        if ($sum > $total || ($sum < $total && ! $hasOpenAmount)) {
            throw $this->invalid(sprintf('The instrument amounts add up to %d, the checkout total is %d.', $sum, $total), '/payment/instruments');
        }
    }

    /**
     * @param array<array-key, mixed> $current
     */
    private function total(array $current): ?int
    {
        $totals = $current['totals'] ?? [];
        if (! is_array($totals)) {
            return null;
        }

        foreach ($totals as $total) {
            if (is_array($total) && ($total['type'] ?? null) === 'total' && is_int($total['amount'] ?? null)) {
                return $total['amount'];
            }
        }

        return null;
    }

    private function invalid(string $message, ?string $path = null): UcpProtocolException
    {
        return new UcpProtocolException(
            ProtocolErrorCode::InvalidRequest,
            $message,
            null,
            null,
            $path === null ? [] : [['path' => $path, 'content' => $message]],
        );
    }
}
