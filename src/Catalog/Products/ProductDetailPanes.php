<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Products;

use KenedoModel;
use Rovexo\CbxCore\Framework\Cache\Cache;
use Rovexo\CbxCore\Framework\Cache\CacheEntries;
use Rovexo\CbxCore\Framework\Cache\Forgettable;
use Rovexo\CbxCore\Framework\Cache\ProcessMemory;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use stdClass;

/**
 * The detail panes of a product's page (the tabs or blocks below the product: description, downloads ...), as
 * records of their model in the product's order.
 *
 * WITHOUT A PRODUCT (null) getOfProduct() gives the panes of EVERY product, as it always did: the model's
 * filter then matches all. Nothing in the component asks for it.
 *
 * Kept for the request only, not in the cache. The tables read are noted, so that a cache entry that is built
 * while the panes are used learns it was made from them.
 */
class ProductDetailPanes implements Forgettable
{
    /** @var array<int|string, array<array-key, object>> Product id ('' for no product) => its panes */
    protected array $panes = [];

    public function __construct(protected CacheEntries $entries, ProcessMemory $memory)
    {
        $memory->add($this);
    }

    /**
     * @param int|null $productId Null for the panes of every product (see the class's note)
     * @return array<array-key, object> The product's panes in their order; a product without panes is asked
     *                                  for again by every call
     */
    #[LegacyName('ConfigboxCacheHelper::getProductDetailPanes')]
    public function getOfProduct(?int $productId): array
    {
        $memoryKey = $productId ?? '';

        if (empty($this->panes[$memoryKey])) {
            $records = $this->entries->readNotingTables('productDetailPanes.' . $productId, static function () use ($productId): array {
                $records = KenedoModel::getModel('ConfigboxModelProductDetailPanes')->getRecords(
                    ['productdetailpanes.product_id' => (string) $productId],
                    [],
                    [['propertyName' => 'productdetailpanes.ordering', 'direction' => 'ASC']]
                );

                return \is_array($records) ? $records : [];
            });

            foreach ($records as $record) {
                // From before ConfigBox 4, still read by templates. Every record of a model is a stdClass
                if ($record instanceof stdClass) {
                    $record->usesHeadingIcon = !empty($record->heading_icon_filename);
                    $record->headingIconSrc = $record->usesHeadingIcon ? ($record->heading_icon_filename_href ?? null) : '';
                }
            }

            $this->panes[$memoryKey] = $records;
        }

        if (Cache::$building !== 0) {
            $this->entries->touchTablesOf('productDetailPanes.' . $productId);
        }

        return $this->panes[$memoryKey];
    }

    /**
     * Drops the panes read so far. ProcessMemory::forget() calls it.
     */
    public function forget(): void
    {
        $this->panes = [];
    }
}
