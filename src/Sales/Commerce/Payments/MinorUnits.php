<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Commerce\Payments;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * An amount in the currency's smallest unit, as payment providers and the agents' allowances count: cents, and
 * whole units for the currencies without decimals.
 *
 * A store replaces this class with `CbxCustom\Sales\Commerce\Payments\MinorUnits`.
 */
class MinorUnits
{
    /** The currencies that have no smaller unit */
    public const ZERO_DECIMAL = ['BIF', 'CLP', 'DJF', 'GNF', 'JPY', 'KMF', 'KRW', 'MGA', 'PYG', 'RWF', 'UGX', 'VND', 'VUV', 'XAF', 'XOF', 'XPF'];

    /**
     * @param string $currency ISO code, in capitals or not; '' counts in cents
     */
    #[LegacyName('Commerce2PaymentService::toMinor')]
    public function of(float $amount, string $currency = ''): int
    {
        if (\in_array(\strtoupper($currency), self::ZERO_DECIMAL, true)) {
            return (int) \round($amount);
        }

        return (int) \round($amount * 100);
    }
}
