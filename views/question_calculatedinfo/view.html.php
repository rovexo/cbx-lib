<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewQuestion_Calculatedinfo extends ConfigboxViewQuestion {

	/**
	 * @var string The question's text as HTML with the current values in it (each in a
	 *             span[data-display-value], which configurator.js keeps up to date)
	 */
	public $infoHtml = '';

	function prepareTemplateVars() {

		parent::prepareTemplateVars();

		if (empty($this->question)) {
			return;
		}

		$text = trim((string) ($this->question->info_text ?? ''));

		if ($text === '') {
			return;
		}

		$text = trim(KenedoPlatform::p()->processContentModifiers($text));
		ConfigboxViewHelper::processRelativeUrls($text);

		$this->infoHtml = ConfigboxQuestionCalculatedinfo::insertDisplayValues($text, $this->question->getDisplayValues(), $this->question->getDisplayUnits());

	}

}
