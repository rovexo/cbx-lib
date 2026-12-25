<?php
defined('CB_VALID_ENTRY') or die();

/**
 * KenedoPropertyLegaltextversions - the version history of one legal text (ConfigboxLegalTextVersions) as a row of a
 * record form, under the text's editor: "Version of 3 Dec 2026 · 2 earlier versions", folded open into a read-only
 * list (language, date, who, view). Form chrome only: it stores nothing and appears on no record.
 *
 * Settings:
 *   'textKey' => terms | privacy | withdrawal | withdrawalform | deliveryinfo | withdrawalafter | accessibility | imprint
 *
 * The list itself is ConfigboxViewAdminlegaltextversions (parts default, list) - override its templates in the
 * customization folder, or put this property on a form of your own the same way.
 */
class KenedoPropertyLegaltextversions extends KenedoProperty {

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
		return 'is the version history of a legal text in the back office, not a value';
	}

	/**
	 * Form chrome only - contributes no select and never appears on a record.
	 * @return string
	 */
	public function getStorageKind() {
		return 'layout';
	}

}
