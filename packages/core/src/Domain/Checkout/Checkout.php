<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Checkout;

use Ucp\Sdk\Domain\Cart\Discounts;
use Ucp\Sdk\Domain\Common\Actions;
use Ucp\Sdk\Domain\Common\Attribution;
use Ucp\Sdk\Domain\Common\Buyer;
use Ucp\Sdk\Domain\Common\Context;
use Ucp\Sdk\Domain\Common\EmbeddedSession;
use Ucp\Sdk\Domain\Common\LineItem;
use Ucp\Sdk\Domain\Common\Link;
use Ucp\Sdk\Domain\Common\Message;
use Ucp\Sdk\Domain\Common\Policy;
use Ucp\Sdk\Domain\Common\Signals;
use Ucp\Sdk\Domain\Common\Total;

/**
 * A checkout session in the version-neutral form the host's provider returns. The protocol pack's
 * codec turns it into the wire shape of the negotiated version.
 *
 * `$discounts` is the discount extension's `discounts` object, typed as on the cart. Members other
 * capabilities add (`fulfillment` and the rest) travel in `$extensions`, keyed by their wire name,
 * and are written through unchanged; `discounts` is not one of them.
 */
final class Checkout
{
    /**
     * @param list<LineItem>            $lineItems
     * @param list<Total>               $totals
     * @param list<Link>                $links
     * @param list<Message>             $messages
     * @param list<Policy>              $policies   written on 2026-08-25 only; 2026-04-08 has no `policies`
     * @param OrderConfirmation|null    $order      the order, once one exists
     * @param array<string, mixed>      $extensions other capabilities' members, by wire name
     * @param Discounts|null            $discounts  `discounts` (codes and applied discounts), when the
     *                                              discount extension is in play
     * @param EmbeddedSession|null      $embedded   the embedded binding for this session; null keeps it
     *                                              redirect-only. Needs `$continueUrl`, the URL the
     *                                              host embeds
     */
    public function __construct(
        public readonly string $id,
        public readonly CheckoutStatus $status,
        public readonly string $currency,
        public readonly array $lineItems,
        public readonly array $totals,
        public readonly array $links,
        public readonly ?Buyer $buyer = null,
        public readonly ?Context $context = null,
        public readonly ?Signals $signals = null,
        public readonly ?Attribution $attribution = null,
        public readonly ?Actions $actions = null,
        public readonly array $messages = [],
        public readonly array $policies = [],
        public readonly ?string $expiresAt = null,
        public readonly ?string $continueUrl = null,
        public readonly ?Payment $payment = null,
        public readonly ?OrderConfirmation $order = null,
        public readonly ?Ap2Data $ap2 = null,
        public readonly array $extensions = [],
        public readonly ?Discounts $discounts = null,
        public readonly ?EmbeddedSession $embedded = null,
    ) {
        if (trim($id) === '' || trim($currency) === '') {
            throw new \InvalidArgumentException('A checkout needs an id and a currency.');
        }

        if (array_key_exists('discounts', $extensions)) {
            throw new \InvalidArgumentException('Pass discounts as Checkout::$discounts, not in $extensions.');
        }

        if ($status === CheckoutStatus::RequiresEscalation && ($continueUrl === null || $continueUrl === '')) {
            throw new \InvalidArgumentException('A checkout in requires_escalation needs a continue_url.');
        }

        if ($embedded !== null && ($continueUrl === null || $continueUrl === '')) {
            throw new \InvalidArgumentException('An embedded checkout needs a continue_url to embed.');
        }
    }
}
