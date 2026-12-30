<?php

namespace Rovexo\CbxCore\Configurator\Views;

use Rovexo\CbxCore\Configurator\Views\ConfigurationCodeLineView as ConfigboxViewConfigurationcodeline;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;

/**
 * The configuration code of a quote's or order's line for staff: the code, or that there is none and why, with
 * "Generate the code again". Used by the back office's quote (views/quote) and order (views/salesorder); the task
 * generateConfigurationCode of their controllers answers with it.
 */
#[LegacyName('ConfigboxViewConfigurationcodeline')]
class ConfigurationCodeLineView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'configurationcodeline';

	public $component = 'com_configbox';
	public $controllerName = '';

	/** @var string 'quote' or 'order' */
	public $type = 'order';

	/** @var object The line's row */
	public $line;

	/** @var bool The person may have the code made again */
	public $mayGenerate = false;

	/** @var bool The code was made just now */
	public $isJustMade = false;

	function getDefaultModel() {
		return null;
	}

	/**
	 * Everything comes with render(); there is no record to load.
	 */
	function prepareTemplateVars() {
	}

	/**
	 * @return string
	 */
	public function getCode() {
		return isset($this->line->configuration_code) ? (string) $this->line->configuration_code : '';
	}

	/**
	 * @return string Why there is no code, '' when there is one or the product has none
	 */
	public function getProblem() {
		return ($this->getCode() === '' && isset($this->line->configuration_code_problem)) ? (string) $this->line->configuration_code_problem : '';
	}

	/**
	 * @return string When it failed, in the person's time and format
	 */
	public function getProblemTime() {
		return !empty($this->line->configuration_code_problem_at) ? (string) KenedoTimeHelper::getFormatted($this->line->configuration_code_problem_at, 'datetime') : '';
	}

	/**
	 * @return string The controller with the task generateConfigurationCode
	 */
	public function getGenerateController() {
		return ($this->type === 'quote') ? 'quotes' : 'salesorders';
	}

	/**
	 * @return int
	 */
	public function getDocumentId() {
		return (int) (($this->type === 'quote') ? $this->line->quote_id : $this->line->order_id);
	}

	/**
	 * @param string $type 'quote' or 'order'
	 * @param object $line The line's row
	 * @param bool $mayGenerate
	 * @param bool $isJustMade
	 * @return string HTML
	 */
	public static function render($type, $line, $mayGenerate, $isJustMade = false) {
		/** @var ConfigboxViewConfigurationcodeline $view */
		$view = KenedoView::getView('ConfigboxViewConfigurationcodeline');
		$view->type = $type;
		$view->line = $line;
		$view->mayGenerate = (bool) $mayGenerate;
		$view->isJustMade = (bool) $isJustMade;
		return $view->getHtml();
	}

}
