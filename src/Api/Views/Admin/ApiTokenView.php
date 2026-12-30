<?php

namespace Rovexo\CbxCore\Api\Views\Admin;

use KenedoPlatform;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Api\Models\ApiTokensModel as ConfigboxModelApiTokens;
use Rovexo\CbxCore\Api\Views\Admin\ApiTokenView as ConfigboxViewAdminapitoken;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

#[LegacyName('ConfigboxViewAdminapitoken')]
class ApiTokenView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminapitoken';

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
		return KText::_('KEYS_NEW_STORE_KEY', 'New store key');
	}

	/** @return string The list the form came from */
	public function getListUrl() {
		return KLink::getRoute('index.php?option=com_configbox&controller='.$this->controllerName, false);
	}

	/**
	 * What to know beside the form.
	 *
	 * @return array<string, string[]> Heading => paragraphs
	 */
	public function getNotes() {
		return array(
			KText::_('KEY_NOTE_STORE_WHEN', 'When to use a store key') => array(
				KText::_('KEY_NOTE_STORE_WHEN_TEXT', 'For systems that must keep running when somebody leaves: your ERP, a website sync, a warehouse. For your own scripts and AI tools, take a personal key.'),
			),
			KText::_('KEY_NOTE_LIMITS', 'Limits') => array(
				KText::_('KEY_NOTE_LIMITS_OWN', 'You can give a key only rights you hold yourself.'),
				KText::_('KEY_NOTE_LIMITS_CUSTOMER', 'A store key cannot act for one customer. Those keys are made in the customer\'s account.'),
			),
		);
	}

	/** @return string[] The fields this form leaves out */
	protected function getHiddenFields() {
		return array();
	}

	function prepareTemplateVarsForm() {

		parent::prepareTemplateVarsForm();

		if (!empty($this->record->id)) {
			$this->pageTitle = (string) $this->record->name;
		}

		// What the system writes or the list works out is not part of the form
		foreach ($this->properties as $name => $property) {
			if ($property->getType() === 'apitokenfacet' || in_array($name, array('created', 'last_used', 'revoked', 'kind', 'cb_user_id'), true) || in_array($name, $this->getHiddenFields(), true)) {
				unset($this->properties[$name]);
			}
		}
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/keys.css';
		return $urls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/adminApiTokens::initFormEach';
		return $calls;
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
