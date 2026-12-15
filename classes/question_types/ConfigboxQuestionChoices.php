<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The stock "choices plus text field" question type: a fixed list of values the admin typed into
 * the question's `choices` column (one per line), plus a free text entry.
 *
 * The values are not answer records, so the type lists them through getChoiceList() for the API
 * and declares the `selected` field as a choice among them.
 *
 * @see ConfigboxQuestion::getRuleFields()
 */
class ConfigboxQuestionChoices extends ConfigboxQuestion {

	/**
	 * @inheritDoc The text types read the same selection - what was typed - so a saved question may
	 * move between them; this type only adds the suggested list on top, which the others ignore.
	 */
	public static function getCompatibleTypes() {
		return array('textbox', 'textarea', 'choices');
	}

	/**
	 * @inheritDoc
	 */
	public function getChoiceList() {

		if ((string) $this->choices === '') {
			return null;
		}

		$list = array_values(array_filter(array_map('trim', preg_split('/\r\n|\r|\n/', (string) $this->choices)), 'strlen'));

		return count($list) ? $list : null;

	}

	protected function getSelectedField() {

		$list = $this->getChoiceList();

		$field = parent::getSelectedField();
		$field->label = KText::_('Answer in %s');
		$field->kind = ConfigboxQuestionField::KIND_CHOICE;
		$field->choices = ($list === null) ? array() : array_combine($list, $list);
		$field->description = 'One of the listed choices, or the text entered instead, "" when nothing is.';

		return $field;

	}

}
