<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewQuestion_Textarea extends ConfigboxViewQuestion {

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
