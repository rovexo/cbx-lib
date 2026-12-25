<?php
defined('CB_VALID_ENTRY') or die();

/**
 * "Try it" for generated images, on the product form and in the Settings: has one made of the product's default answers
 * with the settings as they are typed (configbox/adminVisualization), and links to the guides. A form row, nothing is
 * stored.
 *
 * Property definition: `forStore` - true in the Settings.
 */
class KenedoPropertyVisualizationtest extends KenedoProperty {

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
		return array(KenedoPlatform::p()->getUrlAssets().'/css/properties/visualization.css');
	}

	function getJsInitCallsOnce() {
		return array('configbox/adminVisualization::initOnce');
	}

	/**
	 * @return bool
	 */
	public function isForStore() {
		return (bool) $this->getPropertyDefinition('forStore', false);
	}

	/**
	 * @return int The product the image is made of, 0 for none
	 */
	public function getProductId() {
		return $this->isForStore() ? ConfigboxVisualization::getSampleProductId() : (int) ($this->data->id ?? 0);
	}

}
