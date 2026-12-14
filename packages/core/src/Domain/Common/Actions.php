<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Common;

/**
 * The `actions` member of cart, checkout and catalog responses (`common/types/actions.json`): a map
 * from a reverse-DNS action key to the instances the business offers for it.
 */
final class Actions
{
    public const DEVICE_DATA_COLLECTION = 'dev.ucp.common.payment.device_data_collection';
    public const THREE_DS_CHALLENGE = 'dev.ucp.common.payment.three_ds_challenge';

    /**
     * @param array<string, list<ActionInstance>> $byKey
     */
    public function __construct(public readonly array $byKey = [])
    {
        foreach ($byKey as $key => $instances) {
            if (trim((string) $key) === '') {
                throw new \InvalidArgumentException('An action needs a key.');
            }

            if ($instances === []) {
                throw new \InvalidArgumentException(sprintf('Action "%s" needs at least one instance.', $key));
            }
        }
    }

    /**
     * 3DS2 Device Data Collection: the platform loads `$url` for the instrument and then continues.
     */
    public static function deviceDataCollection(string $id, string $paymentInstrumentId, string $url): self
    {
        return new self([self::DEVICE_DATA_COLLECTION => [new ActionInstance($id, ['payment_instrument_id' => $paymentInstrumentId, 'url' => $url])]]);
    }

    /**
     * 3DS2 challenge: the buyer completes the issuer challenge at `$url`.
     */
    public static function threeDsChallenge(string $id, string $paymentInstrumentId, string $url): self
    {
        return new self([self::THREE_DS_CHALLENGE => [new ActionInstance($id, ['payment_instrument_id' => $paymentInstrumentId, 'url' => $url])]]);
    }

    public function isEmpty(): bool
    {
        return $this->byKey === [];
    }
}
