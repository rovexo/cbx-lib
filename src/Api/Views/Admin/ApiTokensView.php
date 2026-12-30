<?php

namespace Rovexo\CbxCore\Api\Views\Admin;

use ConfigboxBackOfficeAccounts;
use ConfigboxLicense;
use KenedoPlatform;
use Rovexo\CbxCore\Access\MenuFilter;
use Rovexo\CbxCore\Api\Keys\KeyRights;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use KRequest;
use Rovexo\CbxCore\Framework\Mvc\ViewTools as KenedoViewHelper;
use Rovexo\CbxCore\Api\Models\ApiTokensModel as ConfigboxModelApiTokens;
use Rovexo\CbxCore\Api\Views\Admin\ApiTokensView as ConfigboxViewAdminapitokens;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

#[LegacyName('ConfigboxViewAdminapitokens')]
class ApiTokensView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminapitokens';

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
		return KText::_('KEYS_TITLE', 'Keys');
	}

	/**
	 * Which keys this list shows: a value of the model's fact `key_group`.
	 *
	 * @return array<string, string> Filter name => value
	 */
	protected function getFixedFilters() {
		return array('apitokens.key_group' => 'staff');
	}

	/** @return string A sentence above the list */
	public function getIntro() {
		return KText::_('KEYS_INTRO', 'A key lets a program work with CBX. A personal key works for its owner and never does more than that person may. A store key works for the store and stays when people leave.');
	}

	/** @return string[] The columns this list leaves out */
	protected function getHiddenColumns() {
		return array('made_by');
	}

	/** @return bool Whether whoever is signed in can make themselves a key here */
	public function mayMakePersonalKey() {
		return Cbx::get(KeyRights::class)->mayHavePersonalKeys((int) ConfigboxBackOfficeAccounts::getCurrentUserId());
	}

	/** @return string */
	public function getNewPersonalKeyUrl() {
		return KLink::getRoute('index.php?option=com_configbox&controller=adminmykeys&task=edit&id=0', false);
	}

	/** @return bool Whether personal keys, store keys and customers' keys are in the licence */
	public function isLicensed() {
		return ConfigboxLicense::has(ConfigboxLicense::ADDON_AI);
	}

	/**
	 * The screens about keys, those whoever is signed in may open.
	 *
	 * @return array<string, array{title: string, isCurrent: bool}> address => tab
	 */
	public function getTabs() {

		$tabs = array(
			'adminapitokens'    => KText::_('KEYS_TAB_ALL', 'All keys'),
			'adminmykeys'       => KText::_('KEYS_TAB_MINE', 'My keys'),
			'adminserverkeys'   => KText::_('KEYS_TAB_SERVER', 'Server key'),
			'admincustomerkeys' => KText::_('KEYS_TAB_CUSTOMERS', 'Customers\' keys'),
			'adminkeyapps'      => KText::_('KEYS_TAB_APPS', 'Claude apps'),
		);

		$shown = array();

		foreach ($tabs as $controller => $title) {
			if (Cbx::get(MenuFilter::class)->mayOpen($controller) && ($controller === 'adminserverkeys' || $this->isLicensed())) {
				$shown[KLink::getRoute('index.php?option=com_configbox&controller='.$controller, false)] = array('title' => $title, 'isCurrent' => ($controller === $this->controllerName));
			}
		}

		return (count($shown) > 1) ? $shown : array();
	}

	/**
	 * Keys that ended are left out until somebody asks for them with the Status filter.
	 *
	 * @return array
	 */
	function getFiltersFromUpdatedState() {

		$filters = parent::getFiltersFromUpdatedState();
		$name = 'apitokens.status';
		$askedFor = KRequest::getVar('filter_apitokens$status', null, 'METHOD', 'string');
		$path = $this->getListInstanceKey().'.showsEnded';

		if ($askedFor !== null) {
			KenedoViewHelper::setState($path, ($askedFor === 'all' || $askedFor === '') ? 1 : 0);
		}

		if (!isset($filters[$name]) && !KenedoViewHelper::getState($path)) {
			$filters[$name] = 'active';
		}

		return $filters;
	}

	/**
	 * @param bool   $isFiltered
	 * @param string $resetUrl
	 * @return string "No keys yet." while only the list's own beginning (keys that work) is in use
	 */
	function getListEmptyHtml($isFiltered, $resetUrl = '') {
		$chosen = array_diff_key($this->filters, $this->getFixedFilters(), array('apitokens.status' => 1));
		if (!$chosen && ($this->filters['apitokens.status'] ?? '') === 'active') {
			return '<p class="text-body-secondary text-center my-3 cb-keys-empty">'.hsc(KText::_('KEYS_NONE', 'There is no key that works.')).'</p>';
		}
		return parent::getListEmptyHtml($isFiltered, $resetUrl);
	}

	protected function prepareTemplateVarsList() {

		$this->filters = array_merge($this->filters, $this->getFixedFilters());
		parent::prepareTemplateVarsList();

		foreach ($this->properties as $key => $property) {
			if (in_array($property->propertyName, $this->getHiddenColumns(), true)) {
				unset($this->properties[$key]);
			}
		}

		foreach (array_keys((array) $this->filterInputs) as $name) {
			if (in_array(substr((string) strrchr('.'.$name, '.'), 1), $this->getHiddenFilters(), true)) {
				unset($this->filterInputs[$name]);
			}
		}

		$this->pageTasks = array_values(array_filter(array_map(function ($task) {
			if ($task['task'] !== 'add') {
				return $task;
			}
			$title = $this->getAddTitle();
			return ($title === '') ? null : array('title' => $title) + $task;
		}, (array) $this->pageTasks)));

		$this->mintedToken = (string) ConfigboxModelApiTokens::takeMintedTokenFlash();
		$this->contentAfterTitle = $this->getPartHtml('tabs').(($this->mintedToken !== '') ? $this->getPartHtml('created') : '').$this->getHtmlAboveList();
	}

	/** @return string What the button for a new key says, '' for a list without one */
	protected function getAddTitle() {
		return KText::_('KEYS_NEW_STORE_KEY', 'New store key');
	}

	/** @return string What a list shows between its introduction and its rows */
	protected function getHtmlAboveList() {
		return '';
	}

	/**
	 * A part the screens about keys share, as text.
	 *
	 * @param string $part
	 * @param string $viewName The view the part belongs to
	 * @return string
	 */
	protected function getPartHtml($part, $viewName = 'adminapitokens') {
		ob_start();
		$this->renderPartOf($viewName, $part);
		return (string) ob_get_clean();
	}

	/** "New personal key", beside the list's own buttons. */
	function getToolbarText() {
		if (!in_array($this->controllerName, array('adminapitokens', 'adminmykeys'), true) || !$this->mayMakePersonalKey()) {
			return '';
		}
		return '<a class="btn btn-primary cb-keys-new-personal" href="'.hsc($this->getNewPersonalKeyUrl()).'">'.hsc(KText::_('KEYS_NEW_PERSONAL_KEY', 'New personal key')).'</a>';
	}

	/** @return string[] The filters this list leaves out */
	protected function getHiddenFilters() {
		return array('owner_type', 'owner_company', 'scopes');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/keys.css';
		return $urls;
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
