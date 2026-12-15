<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewSalesOrder extends KenedoView {

	public $usesAdminFrame = true;

	public $component = 'com_configbox';
	public $controllerName = 'salesorders';

	/** @var array The order's frozen materials, see ConfigboxBomHelper::getFrozenMaterialsOfCommerce2Order() */
	public $materials = array('hasLines' => false);

	/** @var bool Whether the person may see part costs and the margin */
	public $materialsShowCosts = false;

	/**
	 * @var bool The Commerce order's materials are shown, not edited: the corrections, CSV downloads,
	 * production sheet and ERP hand-over of views/adminorder/tmpl/materials.php work on classic orders.
	 */
	public $materialsReadOnly = true;

	/**
	 * @return ConfigboxModelSalesOrder
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelSalesOrder');
	}

	function getPageTitle() {
		return KText::_('COMMERCE2_TITLE_ORDER');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/bom.css';
		return $urls;
	}

	protected function prepareTemplateVarsForm() {

		parent::prepareTemplateVarsForm();

		// The materials frozen with the order - the same section classic orders have, behind the same
		// add-on gate.
		if (!empty($this->record->id) && ConfigboxBomHelper::isAvailable()) {
			$this->materials = ConfigboxBomHelper::getFrozenMaterialsOfCommerce2Order((int) $this->record->id);
			$this->materialsShowCosts = ConfigboxBomHelper::currentUserMaySeeCosts();
		}

	}

}
