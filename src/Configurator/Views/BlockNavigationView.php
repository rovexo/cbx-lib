<?php

namespace Rovexo\CbxCore\Configurator\Views;

use ConfigboxAssignmentsHelper;
use ConfigboxPageData;
use Rovexo\CbxCore\Catalog\Models\ProductModel as ConfigboxModelProduct;
use Rovexo\CbxCore\Configurator\Views\BlockNavigationView as ConfigboxViewBlocknavigation;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Data\Storage as KStorage;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

#[LegacyName('ConfigboxViewBlocknavigation')]
class BlockNavigationView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'blocknavigation';

	public $component = 'com_configbox';
	public $controllerName = '';

	/**
	 * @var KStorage $params Joomla module parameters
	 */
	public $params;

	/**
	 * The product's pages
	 * @var ConfigboxPageData[]
	 * @see ConfigboxModelProduct::getPages()
	 */
	public $pages;

	/**
	 * @var int ID of the product shown
	 */
	public $productId;



	/**
	 * @var int ID of the current page
	 */
	public $pageId;

	function prepareTemplateVars() {
		
		if (empty($this->params)) {
			$this->params = new KStorage();
		}

		if (empty($this->pageId)) {
			return;
		}

		if (!$this->pageId) {
			return;
		}

		$pageModel = KenedoModel::getModel('ConfigboxModelConfiguratorpage');

		$this->productId = (ConfigboxAssignmentsHelper::getProductIdForPage($this->pageId) ?: 0);
		$this->pages = $pageModel->getPages($this->productId);
		
	}

	/**
	 * @param int $pageId
	 * @return $this
	 */
	function setPageId($pageId) {
		$this->pageId = $pageId;
		return $this;
	}

}
