<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Products;

use CbSettings;
use KenedoModel;
use KenedoPlatform;
use KText;
use Rovexo\CbxCore\Catalog\Assignments\PageAssignments;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Row;
use Rovexo\CbxCore\Framework\Platform\HostCommerce;
use Rovexo\CbxCore\Pricing\Currency\CurrencyContext;
use Rovexo\CbxCore\Pricing\PriceDisplay;
use Rovexo\CbxCore\Pricing\PriceFormatter;
use Rovexo\CbxCore\Pricing\ProductPrices;
use stdClass;

/**
 * What a request adds to a product's record before templates and the API read it: texts in the reader's
 * language, the default image, prices and taxes for the customer who asks, the price labels, whether reviews
 * show, the first configurator page and the price module's settings.
 *
 * None of it is kept in the cache: it depends on who asks, in which language and currency. The record gets
 * the properties in the order below, which is the order API output and templates have always seen.
 *
 * Where the host shows the products (Magento), it has their image, lists, price labels and reviews: those properties
 * are emptied there, and recurring prices are 0.
 */
class ProductDisplayData
{
    /** The price module's switches of a product: 2 (3 for the two "expand" ones) stands for "as the store's settings say" */
    protected const PRICE_MODULE_SETTINGS = [
        'pm_show_regular_first', 'pm_show_delivery_options', 'pm_show_payment_options', 'pm_show_net_in_b2c',
        'pm_regular_show_prices', 'pm_regular_show_categories', 'pm_regular_show_questions',
        'pm_regular_show_questionprices', 'pm_regular_expand_categories', 'pm_regular_show_taxes',
        'pm_recurring_show_overview', 'pm_recurring_show_prices', 'pm_recurring_show_categories',
        'pm_recurring_show_questions', 'pm_recurring_show_questionprices', 'pm_recurring_expand_categories',
        'pm_recurring_show_taxes',
    ];

    /** The switches the host's product pages have no use for: taken as off there, whatever the product says */
    protected const NOT_ON_HOST_PAGES = [
        'pm_show_regular_first', 'pm_show_delivery_options', 'pm_show_payment_options',
        'pm_recurring_show_overview', 'pm_recurring_show_prices', 'pm_recurring_show_categories',
        'pm_recurring_show_questions', 'pm_recurring_show_questionprices', 'pm_recurring_expand_categories',
        'pm_recurring_show_taxes',
    ];

    public function __construct(
        protected ProductPrices $prices,
        protected PriceDisplay $priceDisplay,
        protected CurrencyContext $currency,
        protected PriceFormatter $priceFormatter,
        protected PageAssignments $pages,
        protected HostCommerce $commerce
    ) {
    }

    /**
     * Adds to a product's record what templates and the API read from it. The record is changed in place.
     *
     * @param object $product The record of the products' model (a ConfigboxRecordProduct, or the plain object
     *                        the cache gives back). Every such record is a stdClass; another object is left
     *                        as it is
     */
    #[LegacyName('ConfigboxCacheHelper::augmentProduct')]
    public function addTo(object $product): void
    {
        if ($product instanceof stdClass) {
            $this->addPropertyData($product);
            $this->addDisplayData($product);
        }
    }

    /**
     * What the model's properties add after the cache: texts in the reader's language, addresses of files.
     */
    protected function addPropertyData(object $product): void
    {
        foreach (KenedoModel::getModel('ConfigboxModelProducts')->getProperties() as $property) {
            $property->appendDataForPostCaching($product);
        }
    }

    /**
     * The image, the labels, the prices and taxes, the reviews' switch, the first page and the price module's
     * settings - in this order, which is the order the record's readers have always seen.
     */
    protected function addDisplayData(stdClass $product): void
    {
        $hostShowsProducts = $this->commerce->hostOwnsProductPages();
        $id = (new Row(\get_object_vars($product)))->int('id');

        if ($hostShowsProducts) {
            $product->prod_image_href = null;
            $product->prod_image_path = null;
            $product->list_id = null;
            $product->priceLabel = '';
            $product->priceLabelRecurring = '';
        } else {
            $defaultImage = CbSettings::getInstance()->get('defaultprodimage');

            // The store's default product image for a product without one
            if (empty($product->prod_image) && \is_string($defaultImage) && $defaultImage !== '' && $defaultImage !== '0') {
                $platform = KenedoPlatform::p();
                $product->prod_image_href = $platform->getUrlDataStore() . '/public/default_images/' . $defaultImage;
                $product->prod_image_path = $platform->getDirDataStore() . '/public/default_images/' . $defaultImage;
            }

            // The first product list the product is in. The lists are not there on every way a record is read
            $listIds = $product->product_list_ids ?? null;
            $product->list_id = (\is_array($listIds) && $listIds !== []) ? ($listIds[0] ?? null) : null;

            // Mind the camel case: priceLabel is the text to show, pricelabel what the store entered
            $product->priceLabel = !empty($product->pricelabel) ? $product->pricelabel : KText::_('Price');
            $product->priceLabelRecurring = !empty($product->pricelabel_recurring) ? $product->pricelabel_recurring : KText::_('Recurring Price');
        }

        $taxRate = $this->prices->getTaxRate($id);

        $product->taxRate = $taxRate;
        $product->taxRateRecurring = $this->prices->getRecurringTaxRate($id);

        // In the base currency
        $net = $this->getPrice($id, true, true, $hostShowsProducts);
        $gross = $this->getPrice($id, false, true, $hostShowsProducts);

        $product->basePriceNet = $net;
        $product->basePriceGross = $gross;
        $product->basePriceTax = $gross - $net;

        $net = $hostShowsProducts ? 0 : $this->getRecurringPrice($id, true, true);
        $gross = $hostShowsProducts ? 0 : $this->getRecurringPrice($id, false, true);

        $product->basePriceRecurringNet = $net;
        $product->basePriceRecurringGross = $gross;
        $product->basePriceRecurringTax = $gross - $net;

        // In the currency the visitor chose
        $net = $this->getPrice($id, true, false, $hostShowsProducts);
        $gross = $this->getPrice($id, false, false, $hostShowsProducts);

        $product->priceNet = $net;
        $product->priceGross = $gross;
        $product->priceTax = $gross - $net;

        $net = $hostShowsProducts ? 0 : $this->getRecurringPrice($id, true, false);
        $gross = $hostShowsProducts ? 0 : $this->getRecurringPrice($id, false, false);

        $product->priceRecurringNet = $net;
        $product->priceRecurringGross = $gross;
        $product->priceRecurringTax = $gross - $net;

        // These two are net or gross as the customer sees prices, in the currency the visitor chose
        $showsNet = $this->priceDisplay->showsNet();
        $price = $this->getPrice($id, $showsNet, false, $hostShowsProducts);
        $priceRecurring = $this->getRecurringPrice($id, $showsNet, false);

        $product->price = $price;
        $product->priceRecurring = $priceRecurring;

        $net = $this->getWasPrice($id, true);
        $gross = $this->getWasPrice($id, false);

        $product->wasPriceNet = $net;
        $product->wasPriceGross = $gross;
        $product->wasPriceTax = $gross - $net;

        $net = $this->getRecurringWasPrice($id, true);
        $gross = $this->getRecurringWasPrice($id, false);

        $product->wasPriceRecurringNet = $net;
        $product->wasPriceRecurringGross = $gross;
        $product->wasPriceRecurringTax = $gross - $net;

        $product->wasPrice = $this->getWasPrice($id, $showsNet);
        $product->wasPriceRecurring = $this->getRecurringWasPrice($id, $showsNet);

        // The amounts as the store entered them would mislead a template: the prices above are the ones to show
        unset($product->baseprice, $product->baseprice_recurring);

        if ($hostShowsProducts) {
            $product->custom_price_text = '';
            $product->custom_price_text_recurring = '';
            $product->showReviews = false;
        } else {
            $this->fillCustomPriceTexts($product, $taxRate, $price, $priceRecurring);

            // Reviews show when the product says so, or leaves it to the store's setting (2) and that is on
            $enableReviews = $product->enable_reviews ?? null;
            $product->showReviews = ($enableReviews == 1 || ($enableReviews == 2 && CbSettings::getInstance()->get('enable_reviews_products') == 1));
        }

        // The first configurator page, for the link "configure this product"
        $pageIds = $this->pages->getIdsOfProduct($id);

        $product->isConfigurable = ($pageIds !== []);
        $product->firstPageId = ($pageIds !== []) ? \array_shift($pageIds) : null;

        $this->applyPriceModuleDefaults($product, $hostShowsProducts);
    }

    /**
     * The custom price texts of a product ("from %s", "[100] per month"): an amount in square brackets is
     * taken as a net amount in the base currency and shown in the visitor's currency with the product's tax;
     * %s is the product's price.
     *
     * Kept as it always was, with its flaw: the recurring text's %s is not replaced - instead the regular
     * text is run through sprintf() a second time, with the recurring price. A regular text that still holds a
     * percent sign then fails.
     */
    protected function fillCustomPriceTexts(stdClass $product, float|int $taxRate, float|int|null $price, float|int|null $priceRecurring): void
    {
        $text = $product->custom_price_text ?? null;

        if (\is_string($text) && $text !== '' && $text !== '0') {
            $text = \sprintf($this->replaceBracketAmount($text, $taxRate), $this->priceFormatter->format((float) $price));
            $product->custom_price_text = $text;
        }

        $textRecurring = $product->custom_price_text_recurring ?? null;

        if (\is_string($textRecurring) && $textRecurring !== '' && $textRecurring !== '0') {
            $product->custom_price_text_recurring = $this->replaceBracketAmount($textRecurring, $taxRate);
            $product->custom_price_text = \sprintf(\is_string($text) ? $text : '', $this->priceFormatter->format((float) $priceRecurring));
        }
    }

    /**
     * @return string The text with its first "[amount]" replaced by the amount as a price with tax, in the
     *                visitor's currency
     */
    protected function replaceBracketAmount(string $text, float|int $taxRate): string
    {
        $matches = [];
        \preg_match_all('/\[(.*?)\]/', $text, $matches);

        if (!isset($matches[1][0])) {
            return $text;
        }

        $currency = $this->currency->get();
        $amount = (float) $matches[1][0] * (($currency !== null) ? $currency->rate : 0.0);
        $amount = $amount + ($amount / 100 * $taxRate);

        return \str_replace($matches[0][0], $this->priceFormatter->format($amount), $text);
    }

    /**
     * A switch of the price module that a product leaves to the store's settings (2; 3 for the two "expand"
     * switches) gets the setting's value, which the component keeps in a constant (CONFIGBOX_PM_...).
     */
    protected function applyPriceModuleDefaults(stdClass $product, bool $hostShowsProducts): void
    {
        foreach (self::PRICE_MODULE_SETTINGS as $key) {
            $value = ($hostShowsProducts && \in_array($key, self::NOT_ON_HOST_PAGES, true)) ? 0 : ($product->{$key} ?? null);

            $isExpand = ($key === 'pm_regular_expand_categories' || $key === 'pm_recurring_expand_categories');

            if (($value == 2 && !$isExpand) || ($value == 3 && $isExpand)) {
                $product->{$key} = \constant('CONFIGBOX_' . \strtoupper($key));
            }
        }
    }

    /**
     * A product's price as the old name ConfigboxPrices::getProductPrice() gave it: 0 without a product and on
     * a host that shows the products (and adds its own product price), null for a product no price is kept of.
     */
    protected function getPrice(int $productId, bool $net, bool $inBaseCurrency, bool $hostShowsProducts): float|int|null
    {
        if ($productId === 0 || $hostShowsProducts) {
            return 0;
        }

        $price = $this->prices->getPrice($productId, $net, $inBaseCurrency);

        return ($price === 0 && !$this->prices->isKept($productId)) ? null : $price;
    }

    protected function getRecurringPrice(int $productId, bool $net, bool $inBaseCurrency): float|int|null
    {
        if ($productId === 0) {
            return 0;
        }

        $price = $this->prices->getRecurringPrice($productId, $net, $inBaseCurrency);

        return ($price === 0 && !$this->prices->isKept($productId)) ? null : $price;
    }

    protected function getWasPrice(int $productId, bool $net): float|int|null
    {
        $price = $this->prices->getWasPrice($productId, $net, false);

        return ($price === 0 && !$this->prices->isKept($productId)) ? null : $price;
    }

    protected function getRecurringWasPrice(int $productId, bool $net): float|int|null
    {
        $price = $this->prices->getRecurringWasPrice($productId, $net, false);

        return ($price === 0 && !$this->prices->isKept($productId)) ? null : $price;
    }
}
