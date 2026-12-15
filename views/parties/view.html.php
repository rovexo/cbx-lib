<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewParties extends KenedoView {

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
		return KText::_('COMMERCE2_TITLE_PARTIES');
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		// The bulk actions: selection count, the dialogs, the busy state.
		$calls[] = 'configbox/groupAssignment::initEach';
		return $calls;
	}

	function prepareTemplateVarsList() {

		parent::prepareTemplateVarsList();

		// The customers inside a sales partner's record: no bulk actions there.
		if ($this->foreignKeyField || KRequest::getKeyword('foreignKeyField')) {
			$this->pageTasks = array_values(array_filter($this->pageTasks, function ($task) {
				return (strpos((string) $task['task'], 'bulk') !== 0);
			}));
			return;
		}

		$this->contentAfterTitle .= ConfigboxGroupAssignment::getSelectionBarHtml(ConfigboxGroupAssignment::KIND_ACCOUNTS);
	}

}
