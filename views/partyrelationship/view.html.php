<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewPartyRelationship extends KenedoView {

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
