<?php

namespace Rovexo\CbxCore\Configurator\Views;

use Rovexo\CbxCore\Configurator\Views\QuestionSliderView as ConfigboxViewQuestion_Slider;
use Rovexo\CbxCore\Configurator\Views\QuestionView as ConfigboxViewQuestion;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

#[LegacyName('ConfigboxViewQuestion_Slider')]
class QuestionSliderView extends ConfigboxViewQuestion {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'question_slider';

}