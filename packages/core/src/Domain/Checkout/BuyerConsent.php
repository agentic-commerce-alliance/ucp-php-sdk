<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Checkout;

/**
 * `buyer.consent` of the `dev.ucp.shopping.buyer_consent` capability, in the version-neutral form.
 */
final readonly class BuyerConsent
{
    /**
     * @param list<ConsentPurpose> $purposes
     */
    public function __construct(public array $purposes = [])
    {
    }
}
