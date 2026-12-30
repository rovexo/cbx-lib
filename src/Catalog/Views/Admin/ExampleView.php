<?php

namespace Rovexo\CbxCore\Catalog\Views\Admin;

use Rovexo\CbxCore\Catalog\Models\ExamplesModel as ConfigboxModelExamples;
use Rovexo\CbxCore\Catalog\Views\Admin\ExampleView as ConfigboxViewAdminexample;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

#[LegacyName('ConfigboxViewAdminexample')]
class ExampleView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminexample';

	public $component = 'com_configbox';
	public $controllerName = 'adminexamples';

	/**
	 * @return ConfigboxModelExamples
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelExamples');
	}

	function getPageTitle() {
		return KText::_('Example');
	}

}