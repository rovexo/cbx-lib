<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxModelProductList extends KenedoModel {

	/** Products per page (store setting product_list_page_size) */
	const PAGE_SIZE_DEFAULT = 12;
	const PAGE_SIZE_MIN = 4;
	const PAGE_SIZE_MAX = 96;

	/**
	 * @return int How many products a list shows at first and adds with each "Show more"
	 */
	static function getPageSize() {
		$stored = (int) CbSettings::getInstance()->get('product_list_page_size');
		return $stored ? min(self::PAGE_SIZE_MAX, max(self::PAGE_SIZE_MIN, $stored)) : self::PAGE_SIZE_DEFAULT;
	}

	/**
	 * @param int $listId
	 * @return ConfigboxProductData[]
	 */
	function getProductsForList($listId) {

		$products = array();

		$productIds = ConfigboxAssignmentsHelper::getListProductIds($listId);

		$productModel = KenedoModel::getModel('ConfigboxModelProduct');

		foreach ($productIds as $productId) {
			$products[$productId] = $productModel->getProduct($productId);
		}
		
		return $products;
		
	}

	/**
	 * @param int $listId
	 * @return ConfigboxRecordProductList|null
	 */
	function getProductList($listId) {
		$model = KenedoModel::getModel('ConfigboxModelLists');
		$record = ConfigboxDraftVisibility::present('product-list', $model->getRecord($listId));
		return $record;
	}

	static function sortProductsByTitle($a, $b) {
		return strcmp($a->title, $b->title);
	}

}
