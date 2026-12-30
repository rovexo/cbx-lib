<?php

namespace Rovexo\CbxCore\Customer\Controllers;

use Rovexo\CbxCore\Customer\Controllers\PartyRelationshipsController as ConfigboxControllerPartyRelationships;
use Rovexo\CbxCore\Customer\Models\PartyRelationshipModel as ConfigboxModelPartyRelationship;
use Rovexo\CbxCore\Customer\Views\PartyRelationshipsView as ConfigboxViewPartyRelationships;
use Rovexo\CbxCore\Customer\Views\PartyRelationshipView as ConfigboxViewPartyRelationship;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

/**
 * ConfigboxControllerPartyRelationships — admin CRUD controller for Commerce 2 party relationships.
 * Metadata-driven Kenedo admin controller (list + form rendered from the model's getPropertyDefinitions()).
 */
#[LegacyName('ConfigboxControllerPartyRelationships')]
class PartyRelationshipsController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'partyrelationships';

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
	 * Back office, every task. The name carries no `admin` prefix: this declaration makes the relationship
	 * list and form ask for back-office access.
	 *
	 * @param string $task
	 * @return bool
	 */
	protected function requiresBackOfficeAccess($task) {
		return true;
	}

}
