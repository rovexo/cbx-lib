<?php

namespace Rovexo\CbxCore\Configurator\Views;

use Rovexo\CbxCore\Configurator\Views\QuestionCheckboxView as ConfigboxViewQuestion_Checkbox;
use Rovexo\CbxCore\Configurator\Views\QuestionView as ConfigboxViewQuestion;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

#[LegacyName('ConfigboxViewQuestion_Checkbox')]
class QuestionCheckboxView extends ConfigboxViewQuestion {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'question_checkbox';

}