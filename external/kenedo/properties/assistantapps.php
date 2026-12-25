<?php
defined('CB_VALID_ENTRY') or die();

/**
 * KenedoPropertyAssistantapps - the administrators' own Claude apps, with Pause and Disconnect, as a row of the settings
 * form. Form chrome only: it stores nothing and appears on no record.
 *
 * The list itself is the part `list` of ConfigboxViewAdminassistantapp.
 */
class KenedoPropertyAssistantapps extends KenedoProperty {

	/** @return string[] */
	function getJsInitCallsEach() {
		return array('configbox/assistantapppanel::initListEach');
	}

	/** @return string[] */
	function getStyleSheetUrls() {
		return array(KenedoPlatform::p()->getUrlAssets().'/css/assistantapp.css');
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
		return 'is the list of connected apps in the settings, not a value';
	}

	/** @return string */
	public function getStorageKind() {
		return 'layout';
	}

}
