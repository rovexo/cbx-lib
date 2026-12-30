<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Products;

use ConfigboxDraftVisibility;
use KenedoModel;
use Rovexo\CbxCore\Framework\Cache\Cache;
use Rovexo\CbxCore\Framework\Cache\CacheEntries;
use Rovexo\CbxCore\Framework\Cache\Forgettable;
use Rovexo\CbxCore\Framework\Cache\ProcessMemory;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

/**
 * Product records as the storefront reads them: the record of the products' model, with what a request adds
 * to it (ProductDisplayData: prices for the customer who asks, labels, the price module's settings).
 *
 * The record without those additions is a cache entry per product (`products.<id>`); the list of all
 * published products is one more (`products`). What a request adds is never kept in the cache: it depends on
 * who asks. A record is read once per request and then given out as the same object - whoever changes it
 * changes it for every later caller of the request.
 *
 * ONE MEMORY FOR BOTH (kept as it always was): get() and getAll() share one list. getAll() reads the list of
 * all products only when nothing was read before; after a get(), it gives the products asked for one by one so
 * far and nothing else. Call getAll() first where you need all - nothing in the component, the engine or a
 * known store asks for the whole list on a path that also asks for single products.
 */
class ProductRecords implements Forgettable
{
    /** @var array<int|string, object|null>|null Product id => record; null as long as nothing was read (see the class's note) */
    protected ?array $products = null;

    public function __construct(protected CacheEntries $entries, protected ProductDisplayData $displayData, ProcessMemory $memory)
    {
        $memory->add($this);
    }

    /**
     * @return object|null The product (a ConfigboxProductData); null for a product that is not there or that
     *                     the request does not see. Such a product is asked for again by every call
     */
    #[LegacyName('ConfigboxCacheHelper::getProduct')]
    public function get(int $productId): ?object
    {
        if (!isset($this->products[$productId])) {
            $product = $this->entries->remember('products.' . $productId, fn (): ?object => $this->build($productId));

            if ($product !== null) {
                $this->displayData->addTo($product);
            }

            $this->products[$productId] = $product;
        }

        if (Cache::$building !== 0) {
            $this->entries->touch('products.' . $productId);
        }

        return $this->products[$productId];
    }

    /**
     * Every published product (in the builder: every product the request sees), by id. By reference, as
     * before: a caller that binds the list by reference and changes it changes what later callers get.
     *
     * @return array<int|string, object|null>
     * @deprecated Ask for the product you need with get(); mind the class's note on the shared memory
     */
    #[LegacyName('ConfigboxCacheHelper::getProductData')]
    public function &getAll(): array
    {
        if ($this->products === null) {
            $this->products = $this->entries->remember('products', fn (): array => $this->buildAll());

            // What must not be kept in the cache: it depends on who asks
            foreach ($this->products as $product) {
                if ($product !== null) {
                    $this->displayData->addTo($product);
                }
            }
        }

        if (Cache::$building !== 0) {
            $this->entries->touch('products');
        }

        return $this->products;
    }

    /**
     * A product's record as the cache keeps it: without what ProductDisplayData adds per request. Reads the
     * model; get() is the way to a product. Also what the cache's check mode builds to compare an entry with.
     */
    public function build(int $productId): ?object
    {
        $record = KenedoModel::getModel('ConfigboxModelProducts')->getRecord($productId);

        return ConfigboxDraftVisibility::present('product', \is_object($record) ? $record : null);
    }

    /**
     * The list of all products as the cache keeps it, by id. Reads the model; getAll() is the way to the list.
     * Also what the cache's check mode builds to compare the entry with.
     *
     * @return array<int|string, object>
     */
    public function buildAll(): array
    {
        // Published products only; the builder's drafts are not published, so a request that sees them reads all
        $filters = ConfigboxDraftVisibility::isOn() ? [] : ['products.published' => '1'];

        $records = KenedoModel::getModel('ConfigboxModelProducts')->getRecords($filters);
        $products = [];

        foreach (ConfigboxDraftVisibility::filterVisible('product', \is_array($records) ? $records : []) as $record) {
            $id = $record->id ?? null;

            if (\is_int($id) || \is_string($id)) {
                $products[$id] = $record;
            }
        }

        // Written here as well, as the loader always did (see RecordTexts::build())
        $this->entries->set('products', $products);

        return $products;
    }

    /**
     * Drops the records read so far. ProcessMemory::forget() calls it.
     */
    public function forget(): void
    {
        $this->products = null;
    }
}
