<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxModelProductList extends KenedoModel {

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
		$record = $model->getRecord($listId);
		return $record;
	}

	static function sortProductsByTitle($a, $b) {
		return strcmp($a->title, $b->title);
	}

}
