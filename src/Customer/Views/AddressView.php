<?php

namespace Rovexo\CbxCore\Customer\Views;

use Rovexo\CbxCore\Customer\Models\AddressModel as ConfigboxModelAddress;
use Rovexo\CbxCore\Customer\Views\AddressView as ConfigboxViewAddress;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

#[LegacyName('ConfigboxViewAddress')]
class AddressView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'address';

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
