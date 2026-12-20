<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminapitokens extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminapitokens';

	/**
	 * @var string The API key minted by the request before, shown once - the example in "How to use the API"
	 * (tmpl/usage.php, adminapitokens) uses it. '' otherwise.
	 */
	public $mintedToken = '';

	/**
	 * @return ConfigboxModelApiTokens
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelApiTokens');
	}

	function getPageTitle() {
		return KText::_('API Keys');
	}

	/**
	 * "How to use the API" (tmpl/usage.php, shown on the API keys list and a key's form): its Copy buttons.
	 */
	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/apiUsage::initApiUsageOnce';
		$calls[] = 'configbox/adminApiTokens::initListOnce';
		return $calls;
	}

	/**
	 * Revoke - the list task and the rows' buttons (configbox/adminApiTokens).
	 */
	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/adminApiTokens::initListEach';
		return $calls;
	}

}
