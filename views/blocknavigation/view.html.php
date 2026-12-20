<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewBlocknavigation extends KenedoView {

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
