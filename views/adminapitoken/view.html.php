<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminapitoken extends KenedoView {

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
		return KText::_('API Key');
	}

	function prepareTemplateVarsForm() {

		parent::prepareTemplateVarsForm();

		// The two timestamps are the system's to write (mint() and touch()), not the admin's. And the
		// date-only form control would truncate their time part on every save - so they stay list-only.
		unset($this->properties['created'], $this->properties['last_used']);

		// The overview's facts (owner, kind, status...) follow from the key - listed, never edited.
		foreach ($this->properties as $name => $property) {
			if ($property->getType() === 'apitokenfacet') {
				unset($this->properties[$name]);
			}
		}

		// A token being created has nothing to revoke yet - and the mint task ignores the flag anyway.
		if (empty($this->record->id)) {
			unset($this->properties['revoked']);
		}

	}

	/**
	 * "How to use the API" (tmpl/usage.php, shown on the API keys list and a key's form): its Copy buttons.
	 */
	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/apiUsage::initApiUsageOnce';
		return $calls;
	}

}
