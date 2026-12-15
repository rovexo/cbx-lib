<?php 
defined('CB_VALID_ENTRY') or die();

class KenedoPropertyNote extends KenedoProperty {

	function __construct($propertyDefinition, KenedoModel $model) {
		parent::__construct($propertyDefinition, $model);
		// A line of explanation (noteText) sits in the form without the box a field has.
		if (!empty($propertyDefinition['noteText'])) {
			$this->cssClasses[] = 'cb-field--note';
		}
	}

	function getDataFromRequest(&$data) {
		if ($this->getPropertyDefinition('default')) {
			$data->{$this->propertyName} = $this->getPropertyDefinition('default');
		}
	}

	function getDataKeysForBaseTable($data) {
		return array();
	}

	public function getSelectsForGetRecord($selectAliasPrefix = '', $selectAliasOverride = '') {
		return array();
	}


	/**
	 * Form chrome only - contributes no select and never appears on a record.
	 * @return string
	 */
	public function getStorageKind() {
		return 'layout';
	}

}
