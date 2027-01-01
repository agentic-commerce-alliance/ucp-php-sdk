<?php

declare(strict_types=1);

namespace Ucp\Sdk\Domain\Checkout;

/**
 * `config` of the `dev.ucp.common.payment.split_payments` business capability
 * (`business_split_payments_config.json`): each entry of `allowedCombinations` is one permitted
 * shape of a split, expressed as instrument groups.
 */
final class SplitPaymentConfig
{
    /**
     * @param list<list<InstrumentGroup>> $allowedCombinations
     */
    public function __construct(public readonly array $allowedCombinations)
    {
        if ($allowedCombinations === []) {
            throw new \InvalidArgumentException('Split payments need at least one allowed combination.');
        }
    }

    /**
     * Whether the instruments' types fit one allowed combination: every group's count is within its
     * min and max, and no instrument is left outside every group.
     *
     * @param list<PaymentInstrument> $instruments
     */
    public function allows(array $instruments): bool
    {
        foreach ($this->allowedCombinations as $groups) {
            if ($this->fits($groups, $instruments)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param list<InstrumentGroup>   $groups
     * @param list<PaymentInstrument> $instruments
     */
    private function fits(array $groups, array $instruments): bool
    {
        $covered = 0;
        foreach ($groups as $group) {
            $count = count(array_filter($instruments, static fn (PaymentInstrument $instrument): bool => $group->admits($instrument->type)));
            if ($count < ($group->min ?? 0) || ($group->max !== null && $count > $group->max)) {
                return false;
            }
            $covered += $count;
        }

        return $covered >= count($instruments);
    }
}
