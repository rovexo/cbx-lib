<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdmincharsetfixer extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'admincharsetfixer';

	/**
	 * @var string The target collation (ConfigboxUpdateHelper::TARGET_COLLATION)
	 */
	public $targetCollation;

	/**
	 * @var string[] Real names of CBX tables not yet on the target collation
	 */
	public $nonConformingTables;

	/**
	 * @var int Total number of CBX tables (for context in the intro)
	 */
	public $totalTables;

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/charset-fixer.css';
		return $urls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/charsetfixer::init';
		return $calls;
	}

	function prepareTemplateVars() {

		$this->targetCollation = ConfigboxUpdateHelper::TARGET_COLLATION;
		$this->nonConformingTables = ConfigboxUpdateHelper::getNonConformingCharsetTables();
		$this->totalTables = count(ConfigboxUpdateHelper::getCbxTableNames());

	}

}
