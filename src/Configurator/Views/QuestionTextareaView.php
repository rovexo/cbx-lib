<?php

namespace Rovexo\CbxCore\Configurator\Views;

use Rovexo\CbxCore\Configurator\Views\QuestionTextareaView as ConfigboxViewQuestion_Textarea;
use Rovexo\CbxCore\Configurator\Views\QuestionView as ConfigboxViewQuestion;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

use function intval;
use function min;

#[LegacyName('ConfigboxViewQuestion_Textarea')]
class QuestionTextareaView extends ConfigboxViewQuestion {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'question_textarea';

	/**
	 * @var int How many lines high the field is: the question's "Lines shown", else 3 (the usual height)
	 */
	public $rows = 3;

	function prepareTemplateVars() {
		parent::prepareTemplateVars();
		$rows = intval($this->question->textarea_rows ?? 0);
		$this->rows = ($rows >= 1) ? min($rows, 50) : 3;
	}

}
