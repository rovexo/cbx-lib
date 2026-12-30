<?php

namespace Rovexo\CbxCore\Customer\Views;

use ConfigboxGroupAssignment;
use KRequest;
use Rovexo\CbxCore\Customer\Models\PartyModel as ConfigboxModelParty;
use Rovexo\CbxCore\Customer\Views\PartiesView as ConfigboxViewParties;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function array_filter;
use function array_values;
use function strpos;

#[LegacyName('ConfigboxViewParties')]
class PartiesView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'parties';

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
