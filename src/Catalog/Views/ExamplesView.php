<?php

namespace Rovexo\CbxCore\Catalog\Views;

use KenedoPlatform;
use Rovexo\CbxCore\Catalog\Models\ExamplesModel as ConfigboxModelExamples;
use Rovexo\CbxCore\Catalog\Views\ExamplesView as ConfigboxViewExamples;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

#[LegacyName('ConfigboxViewExamples')]
class ExamplesView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'examples';

	/**
	 * @var object[]
	 * @see ConfigboxModelExamples::getRecords()
	 */
	var $examples;

	/**
	 *
	 * @return ConfigboxModelExamples
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelExamples');
	}

	public function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/examples::initViewOnce';
		return $calls;
	}

	public function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/examples::initViewEach';
		return $calls;
	}

	public function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/examples.css';
		return $urls;
	}

	public function prepareTemplateVars() {

		$this->examples = $this->getDefaultModel()->getRecords();

	}

}