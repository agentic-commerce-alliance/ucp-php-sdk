<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Cart;

use Ucp\Sdk\Domain\Common\Actions;
use Ucp\Sdk\Domain\Common\Attribution;
use Ucp\Sdk\Domain\Common\Buyer;
use Ucp\Sdk\Domain\Common\Context;
use Ucp\Sdk\Domain\Common\LineItem;
use Ucp\Sdk\Domain\Common\Link;
use Ucp\Sdk\Domain\Common\Message;
use Ucp\Sdk\Domain\Common\Policy;
use Ucp\Sdk\Domain\Common\Signals;
use Ucp\Sdk\Domain\Common\Total;

/**
 * A cart as the business returns it. `$actions` and `$policies` exist from 2026-08-25 on; the
 * 2026-04-08 codec leaves them out.
 */
final class Cart
{
    /**
     * @param list<LineItem> $lineItems
     * @param list<Total>    $totals
     * @param list<Message>  $messages
     * @param list<Link>     $links
     * @param list<Policy>   $policies
     */
    public function __construct(
        public readonly string $id,
        public readonly array $lineItems,
        public readonly string $currency,
        public readonly array $totals,
        public readonly ?Context $context = null,
        public readonly ?Signals $signals = null,
        public readonly ?Attribution $attribution = null,
        public readonly ?Buyer $buyer = null,
        public readonly ?Discounts $discounts = null,
        public readonly ?Actions $actions = null,
        public readonly array $messages = [],
        public readonly array $links = [],
        public readonly array $policies = [],
        public readonly ?string $continueUrl = null,
        public readonly ?\DateTimeImmutable $expiresAt = null,
    ) {
        if (trim($id) === '') {
            throw new \InvalidArgumentException('A cart needs an id.');
        }
    }

    /**
     * The same cart carrying the discounts a discount provider resolved for it.
     */
    public function withDiscounts(Discounts $discounts): self
    {
        return new self(
            $this->id,
            $this->lineItems,
            $this->currency,
            $this->totals,
            $this->context,
            $this->signals,
            $this->attribution,
            $this->buyer,
            $discounts,
            $this->actions,
            $this->messages,
            $this->links,
            $this->policies,
            $this->continueUrl,
            $this->expiresAt,
        );
    }
}
