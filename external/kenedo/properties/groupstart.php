<?php 
defined('CB_VALID_ENTRY') or die();

class KenedoPropertyGroupstart extends KenedoProperty {

	function usesWrapper() {
		return false;
	}

	function getDataFromRequest(&$data) {

		// If the group has an open/close toggle, read out the state and save it in session data
		if ($this->getPropertyDefinition('toggle')) {
			$sessionKey = $this->getSessionKey();
			$defaultState = $this->getPropertyDefinition('defaultState', 'closed');
			$value = KRequest::getKeyword('toggle-state-'.$this->propertyName, $defaultState);
			KSession::set($sessionKey, $value, 'kenedo');
		}

	}

	function getDataKeysForBaseTable($data) {
		return array();
	}

	public function getSelectsForGetRecord($selectAliasPrefix = '', $selectAliasOverride = '') {
		return array();
	}

	/**
	 * Whether the request asks for this group to be shown unfolded: `&open=<group name>`, several
	 * names separated by commas (name a nested group's parent along with it). That is how a link
	 * from another screen lands on "its" settings instead of on a column of folded headings. It
	 * wins over the state remembered in the session, for this one rendering only - the remembered
	 * state changes when the form is next saved, as it always did.
	 *
	 * @return bool
	 */
	public function isOpenedByRequest() {

		$requested = array_filter(array_map('trim', explode(',', (string) KRequest::getString('open', ''))));

		return in_array($this->propertyName, $requested, true);

	}

	protected function getSessionKey() {
		return 'toggles.'. $this->model->getModelName() .'.'. $this->propertyName;
	}


	/**
	 * Form chrome only - contributes no select and never appears on a record.
	 * @return string
	 */
	public function getStorageKind() {
		return 'layout';
	}

}
