<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxControllerAddresses — admin CRUD controller for Commerce 2 addresses.
 * Metadata-driven Kenedo admin controller (list + form rendered from the model's getPropertyDefinitions()).
 */
class ConfigboxControllerAddresses extends KenedoController {

	/** @return ConfigboxModelAddress */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelAddress');
	}

	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/** @return ConfigboxViewAddresses */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewAddresses');
	}

	/** @return ConfigboxViewAddress */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewAddress');
	}

	/**
	 * Back office, every task. The name carries no `admin` prefix, and without this declaration the
	 * address list and form answered an anonymous caller. The storefront's address book is
	 * commerce2addresses.
	 *
	 * @param string $task
	 * @return bool
	 */
	protected function requiresBackOfficeAccess($task) {
		return true;
	}

}
