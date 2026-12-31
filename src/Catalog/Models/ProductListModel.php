<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Catalog\Models;

use CbSettings;
use ConfigboxAssignmentsHelper;
use ConfigboxDraftVisibility;
use ConfigboxModelLists;
use ConfigboxModelProduct;
use ConfigboxProductData;
use ConfigboxRecordProductList;
use Rovexo\CbxCore\Catalog\Assignments\PageAssignments;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;

#[LegacyName('ConfigboxModelProductList')]
class ProductListModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'productlist';

    /** Products per page (store setting product_list_page_size) */
    public const PAGE_SIZE_DEFAULT = 12;
    public const PAGE_SIZE_MIN = 4;
    public const PAGE_SIZE_MAX = 96;

    /**
     * @return int How many products a list shows at first and adds with each "Show more"
     */
    public static function getPageSize()
    {
        $stored = (int) CbSettings::getInstance()->get('product_list_page_size');

        return $stored ? \min(self::PAGE_SIZE_MAX, \max(self::PAGE_SIZE_MIN, $stored)) : self::PAGE_SIZE_DEFAULT;
    }

    /**
     * @param int $listId
     * @return array<int, ConfigboxProductData|null> By the products' ids
     */
    public function getProductsForList($listId)
    {
        $products = [];
        $model = KenedoModel::getModel(ConfigboxModelProduct::class);

        $productIds = ConfigboxAssignmentsHelper::getListProductIds($listId);

        // Each product's record names its first page
        Cbx::get(PageAssignments::class)->loadIdsOfProducts($productIds);

        foreach ($productIds as $productId) {
            $products[$productId] = $model->getProduct($productId);
        }

        return $products;
    }

    /**
     * @param int $listId
     * @return ConfigboxRecordProductList|null
     */
    public function getProductList($listId)
    {
        $list = KenedoModel::getModel(ConfigboxModelLists::class)->getRecord($listId);
        ConfigboxDraftVisibility::present('product-list', $list);

        return $list;
    }

    /**
     * @param object $a
     * @param object $b
     * @return int
     */
    public static function sortProductsByTitle($a, $b)
    {
        return \strcmp((string) ($a->title ?? ''), (string) ($b->title ?? ''));
    }
}
