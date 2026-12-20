<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewQuestion_Images extends ConfigboxViewQuestion {

	/**
	 * @inheritDoc
	 */
	protected function hasNarrowTiles() {
		return (count($this->answers) > 1);
	}

}
