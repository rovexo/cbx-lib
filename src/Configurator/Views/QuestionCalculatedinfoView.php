<?php

namespace Rovexo\CbxCore\Configurator\Views;

use ConfigboxQuestionCalculatedinfo;
use ConfigboxViewHelper;
use KenedoPlatform;
use Rovexo\CbxCore\Configurator\Views\QuestionCalculatedinfoView as ConfigboxViewQuestion_Calculatedinfo;
use Rovexo\CbxCore\Configurator\Views\QuestionView as ConfigboxViewQuestion;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

use function trim;

#[LegacyName('ConfigboxViewQuestion_Calculatedinfo')]
class QuestionCalculatedinfoView extends ConfigboxViewQuestion {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'question_calculatedinfo';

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
