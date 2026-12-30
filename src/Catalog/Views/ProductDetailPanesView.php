<?php

namespace Rovexo\CbxCore\Catalog\Views;

use ConfigboxCacheHelper;
use ConfigboxProductData;
use Exception;
use Rovexo\CbxCore\Catalog\Views\ProductDetailPanesView as ConfigboxViewProductdetailpanes;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

#[LegacyName('ConfigboxViewProductdetailpanes')]
class ProductDetailPanesView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'productdetailpanes';

	public $component = 'com_configbox';
	public $controllerName = '';

	/**
	 * @var int CB product ID
	 */
	public $productId;

	/**
	 * @var ConfigboxProductData
	 */
	public $product;

	/**
	 * @var ConfigboxProductData $product CB product data
	 * @see ConfigboxCacheHelper::getProductDetailPanes()
	 */
	public $productDetailPanes;

	/**
	 * @var string 'configuratorPage'|'productPage' Indicates where the panes are rendered
	 */
	public $parentView;

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	function prepareTemplateVars() {

		if ($this->productId === null) {
			if ($this->product) {
				KLog::log('Integrate product detail panes view different. Use setProductId() instead.');
				$this->productId = $this->product->id;
			}
			else {
				throw new Exception('Product detail panes view needs a product ID set. See setProductId() in view class.', 500);
			}
		}

		if ($this->productDetailPanes === null) {
			$this->productDetailPanes = ConfigboxCacheHelper::getProductDetailPanes($this->productId);
		}

	}

	/**
	 * @param int $id
	 * @return $this
	 */
	function setProductId($id) {
		$this->productId = $id;
		return $this;
	}

}
