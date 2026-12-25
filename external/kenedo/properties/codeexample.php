<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The example code on the product form: what the chosen generator makes of the product's default answers, with the
 * settings as they are typed (configbox/adminConfigurationCode, task adminproducts.previewConfigurationCode). A generator
 * that is no pure calculation makes its example only at the press of the button. A form row, nothing is stored.
 */
class KenedoPropertyCodeexample extends KenedoProperty {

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

	function getJsInitCallsOnce() {
		return array('configbox/adminConfigurationCode::initOnce');
	}

	function getJsInitCallsEach() {
		return array('configbox/adminConfigurationCode::initEach');
	}

	/**
	 * @return string[] Keys of the generators whose example is made on its own as the settings are typed
	 */
	public function getInstantGenerators() {
		$keys = array();
		foreach (ConfigboxConfigurationCodeGeneratorRegistry::getGenerators() as $key => $generator) {
			if ($generator->isRepeatable()) {
				$keys[] = $key;
			}
		}
		return $keys;
	}

}
