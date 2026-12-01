<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Checkout;

/**
 * One outstanding action of a checkout (`common/types/actions.json#/$defs/instance`): something the
 * platform must do before the checkout can move on, defined by an extension.
 *
 * The spec keys actions by a reverse-DNS type in a map, `actions[type] = [instance, ...]`; the type
 * is therefore a property of the map entry and held here so one `Action` is self-describing.
 */
final class Action
{
    public const DEVICE_DATA_COLLECTION = 'dev.ucp.common.payment.device_data_collection';
    public const THREE_DS_CHALLENGE = 'dev.ucp.common.payment.three_ds_challenge';

    /**
     * @param array<string, mixed> $config extension-defined configuration
     */
    public function __construct(
        public readonly string $type,
        public readonly string $id,
        public readonly array $config = [],
    ) {
        if (trim($type) === '' || trim($id) === '') {
            throw new \InvalidArgumentException('An action needs a type and an id.');
        }
    }

    /**
     * 3DS2 Device Data Collection: the platform loads `$url` for the instrument and then continues.
     */
    public static function deviceDataCollection(string $id, string $paymentInstrumentId, string $url): self
    {
        return new self(self::DEVICE_DATA_COLLECTION, $id, ['payment_instrument_id' => $paymentInstrumentId, 'url' => $url]);
    }

    /**
     * 3DS2 challenge: the buyer completes the issuer challenge at `$url`.
     */
    public static function threeDsChallenge(string $id, string $paymentInstrumentId, string $url): self
    {
        return new self(self::THREE_DS_CHALLENGE, $id, ['payment_instrument_id' => $paymentInstrumentId, 'url' => $url]);
    }
}
