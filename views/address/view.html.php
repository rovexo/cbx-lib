<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAddress extends KenedoView {

	public $usesAdminFrame = true;

	public $component = 'com_configbox';
	public $controllerName = 'addresses';

	/**
	 * @return ConfigboxModelAddress
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelAddress');
	}

	/** @var string The VAT ID check panel (ConfigboxViewAdminvatidcheck), '' for an address without a tax ID */
	public $vatIdCheckHtml = '';

	function prepareTemplateVarsForm() {
		parent::prepareTemplateVarsForm();
		if (!empty($this->record->id)) {
			$this->vatIdCheckHtml = KenedoView::getView('ConfigboxViewAdminvatidcheck')->setDocument('address', (int) $this->record->id)->getViewOutput('default');
		}
	}

	function getPageTitle() {
		return KText::_('COMMERCE2_TITLE_ADDRESS');
	}

}
