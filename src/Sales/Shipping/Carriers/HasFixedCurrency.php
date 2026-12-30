<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Shipping\Carriers;

/**
 * A module whose carrier always answers in one currency. The back office then says before the first order that the
 * store has no exchange rate for it. Optional for a CarrierModule.
 */
interface HasFixedCurrency
{
    /** @return string ISO 4217 */
    public function getCurrency(): string;
}
