<?php
defined('CB_VALID_ENTRY') or die();

/**
 * KenedoPropertyPrivacyactions - the "Data protection" card (download all data, anonymise on a deletion request) as a
 * row of a record form. Form chrome only: it stores nothing and appears on no record.
 *
 * Settings:
 *   'subjectParam' => 'party_id' | 'customer_id'  what the record's id is (default party_id)
 *
 * The card itself is ConfigboxViewAdminprivacycard; this type only puts it on a form that is built from property
 * definitions (the Commerce customer screen). A store can put it on a form of its own the same way.
 */
class KenedoPropertyPrivacyactions extends KenedoProperty {

	/**
	 * The card is rendered inside the form's view, whose wrapper runs the init calls - so the card's own calls are
	 * declared here (a nested view's wrapper is not processed on its own).
	 * @return string[]
	 */
	function getJsInitCallsEach() {
		return array('configbox/adminPrivacy::initEach');
	}

	function getDataFromRequest(&$data) {
	}

	function getDataKeysForBaseTable($data) {
		return array();
	}

	public function getSelectsForGetRecord($selectAliasPrefix = '', $selectAliasOverride = '') {
		return array();
	}

	/** Assembles no value. */
	public function getUnwritableReason() {
		return 'is the data protection card of the back office, not a value';
	}

	/**
	 * Form chrome only - contributes no select and never appears on a record.
	 * @return string
	 */
	public function getStorageKind() {
		return 'layout';
	}

}
