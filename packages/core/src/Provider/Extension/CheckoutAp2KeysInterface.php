<?php

declare(strict_types=1);

namespace Ucp\Sdk\Provider\Extension;

use Ucp\Sdk\Domain\Security\ManagedSigningKey;
use Ucp\Sdk\Domain\Security\PublicSigningKey;
use Ucp\Sdk\Kernel\RequestContext;

/**
 * The key material AP2 needs, supplied by whoever owns key storage and platform profiles.
 */
interface CheckoutAp2KeysInterface
{
    /**
     * The business's active key; signs `ap2.merchant_authorization`.
     */
    public function signingKey(RequestContext $context): ManagedSigningKey;

    /**
     * The business's published verification keys, including retired ones still in their grace period.
     *
     * @return list<PublicSigningKey>
     */
    public function businessKeys(RequestContext $context): array;

    /**
     * Keys of the platform that sent the request, from its profile `keys`. Empty when it has none.
     *
     * @return list<PublicSigningKey>
     */
    public function platformKeys(RequestContext $context): array;
}
