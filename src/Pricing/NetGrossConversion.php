<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing;

use Rovexo\CbxCore\Pricing\Tax\CustomerTaxes;

/**
 * Gives a price as it was entered in the back office out net or gross, for the customer of this request.
 *
 * Prices are entered net (PriceDisplay::areEnteredNet() - gross on Magento where its setting says so). Asked the way
 * it was entered, a price goes out as it is. Asked the other way, the customer's tax in the price's tax class
 * (CustomerTaxes) is added, or taken off.
 *
 * Gross prices kept the same across the EU (OneStopShop, setting oss_keep_gross): a consumer abroad, taxed at their
 * country's rate, gets the net that makes the gross a consumer at home pays.
 *
 * This runs for every price of a page. PHP's own functions are written with a backslash (\round()), which spares
 * the lookup in this namespace.
 */
class NetGrossConversion
{
    public function __construct(protected PriceDisplay $display, protected CustomerTaxes $taxes)
    {
    }

    /**
     * @param float|int $price The price as entered in the back office, in any currency
     * @param bool $net If the price should come out net or gross
     * @param int $taxClassId The tax class the price is taxed in; 0 for none
     * @param int $productId The product the price belongs to (CustomerTaxes::getTaxes())
     * @return float|int The price itself where nothing is to do (KeptNumber), else a float
     */
    public function fromEntered(float|int $price, bool $net, int $taxClassId, int $productId = 0): float|int
    {
        $enteredNet = $this->display->areEnteredNet();

        if ($enteredNet && $taxClassId) {
            $factor = $this->taxes->getGrossKeepFactor($taxClassId);
            if ($factor != 1.0) {
                $price = \round($price * $factor, 4);
            }
        }

        if ($enteredNet === $net) {
            return $price;
        }

        $rate = $this->taxes->getRate($taxClassId, $productId);

        if ($enteredNet) {
            return $price + \round($price / 100 * $rate, 2);
        }

        // Tax amount is not rounded, because that will get us the right net from which you will
        // be able to get the right rounded tax amount and with that the matching and original gross amount.
        return \round($price - $price / (100 + $rate) * $rate, 3);
    }
}
