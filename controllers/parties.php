<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxControllerParties — admin CRUD controller for Commerce 2 parties (people & organizations).
 *
 * Standard metadata-driven Kenedo admin controller: the list + form screens are rendered by the generic
 * list/details templates from ConfigboxModelParty's getPropertyDefinitions(). CamelCase class name (resolves
 * to controllers/parties.php via the case-insensitive loader).
 */
class ConfigboxControllerParties extends KenedoController {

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
	 * Back office, every task. The name carries no `admin` prefix, and without this declaration the
	 * party list and form answered an anonymous caller.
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
