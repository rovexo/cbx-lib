<?php
defined('CB_VALID_ENTRY') or die();

/**
 * "Try it" for the geolocation service: looks one address up with the settings as they are typed (configbox/adminGeolocation,
 * task adminconfig.tryGeolocation), and says what is missing or went wrong last. A form row, nothing is stored.
 */
class KenedoPropertyGeolocationtest extends KenedoProperty {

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

	function getStyleSheetUrls() {
		return array(KenedoPlatform::p()->getUrlAssets().'/css/properties/geolocation.css');
	}

	function getJsInitCallsOnce() {
		return array('configbox/adminGeolocation::initOnce');
	}

}
