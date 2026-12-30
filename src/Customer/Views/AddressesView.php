<?php

namespace Rovexo\CbxCore\Customer\Views;

use Rovexo\CbxCore\Customer\Models\AddressModel as ConfigboxModelAddress;
use Rovexo\CbxCore\Customer\Views\AddressesView as ConfigboxViewAddresses;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

#[LegacyName('ConfigboxViewAddresses')]
class AddressesView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'addresses';

	public $usesAdminFrame = true;

	public $component = 'com_configbox';
	public $controllerName = 'addresses';

	/**
	 * @return ConfigboxModelAddress
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelAddress');
	}

	function getPageTitle() {
		return KText::_('COMMERCE2_TITLE_ADDRESSES');
	}

}
