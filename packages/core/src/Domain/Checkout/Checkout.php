<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Checkout;

use Ucp\Sdk\Domain\Common\Buyer;
use Ucp\Sdk\Domain\Common\LineItem;
use Ucp\Sdk\Domain\Common\Link;
use Ucp\Sdk\Domain\Common\Message;
use Ucp\Sdk\Domain\Common\Total;

/**
 * A checkout session in the version-neutral form the host's provider returns. The protocol pack's
 * codec turns it into the wire shape of the negotiated version.
 *
 * Members other capabilities add (`fulfillment`, `discounts`, `ap2`-independent extensions) travel in
 * `$extensions`, keyed by their wire name, and are written through unchanged: this type models
 * what checkout and its payment extensions define and stays out of the other capabilities' shapes.
 */
final readonly class Checkout
{
    /**
     * @param list<LineItem>            $lineItems
     * @param list<Total>               $totals
     * @param list<Link>                $links
     * @param list<Message>     $messages
     * @param list<array<string, mixed>> $policies
     * @param array<string, mixed>|null $context
     * @param array<string, mixed>|null $signals
     * @param array<string, mixed>|null $attribution
     * @param array<string, mixed>|null $order      `order_confirmation` once an order exists
     * @param array<string, mixed>      $extensions other capabilities' members, by wire name
     */
    public function __construct(
        public string $id,
        public CheckoutStatus $status,
        public string $currency,
        public array $lineItems,
        public array $totals,
        public array $links,
        public ?Buyer $buyer = null,
        public ?array $context = null,
        public ?array $signals = null,
        public ?array $attribution = null,
        public ?Actions $actions = null,
        public array $messages = [],
        public array $policies = [],
        public ?string $expiresAt = null,
        public ?string $continueUrl = null,
        public ?Payment $payment = null,
        public ?array $order = null,
        public ?Ap2Data $ap2 = null,
        public array $extensions = [],
    ) {
        if (trim($id) === '' || trim($currency) === '') {
            throw new \InvalidArgumentException('A checkout needs an id and a currency.');
        }

        if ($status === CheckoutStatus::RequiresEscalation && ($continueUrl === null || $continueUrl === '')) {
            throw new \InvalidArgumentException('A checkout in requires_escalation needs a continue_url.');
        }
    }
}
