<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The stock "multi line text box" question type: several lines.
 *
 * The selection is the entered value itself. With an input restriction of integer or decimal
 * the base class treats it as a number (min/max bounds, a numeric `selected` field), otherwise as
 * text. Nothing to add here.
 *
 * @see ConfigboxQuestion::getRuleFields()
 */
class ConfigboxQuestionTextarea extends ConfigboxQuestion {

	/**
	 * @inheritDoc The text types read the same selection - what was typed - so a saved question may
	 * move between them; the choices type only adds a suggested list on top.
	 */
	public static function getCompatibleTypes() {
		return array('textbox', 'textarea', 'choices');
	}

}
