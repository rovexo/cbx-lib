<?php

namespace Rovexo\CbxCore\Catalog\Views;

use Rovexo\CbxCore\Catalog\Models\ExamplesModel as ConfigboxModelExamples;
use Rovexo\CbxCore\Catalog\Views\Examples1View as ConfigboxViewExamples1;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

#[LegacyName('ConfigboxViewExamples1')]
class Examples1View extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'examples1';

	/**
	 * @var object[]
	 * @see ConfigboxModelExamples::getRecords()
	 */
	var $examples;

	/**
	 *
	 * @return null
	 */
	function getDefaultModel() {
		return null;
	}

	public function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/examples1::initViewOnce';
		return $calls;
	}

	public function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/examples1::initViewEach';
		return $calls;
	}

	public function getStyleSheetUrls() {
		return [];
	}

	public function prepareTemplateVars() {

		$this->examples = KenedoModel::getModel('ConfigboxModelExamples')->getRecords();

	}

}