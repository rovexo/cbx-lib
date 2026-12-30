<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Assistant\Advisor\Finder;

use ConfigboxBuyingOptions;
use ConfigboxStorefrontCatalogHelper;
use Exception;
use KenedoModel;
use KLog;
use Rovexo\CbxCore\Assistant\Advisor\Briefing\PriceVisibility;
use Rovexo\CbxCore\Assistant\Advisor\Knowledge\InformationReader;
use Rovexo\CbxCore\Assistant\Advisor\Knowledge\InformationSources;
use Rovexo\CbxCore\Assistant\Advisor\Knowledge\LooseValue;
use Rovexo\CbxCore\Assistant\Advisor\Knowledge\PromptText;
use Rovexo\CbxCore\Assistant\Advisor\Tools\CartAccess;
use Rovexo\CbxCore\Catalog\Assignments\ProductListAssignments;
use Rovexo\CbxCore\Catalog\Products\ProductRecords;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Platform\Urls;
use Rovexo\CbxCore\Pricing\PriceDisplay;
use Rovexo\CbxCore\Pricing\PriceFormatter;
use Throwable;

/**
 * One product's entry of the product finder's catalog index: what the brief and find_products say about it.
 * Only what it takes to RECOGNISE a product as a candidate: its name, what it is, roughly what it costs and where
 * it lives. The depth is fetched per product (get_product_details).
 *
 * The entries are part of the cached system prompt: the keys come in a fixed order (id, title, sku, lists,
 * summary, priceFrom or priceStatus, leadTimeDays, aiAdvice, configurable, configuratorUrl, buyable).
 *
 * WHAT IS REMEMBERED: the list titles, as they were when the first entry was built, for as long as this object
 * lives (the request). They are a copy of their own beside the memory of ListTitles, as before.
 *
 * A store replaces this class with `CbxCustom\Assistant\Advisor\Finder\CatalogEntries` in
 * `<customization>/src/Assistant/Advisor/Finder/`.
 */
class CatalogEntries
{
    /** A product's summary line is cut at this many characters */
    public const SUMMARY_CHARS = InformationReader::SUMMARY_MAX_CHARS;

    /** The store's advice for an assistant is cut at this many characters in the index; get_product_details has it whole */
    public const ADVICE_CHARS = 200;

    /** @var array<int, string>|null The list titles of the first entry that was built */
    protected ?array $listTitles = null;

    public function __construct(
        protected InformationSources $sources,
        protected InformationReader $reader,
        protected PromptText $promptText,
        protected ProductRecords $productRecords,
        protected ProductListAssignments $listAssignments,
        protected PriceVisibility $priceVisibility,
        protected PriceDisplay $priceDisplay,
        protected PriceFormatter $priceFormatter,
        protected Urls $urls,
        protected ListTitles $titles,
        protected CartAccess $cartAccess
    ) {
    }

    /**
     * @return array<string, mixed>|null NULL when the product cannot be read
     * @throws Exception When the products' model cannot be made
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::buildCatalogEntry')]
    public function build(int $productId): ?array
    {
        if ($this->listTitles === null) {
            $this->listTitles = $this->titles->get();
        }

        $showPricing = $this->priceVisibility->canSee();

        $productModel = $this->getProductModel();

        try {
            $product = $this->readProduct($productModel, $productId);
        } catch (Exception $e) {
            return null;
        }

        $record = \is_object($product) ? \get_object_vars($product) : [];

        if (!\is_object($product) || empty($record['id'])) {
            return null;
        }

        $id = LooseValue::number($record['id']);

        $entry = [
            'id' => $id,
            'title' => LooseValue::text($record['title'] ?? null),
        ];

        if (!empty($record['sku'])) {
            $entry['sku'] = LooseValue::text($record['sku']);
        }

        // The lists a product sits in, by NAME
        $lists = [];

        foreach ($this->listAssignments->getListIds($id) as $listId) {
            if (isset($this->listTitles[$listId])) {
                $lists[] = $this->listTitles[$listId];
            }
        }

        if (\count($lists)) {
            $entry['lists'] = $lists;
        }

        $summary = $this->summarize($product);

        if ($summary !== '') {
            $entry['summary'] = $summary;
        }

        // THE SAME PRODUCT INFORMATION AN AI AGENT GETS, from the same builder: here its short facts. Price as
        // the STOREFRONT puts it: the store's own wording where it wrote one (custom_price_text), else the list
        // card's figure through the same formatter - and for a product priced by its configuration what its
        // starting configuration costs. NEVER 0: a product without a price says `priceStatus` instead.
        $shared = [];

        try {
            $cached = $this->productRecords->get($productId);
            $shared = $cached ? $this->projectShared($cached) : [];
        } catch (Throwable $e) {
            KLog::log('Chat advisor could not read the shared product information of product ' . $productId . ': ' . $e->getMessage(), 'warning');
        }

        $status = $shared['priceStatus'] ?? ($showPricing ? ConfigboxStorefrontCatalogHelper::PRICE_SHOWN : ConfigboxStorefrontCatalogHelper::PRICE_ON_REQUEST);

        if ($showPricing && $status === ConfigboxStorefrontCatalogHelper::PRICE_SHOWN) {
            $fromPrice = LooseValue::items($shared['fromPrice'] ?? null);
            $basePrice = LooseValue::items($shared['basePrice'] ?? null);

            if (!empty($record['custom_price_text'])) {
                $entry['priceFrom'] = LooseValue::text($record['custom_price_text']);
            } elseif (!empty($shared['priceDependsOnConfiguration']) && isset($fromPrice['net'])) {
                $entry['priceFrom'] = $this->formatPrice($this->priceDisplay->showsNet() ? $fromPrice['net'] : ($fromPrice['gross'] ?? null));
            } elseif (!empty($record['price'])) {
                $entry['priceFrom'] = $this->formatPrice($record['price']);
            } elseif (!empty($basePrice['net'])) {
                // The host shop keeps the product's price (Magento)
                $entry['priceFrom'] = $this->formatPrice($this->priceDisplay->showsNet() ? $basePrice['net'] : ($basePrice['gross'] ?? null));
            }
        } else {
            // Said only when there is something to say: most products simply have a price
            $entry['priceStatus'] = $showPricing ? $status : ConfigboxStorefrontCatalogHelper::PRICE_ON_REQUEST;
        }

        if (isset($shared['leadTimeDays'])) {
            $entry['leadTimeDays'] = $shared['leadTimeDays'];
        }

        // What the store wants an assistant to know about this product - short here, whole in get_product_details
        if (!empty($shared['aiAdvice'])) {
            $entry['aiAdvice'] = $this->promptText->shorten(LooseValue::text($shared['aiAdvice']), static::ADVICE_CHARS);
        }

        $entry['configurable'] = !empty($record['isConfigurable']);

        // WHERE TO SEND THE VISITOR. The link is the PLATFORM's to build: the model cannot know the store's
        // routing, and on Magento the configurator lives on the host's product page
        if (!empty($record['firstPageId'])) {
            $entry['configuratorUrl'] = $this->urls->getConfiguratorPageUrl($id, LooseValue::number($record['firstPageId']));
        }

        if ($this->offersBuying($product, $id)) {
            // No address: buying is a POST, which add_product_to_cart has the visitor's page send
            $entry['buyable'] = true;
        }

        return $entry;
    }

    /**
     * One product's summary line for the index: the store's own `summary` source if it declared one that answers,
     * otherwise the product's short description, else its long one.
     *
     * @param object $product The product as the products' model gives it
     */
    #[LegacyName('ConfigboxChatAdvisorHelper::summarizeForCatalogIndex')]
    public function summarize(object $product): string
    {
        $record = \get_object_vars($product);
        $productId = LooseValue::number($record['id'] ?? null);

        foreach ($this->sources->getOfProduct($productId) as $source) {
            if (empty($source['summary'])) {
                continue;
            }

            $summary = $this->reader->readSummary($source, $productId);

            if ($summary !== '') {
                return $summary;
            }
        }

        $text = '';

        foreach (['description', 'longdescription'] as $field) {
            if (!empty($record[$field])) {
                $text = LooseValue::text($record[$field]);
                break;
            }
        }

        return $this->promptText->shorten($text, static::SUMMARY_CHARS);
    }

    /**
     * Forgets the copy of the list titles.
     */
    public function forget(): void
    {
        $this->listTitles = null;
    }

    /**
     * @return object The model of one product's storefront data
     * @throws Exception
     */
    protected function getProductModel(): object
    {
        return KenedoModel::getModel('ConfigboxModelProduct');
    }

    /**
     * @return mixed The product as the storefront reads it (title, sku, description, price, isConfigurable, firstPageId ...)
     * @throws Exception
     */
    protected function readProduct(object $productModel, int $productId): mixed
    {
        return \method_exists($productModel, 'getProduct') ? $productModel->getProduct($productId) : null;
    }

    /**
     * @param object $cached The product's record as the cache keeps it
     * @return array<array-key, mixed> What an AI agent is told about the product (priceStatus, fromPrice, leadTimeDays, aiAdvice ...)
     */
    protected function projectShared(object $cached): array
    {
        return LooseValue::items(ConfigboxStorefrontCatalogHelper::projectProduct($cached));
    }

    /**
     * @return bool Whether the product can be put into the cart from a list
     */
    protected function offersBuying(object $product, int $productId): bool
    {
        return ConfigboxStorefrontCatalogHelper::offersBuy($product) && ConfigboxBuyingOptions::offersBuying($productId) && $this->cartAccess->isOpen($productId);
    }

    /**
     * @return string A price as the storefront writes it, in the visitor's currency
     */
    protected function formatPrice(mixed $price): string
    {
        return $this->priceFormatter->format(LooseValue::decimal($price));
    }
}
