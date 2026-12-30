<?php

namespace Rovexo\CbxCore\Customer\Controllers;

use ConfigboxGroupAssignment;
use Rovexo\CbxCore\Customer\Controllers\PartiesController as ConfigboxControllerParties;
use Rovexo\CbxCore\Customer\Models\PartyModel as ConfigboxModelParty;
use Rovexo\CbxCore\Customer\Views\PartiesView as ConfigboxViewParties;
use Rovexo\CbxCore\Customer\Views\PartyView as ConfigboxViewParty;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

/**
 * ConfigboxControllerParties — admin CRUD controller for Commerce 2 parties (people & organizations).
 *
 * Standard metadata-driven Kenedo admin controller: the list + form screens are rendered by the generic
 * list/details templates from ConfigboxModelParty's getPropertyDefinitions(). CamelCase class name (resolves
 * to controllers/parties.php via the case-insensitive loader).
 */
#[LegacyName('ConfigboxControllerParties')]
class PartiesController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'parties';

	/**
	 * @return ConfigboxModelParty
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelParty');
	}

	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewParties
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewParties');
	}

	/**
	 * @return ConfigboxViewParty
	 */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewParty');
	}

	/**
	 * Back office, every task. The name carries no `admin` prefix: this declaration makes the party list
	 * and form ask for back-office access.
	 *
	 * @param string $task
	 * @return bool
	 */
	protected function requiresBackOfficeAccess($task) {
		return true;
	}

	/**
	 * The list's "Set customer group": the customer records of the selected people (`ids`, party ids)
	 * get the customer group `group_id`. JSON - ConfigboxGroupAssignment::respondToRequest().
	 */
	function bulkSetCustomerGroup() {
		ConfigboxGroupAssignment::respondToRequest(ConfigboxGroupAssignment::KIND_ACCOUNTS, 'customer');
	}

	/**
	 * The list's "Add to website group" / "Remove from website group" (`mode` add | remove): the
	 * accounts of the selected people. JSON, as bulkSetCustomerGroup().
	 */
	function bulkChangeWebsiteGroup() {
		ConfigboxGroupAssignment::respondToRequest(ConfigboxGroupAssignment::KIND_ACCOUNTS, 'website');
	}

}
