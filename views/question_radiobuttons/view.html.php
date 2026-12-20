<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewQuestion_Radiobuttons extends ConfigboxViewQuestion {

	/**
	 * @inheritDoc
	 */
	protected function hasNarrowTiles() {
		return (bool) $this->hasAnswerPictures;
	}

}
