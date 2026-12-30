<?php

namespace Rovexo\CbxCore\Configurator\Views\Admin;

use Rovexo\CbxCore\Configurator\Views\Admin\RuleEditorCustomergroupView as ConfigboxViewAdminRuleeditor_customergroup;
use Rovexo\CbxCore\Configurator\Views\Admin\RuleEditorView as ConfigboxViewAdminRuleeditor;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;

#[LegacyName('ConfigboxViewAdminRuleeditor_customergroup')]
class RuleEditorCustomergroupView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminruleeditor_customergroup';

	public $component = 'com_configbox';
	public $controllerName = '';

	/**
	 * @var object[] Array of calculation data objects
	 */
	public $calculations;

	/**
	 * @var ConfigboxViewAdminRuleeditor
	 */
	public $ruleEditorView;

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	function prepareTemplateVars() {

		$this->addViewCssClasses();

	}
	
}
