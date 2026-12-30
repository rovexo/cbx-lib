<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Framework\Platform;

use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * How prices are entered and shown, and the currencies, where a shop that the host has of its own decides that
 * (Magento). A host without such a shop leaves it out: prices are entered net then, what a customer sees follows
 * their customer group, and the currencies are the ones of CBX.
 *
 * A currency is a record as CBX keeps its own: id, code (ISO 4217), title, symbol, multiplicator (the rate from the base
 * currency), base, default, published, ordering. Quotes and orders are kept in the base currency; both currencies have
 * the id 1 for that reason.
 */
interface HostPrices
{
    /**
     * @return bool Whether the owner enters prices without tax
     */
    public function arePricesEnteredNet(): bool;

    /**
     * @return bool Whether the storefront shows prices without tax
     */
    public function showsNetPrices(): bool;

    public function getBaseCurrency(): object;

    /**
     * @return object The currency the visitor of this request is looking at
     */
    #[LegacyName('ConfigboxCacheHelper::getMagentoCurrentCurrency')]
    public function getCurrentCurrency(): object;
}
