<?php

namespace Rovexo\CbxCore\Customer\Views;

use Rovexo\CbxCore\Customer\Models\PartyRelationshipModel as ConfigboxModelPartyRelationship;
use Rovexo\CbxCore\Customer\Views\PartyRelationshipView as ConfigboxViewPartyRelationship;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

#[LegacyName('ConfigboxViewPartyRelationship')]
class PartyRelationshipView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'partyrelationship';

	public $usesAdminFrame = true;

	public $component = 'com_configbox';
	public $controllerName = 'partyrelationships';

	/**
	 * @return ConfigboxModelPartyRelationship
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelPartyRelationship');
	}

	function getPageTitle() {
		return KText::_('COMMERCE2_TITLE_RELATIONSHIP');
	}

}
