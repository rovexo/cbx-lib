<?php

namespace Rovexo\CbxCore\Configurator\Views;

use Rovexo\CbxCore\Configurator\Views\QuestionRadiobuttonsView as ConfigboxViewQuestion_Radiobuttons;
use Rovexo\CbxCore\Configurator\Views\QuestionView as ConfigboxViewQuestion;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

#[LegacyName('ConfigboxViewQuestion_Radiobuttons')]
class QuestionRadiobuttonsView extends ConfigboxViewQuestion {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'question_radiobuttons';

	/**
	 * @inheritDoc
	 */
	protected function hasNarrowTiles() {
		return (bool) $this->hasAnswerPictures;
	}

}
