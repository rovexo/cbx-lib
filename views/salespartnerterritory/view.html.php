<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewSalesPartnerTerritory extends KenedoView {

	public $usesAdminFrame = true;

	public $component = 'com_configbox';
	public $controllerName = 'salespartnerterritories';

	/**
	 * @return ConfigboxModelSalesPartnerTerritories
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelSalesPartnerTerritories');
	}

	function getPageTitle() {
		return KText::_('COMMERCE2_TERRITORY', 'Territory');
	}

}
