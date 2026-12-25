<?php
defined('CB_VALID_ENTRY') or die();

/**
 * MaxMind's database file of the store: which one is installed, uploading one and downloading the current one from MaxMind
 * (configbox/adminGeolocation, tasks adminconfig.uploadGeolocationDatabase and downloadGeolocationDatabase). Both work at
 * once, without saving the settings. A form row, nothing is stored.
 */
class KenedoPropertyGeolocationdatabase extends KenedoProperty {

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

	/**
	 * The line about the installed file (template geolocationdatabase_state), also sent after an upload or download.
	 *
	 * @return string HTML
	 */
	public function renderState() {

		$name = 'geolocationdatabase_state.php';
		$file = KenedoPlatform::p()->getDirCustomization().'/properties/tmpl/'.$name;

		if (!is_file($file)) {
			$file = KenedoPlatform::p()->getComponentDir('com_configbox').'/external/kenedo/properties/tmpl/'.$name;
		}

		ob_start();
		require($file);
		return ob_get_clean();
	}

}
