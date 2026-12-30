<?php

namespace Rovexo\CbxCore\Store\Views;

use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Store\Views\BlankView as ConfigboxViewBlank;

#[LegacyName('ConfigboxViewBlank')]
class BlankView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'blank';

	public $component = 'com_configbox';
	public $controllerName = '';

	/**
	 * @var string $output Supposed to be set from outside
	 */
	public $output = '';

	function getViewCssClasses() {
		$cssClasses = parent::getViewCssClasses();
		$cssClasses[] = 'container';
		return $cssClasses;
	}

	/**
	 * Override to ignore the requested template
	 * @param null $template
	 */
	function renderView($template = NULL) {
		parent::renderView('default');
	}

	function prepareTemplateVars() {
		$this->addViewCssClasses();
	}
}
