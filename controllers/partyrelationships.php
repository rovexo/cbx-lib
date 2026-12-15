<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxControllerPartyRelationships — admin CRUD controller for Commerce 2 party relationships.
 * Metadata-driven Kenedo admin controller (list + form rendered from the model's getPropertyDefinitions()).
 */
class ConfigboxControllerPartyRelationships extends KenedoController {

	/** @return ConfigboxModelPartyRelationship */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelPartyRelationship');
	}

	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/** @return ConfigboxViewPartyRelationships */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewPartyRelationships');
	}

	/** @return ConfigboxViewPartyRelationship */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewPartyRelationship');
	}

	/**
	 * Back office, every task. The name carries no `admin` prefix, and without this declaration the
	 * relationship list and form answered an anonymous caller.
	 *
	 * @param string $task
	 * @return bool
	 */
	protected function requiresBackOfficeAccess($task) {
		return true;
	}

}
