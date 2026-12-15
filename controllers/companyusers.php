<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxControllerCompanyUsers - the people who sign in for a company. Shown as a child list on
 * the company's record; a list only (@see ConfigboxModelCompanyUsers).
 */
class ConfigboxControllerCompanyUsers extends KenedoController {

	/**
	 * @return ConfigboxModelCompanyUsers
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelCompanyUsers');
	}

	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/**
	 * @return ConfigboxViewCompanyUsers
	 */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewCompanyUsers');
	}

	/**
	 * There is no form: a person is added by picking their user account.
	 *
	 * @return ConfigboxViewCompanyUsers
	 */
	protected function getDefaultViewForm() {
		return $this->getDefaultViewList();
	}

	/**
	 * Back office, every task: the name carries no `admin` prefix.
	 *
	 * @param string $task
	 * @return bool
	 */
	protected function requiresBackOfficeAccess($task) {
		return true;
	}

}
