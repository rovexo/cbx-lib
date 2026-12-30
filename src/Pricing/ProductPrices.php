<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Pricing;

use Rovexo\CbxCore\Customer\Customers;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Platform\HostCommerce;
use Rovexo\CbxCore\Pricing\Currency\CurrencyContext;
use Rovexo\CbxCore\Pricing\Tax\CustomerTaxes;

/**
 * The prices of a product itself - its base price, regular and recurring, and its reference ("was") prices - for the
 * customer of this request, and what a cart position's net total comes to with the product's tax.
 *
 * A price is read from the product's pricing (ProductPricing); the customer
 * group's own price replaces the base price where the product has one. It goes out net or gross (NetGrossConversion)
 * and, where asked, in the request's currency (CurrencyContext).
 *
 * What comes back is a number as the store keeps it (KeptNumber): a float wherever something was worked out on it,
 * else the price as it is kept - a group's price as the form wrote it (90 for 90.00), the whole number 0 for a
 * product that has none.
 *
 * A host whose pages show the products (Magento) adds its own product price to what ConfigBox calculates, so there the
 * base price is 0 here: see HostProductPrices.
 */
class ProductPrices
{
    public function __construct(
        protected PriceDisplay $display,
        protected NetGrossConversion $conversion,
        protected CustomerTaxes $taxes,
        protected CurrencyContext $currency,
        protected Customers $customers,
        protected ProductPricing $pricing,
        protected HostCommerce $commerce
    ) {
    }

    /**
     * @param bool|null $net True for net, false for gross, null to go by what the customer is shown
     *                       (PriceDisplay::showsNet())
     * @param bool $inBaseCurrency If the price should be in base currency or in the request's currency
     * @return float|int Product base price
     */
    #[LegacyName('ConfigboxPrices::getProductPrice')]
    public function getPrice(int $productId, ?bool $net = null, bool $inBaseCurrency = true): float|int
    {
        if (!$productId) {
            return 0;
        }

        // Such a host adds its own product price to what ConfigBox calculates, so on its pages ConfigBox's
        // figure must leave it out. Where ConfigBox states the final price itself, see HostProductPrices::getPrice().
        if ($this->commerce->hostOwnsProductPages()) {
            return 0;
        }

        return $this->price($productId, $net ?? $this->display->showsNet(), $inBaseCurrency, 'priceByProduct', 'priceOverridesByProduct', 'taxClassIdByProduct');
    }

    /**
     * @param bool|null $net True for net, false for gross, null to go by what the customer is shown
     * @param bool $inBaseCurrency If the price should be in base currency or in the request's currency
     * @return float|int Product recurring base price
     */
    #[LegacyName('ConfigboxPrices::getProductPriceRecurring')]
    public function getRecurringPrice(int $productId, ?bool $net = null, bool $inBaseCurrency = true): float|int
    {
        if (!$productId) {
            return 0;
        }

        return $this->price($productId, $net ?? $this->display->showsNet(), $inBaseCurrency, 'priceRecurringByProduct', 'priceRecurringOverridesByProduct', 'taxClassIdByProductRecurring');
    }

    /**
     * @param bool|null $net True for net, false for gross, null to go by what the customer is shown
     * @param bool $inBaseCurrency If the price should be in base currency or in the request's currency
     * @return float|int Product base was price
     */
    #[LegacyName('ConfigboxPrices::getProductWasPrice')]
    public function getWasPrice(int $productId, ?bool $net = null, bool $inBaseCurrency = true): float|int
    {
        return $this->price($productId, $net ?? $this->display->showsNet(), $inBaseCurrency, 'wasPriceByProduct', null, 'taxClassIdByProduct');
    }

    /**
     * @param bool|null $net True for net, false for gross, null to go by what the customer is shown
     * @param bool $inBaseCurrency If the price should be in base currency or in the request's currency
     * @return float|int Product recurring base was price
     */
    #[LegacyName('ConfigboxPrices::getProductWasPriceRecurring')]
    public function getRecurringWasPrice(int $productId, ?bool $net = null, bool $inBaseCurrency = true): float|int
    {
        return $this->price($productId, $net ?? $this->display->showsNet(), $inBaseCurrency, 'wasPriceRecurringByProduct', null, 'taxClassIdByProductRecurring');
    }

    /**
     * A cart position's total with the product's tax for the customer of this request. Rounded once for the line -
     * a rate of several taxes (GST + PST) each tax on its own (TaxComponents::taxOn()).
     *
     * @param float $net The position's net total, in base currency
     * @param bool $inBaseCurrency If the total should be in base currency or in the request's currency
     * @return float Gross position total
     */
    #[LegacyName('ConfigboxPrices::getPositionPriceGross')]
    public function getPositionGross(float $net, int $productId, bool $inBaseCurrency = true): float
    {
        return $this->positionGross($net, $productId, $inBaseCurrency, 'taxClassIdByProduct');
    }

    /**
     * @param float $net The position's recurring net total, in base currency
     * @param bool $inBaseCurrency If the total should be in base currency or in the request's currency
     * @return float Gross position total recurring
     */
    #[LegacyName('ConfigboxPrices::getPositionPriceRecurringGross')]
    public function getPositionRecurringGross(float $net, int $productId, bool $inBaseCurrency = true): float
    {
        return $this->positionGross($net, $productId, $inBaseCurrency, 'taxClassIdByProductRecurring');
    }

    /**
     * @return float|int The rate the product's price is taxed at for the customer of this request, percent
     */
    #[LegacyName('ConfigboxPrices::getProductTaxRate')]
    public function getTaxRate(int $productId): float|int
    {
        return $this->taxes->getRate($this->getTaxClassId($productId) ?? 0, $productId);
    }

    /**
     * @return int|null The product's tax class; null for a product that is not there
     */
    #[LegacyName('ConfigboxPrices::getProductTaxClassId')]
    public function getTaxClassId(int $productId): ?int
    {
        $taxClassId = $this->kept($this->pricing->getOfProduct($productId), 'taxClassIdByProduct', $productId);

        return \is_scalar($taxClassId) ? (int) $taxClassId : null;
    }

    /**
     * @return float|int The rate the product's recurring price is taxed at for the customer of this request, percent
     */
    #[LegacyName('ConfigboxPrices::getProductTaxRateRecurring')]
    public function getRecurringTaxRate(int $productId): float|int
    {
        return $this->taxes->getRate($this->getRecurringTaxClassId($productId) ?? 0, $productId);
    }

    /**
     * @return int|null The tax class of the product's recurring price; null where it has none, and for a product
     *         that is not there
     */
    #[LegacyName('ConfigboxPrices::getProductTaxClassIdRecurring')]
    public function getRecurringTaxClassId(int $productId): ?int
    {
        $taxClassId = $this->kept($this->pricing->getOfProduct($productId), 'taxClassIdByProductRecurring', $productId);

        return \is_scalar($taxClassId) ? (int) $taxClassId : null;
    }

    /**
     * @return bool Whether the store keeps prices for the product: false for a product that is not there
     */
    public function isKept(int $productId): bool
    {
        return $this->kept($this->pricing->getOfProduct($productId), 'priceByProduct', $productId) !== null;
    }

    /**
     * @param string $priceBucket The pricing cache's list of the price asked for
     * @param string|null $overridesBucket Its list of the customer groups' own prices; null for a price that has none
     * @param string $taxClassBucket Its list of the tax class the price is taxed in
     */
    protected function price(int $productId, bool $net, bool $inBaseCurrency, string $priceBucket, ?string $overridesBucket, string $taxClassBucket): float|int
    {
        $pricing = $this->pricing->getOfProduct($productId);
        $price = KeptNumber::of($this->kept($pricing, $priceBucket, $productId));

        // Check for overrides
        $overrides = ($overridesBucket !== null) ? $this->kept($pricing, $overridesBucket, $productId) : null;

        if (\is_array($overrides) && $overrides !== []) {
            $groupId = $this->customers->getGroupId();
            foreach ($overrides as $override) {
                if (\is_array($override) && ($override['group_id'] ?? null) == $groupId) {
                    $price = KeptNumber::of($override['price'] ?? null);
                }
            }
        }

        if (!$inBaseCurrency) {
            $price *= $this->currency->get()->rate ?? 0;
        }

        $taxClassId = $this->kept($pricing, $taxClassBucket, $productId);

        return $this->conversion->fromEntered($price, $net, \is_scalar($taxClassId) ? (int) $taxClassId : 0, $productId);
    }

    protected function positionGross(float $net, int $productId, bool $inBaseCurrency, string $taxClassBucket): float
    {
        if (!$inBaseCurrency) {
            $net *= $this->currency->get()->rate ?? 0;
        }

        $taxClassId = $this->kept($this->pricing->getOfProduct($productId), $taxClassBucket, $productId);

        return $net + $this->taxes->getLineTax($net, \is_scalar($taxClassId) ? (int) $taxClassId : 0, null, $productId);
    }

    /**
     * @param mixed $pricing The product's pricing cache
     * @param string $bucket One of its lists
     * @return mixed What the list keeps for the product; null where it keeps nothing
     */
    protected function kept(mixed $pricing, string $bucket, int $productId): mixed
    {
        $entries = \is_array($pricing) ? ($pricing[$bucket] ?? null) : null;

        return \is_array($entries) ? ($entries[$productId] ?? null) : null;
    }
}
