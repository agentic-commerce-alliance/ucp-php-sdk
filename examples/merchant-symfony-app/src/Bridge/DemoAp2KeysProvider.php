<?php

declare(strict_types=1);

namespace Ucp\Example\Merchant\Bridge;

use Ucp\Sdk\Domain\Profile\PlatformProfile;
use Ucp\Sdk\Domain\Security\ManagedSigningKey;
use Ucp\Sdk\Enum\SignatureAlgorithm;
use Ucp\Sdk\Error\ProtocolErrorCode;
use Ucp\Sdk\Error\UcpProtocolException;
use Ucp\Sdk\Kernel\RequestContext;
use Ucp\Sdk\Provider\Extension\CheckoutAp2KeysInterface;
use Ucp\Sdk\Repository\ManagedSigningKeyRepositoryInterface;
use Ucp\Sdk\Repository\Record\SigningKeyStatus;
use Ucp\Sdk\Service\SigningKeyManagerInterface;

/**
 * Supplies active & published signing keys from the SDK's managed key repository and platform
 * verification keys from the negotiated agent profile so `Ap2MandateModule` can sign
 * `ap2.merchant_authorization` and verify `payment_mandate` tokens.
 */
final class DemoAp2KeysProvider implements CheckoutAp2KeysInterface
{
    public function __construct(
        private readonly ManagedSigningKeyRepositoryInterface $keys,
        private readonly SigningKeyManagerInterface $keyManager,
    ) {
    }

    public function signingKey(RequestContext $context): ManagedSigningKey
    {
        foreach ($this->keys->active($context->config->tenantId) as $record) {
            if ($record->status === SigningKeyStatus::Active) {
                $algorithm = SignatureAlgorithm::from($record->algorithm);

                return new ManagedSigningKey($record->kid, $algorithm, $record->publicKeyPem, $record->privateKeyPem, $record->status->value);
            }
        }

        throw new UcpProtocolException(ProtocolErrorCode::InternalError, 'No active signing key is available for AP2 merchant_authorization.');
    }

    public function businessKeys(RequestContext $context): array
    {
        $result = [];

        foreach ($this->keys->active($context->config->tenantId) as $record) {
            $algorithm = SignatureAlgorithm::tryFrom($record->algorithm);

            if ($algorithm !== null) {
                $result[] = $this->keyManager->toPublicKey(new ManagedSigningKey($record->kid, $algorithm, $record->publicKeyPem, $record->privateKeyPem, $record->status->value));
            }
        }

        return $result;
    }

    public function platformKeys(RequestContext $context): array
    {
        $profile = $context->attribute(RequestContext::ATTR_PLATFORM_PROFILE);

        return $profile instanceof PlatformProfile ? $profile->keys->keys : [];
    }
}
