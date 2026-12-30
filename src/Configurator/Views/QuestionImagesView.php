<?php

namespace Rovexo\CbxCore\Configurator\Views;

use Rovexo\CbxCore\Configurator\Views\QuestionImagesView as ConfigboxViewQuestion_Images;
use Rovexo\CbxCore\Configurator\Views\QuestionView as ConfigboxViewQuestion;
use Rovexo\CbxCore\Framework\Compat\LegacyName;

use function count;

#[LegacyName('ConfigboxViewQuestion_Images')]
class QuestionImagesView extends ConfigboxViewQuestion {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'question_images';

	/**
	 * @inheritDoc
	 */
	protected function hasNarrowTiles() {
		return (count($this->answers) > 1);
	}

}
