<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The webhook form's "Send the test event" button and the delivery record's "Try again" button:
 * layout rows that post the form's id as a kenedo form task (configbox/adminWebhooks registers the
 * handlers). No column, nothing to store.
 */
class KenedoPropertyWebhookactions extends KenedoProperty {

	public function getStorageKind() {
		return 'layout';
	}

	public function getSelectsForGetRecord($selectAliasPrefix = '', $selectAliasOverride = '') {
		return array();
	}

	function getDataKeysForBaseTable($data) {
		return array();
	}

	function getDataFromRequest(&$data) {
	}

	function check($data) {
		return true;
	}

	function usesWrapper() {
		return true;
	}

}
