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
 * negotiated; then each carries its `amount`, the amounts add up to the checkout total (when the
 * stored session is known) and, if the business publishes `allowed_combinations`, the instrument
 * types fit one of them.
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

        foreach ($payment->instruments as $index => $instrument) {
            if ($instrument->amount === null) {
                throw $this->invalid(sprintf('Instrument "%s" needs an amount when the payment is split.', $instrument->id), '/payment/instruments/' . $index . '/amount');
            }
        }

        $this->assertSum($payment, $stored);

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
    private function assertSum(Payment $payment, ?StoredCheckout $stored): void
    {
        $total = $stored === null ? null : $this->total($stored->wire());
        if ($total === null) {
            return;
        }

        $sum = array_sum(array_map(static fn ($instrument): int => $instrument->amount ?? 0, $payment->instruments));
        if ($sum !== $total) {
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
