<?php

declare(strict_types=1);

namespace Ucp\Example\Merchant\Provider;

use Ucp\Sdk\Domain\Checkout\Checkout;
use Ucp\Sdk\Domain\Checkout\PaymentHandlerDescriptor;
use Ucp\Sdk\Domain\Checkout\PaymentInstrument;
use Ucp\Sdk\Domain\Checkout\PaymentOutcome;
use Ucp\Sdk\Domain\Checkout\PaymentOutcomeStatus;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Provider\PaymentHandlerInterface;

/**
 * Synthetic digital wallet payment handler (`dev.ucp.demo.wallet`) for multi-handler discovery
 * and split-payment testing (#270, #277).
 */
final readonly class DemoWalletPaymentHandler implements PaymentHandlerInterface
{
    public const HANDLER_NAME = 'dev.ucp.demo.wallet';

    public const HANDLER_ID = 'demo_wallet';

    public function descriptor(RequestContext $context): PaymentHandlerDescriptor
    {
        return new PaymentHandlerDescriptor(
            self::HANDLER_NAME,
            self::HANDLER_ID,
            $context->requirePack()->version()->value,
            config: ['wallet_type' => 'demo_pay'],
        );
    }

    public function supports(PaymentInstrument $instrument): bool
    {
        return $instrument->handlerId === self::HANDLER_ID
            || $instrument->handlerId === self::HANDLER_NAME
            || $instrument->type === 'wallet';
    }

    public function process(Checkout $checkout, PaymentInstrument $instrument, RequestContext $context): PaymentOutcome
    {
        $token = is_string($instrument->credential['token'] ?? null) ? $instrument->credential['token'] : '';

        if (str_contains(strtolower($token), 'decline')) {
            return new PaymentOutcome(PaymentOutcomeStatus::Declined);
        }

        return new PaymentOutcome(PaymentOutcomeStatus::Captured, reference: 'txn_wallet_' . bin2hex(random_bytes(4)));
    }
}
