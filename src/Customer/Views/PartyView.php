<?php

namespace Rovexo\CbxCore\Customer\Views;

use Rovexo\CbxCore\Customer\Models\PartyModel as ConfigboxModelParty;
use Rovexo\CbxCore\Customer\Views\PartyView as ConfigboxViewParty;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

#[LegacyName('ConfigboxViewParty')]
class PartyView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'party';

	public $usesAdminFrame = true;

	public $component = 'com_configbox';
	public $controllerName = 'parties';

	/**
	 * @return ConfigboxModelParty
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelParty');
	}

	function getPageTitle() {
		return KText::_('COMMERCE2_TITLE_PARTY');
	}

}
