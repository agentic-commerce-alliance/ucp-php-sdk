<?php

declare(strict_types=1);

namespace Ucp\Example\Merchant\Provider;

use Ucp\Sdk\Domain\Checkout\AvailablePaymentInstrument;
use Ucp\Sdk\Domain\Checkout\Checkout;
use Ucp\Sdk\Domain\Checkout\PaymentHandlerDescriptor;
use Ucp\Sdk\Domain\Checkout\PaymentInstrument;
use Ucp\Sdk\Domain\Checkout\PaymentOutcome;
use Ucp\Sdk\Domain\Checkout\PaymentOutcomeStatus;
use Ucp\Sdk\Domain\Common\Actions;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Provider\PaymentProcessorInterface;

/**
 * Synthetic card payment handler (`dev.ucp.demo.card`) demonstrating:
 * - `ucp.payment_handlers` publication (#270)
 * - 3DS2 challenge trigger via `actions[]` when credential token contains `3ds2` (#275)
 * - Deterministic decline when credential token contains `decline`
 */
final class DemoCardPaymentHandler implements PaymentProcessorInterface
{
    public const HANDLER_NAME = 'dev.ucp.demo.card';

    public const HANDLER_ID = 'demo_card';

    public function descriptor(RequestContext $context): PaymentHandlerDescriptor
    {
        return new PaymentHandlerDescriptor(
            self::HANDLER_NAME,
            self::HANDLER_ID,
            $context->requirePack()->version()->value,
            config: [
                'supported_networks' => ['visa', 'mastercard', 'amex'],
                'supports_3ds2' => true,
            ],
            availableInstruments: [new AvailablePaymentInstrument('card')],
        );
    }

    public function supports(PaymentInstrument $instrument): bool
    {
        return $instrument->handlerId === self::HANDLER_ID
            || $instrument->handlerId === self::HANDLER_NAME
            || $instrument->type === 'card';
    }

    public function process(Checkout $checkout, PaymentInstrument $instrument, RequestContext $context): PaymentOutcome
    {
        $token = is_string($instrument->credential['token'] ?? null) ? $instrument->credential['token'] : '';

        if (str_contains(strtolower($token), 'decline')) {
            return new PaymentOutcome(PaymentOutcomeStatus::Declined);
        }

        if (str_contains(strtolower($token), '3ds2')) {
            $base = rtrim($context->config->protocol->baseUri, '/');
            $actionId = 'act_3ds_' . substr(hash('sha256', $checkout->id . ':' . $instrument->id), 0, 10);
            $url = $base . '/ucp/embedded/payment-action/' . rawurlencode($actionId);

            return new PaymentOutcome(
                PaymentOutcomeStatus::RequiresAction,
                Actions::threeDsChallenge($actionId, $instrument->id, $url),
            );
        }

        return new PaymentOutcome(PaymentOutcomeStatus::Captured, reference: 'txn_card_' . bin2hex(random_bytes(4)));
    }
}
