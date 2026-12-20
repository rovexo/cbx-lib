<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The stock "RAL color picker" question type: one of the RAL colours, stored as its bare code.
 *
 * A selection is the code on its own ("1000"), because that is the only form the engine can read -
 * floatval('RAL 1000') is 0, which would make the colour worth nothing in every calculation and
 * rule. The 'RAL ' prefix is presentation and gets added back when the value is shown. Selections
 * written before that changed still carry the prefix; update script 3.6.4 rewrote the stored ones,
 * and normalizeColorCode() keeps anything it could not reach working.
 *
 * @see ConfigboxQuestion::getRuleFields()
 */
class ConfigboxQuestionRalcolorpicker extends ConfigboxQuestion {

	/**
	 * The bare RAL code of a selection, with a legacy 'RAL ' prefix stripped.
	 *
	 * @param string|null $selection
	 * @return string
	 */
	public static function normalizeColorCode($selection) {

		$selection = trim((string) $selection);

		if (stripos($selection, 'RAL') === 0) {
			$selection = trim(substr($selection, 3));
		}

		return $selection;

	}

	/**
	 * A RAL colour as people read it: code and name, in the reader's language.
	 *
	 * @param string $code The bare code ("5010"); a legacy 'RAL ' prefix is tolerated
	 * @return string "RAL 5010 Gentian blue"; "RAL 9999" for a code that is no RAL colour
	 */
	public static function getColorName($code) {

		$code = self::normalizeColorCode($code);
		$colors = KenedoModel::getModel('ConfigboxModelRalColors')->getColors();

		if (!isset($colors[$code])) {
			return KText::_('RAL').' '.$code;
		}

		return KText::_('RAL').' '.$code.' '.KText::_('RAL_'.$code);

	}

	/**
	 * The colour's code and name, as the field shows it - overviews, the cart, quotes and orders print
	 * the same text.
	 */
	function getOutputValue($selection = null) {

		if ($selection === null) {
			$selection = ConfigboxConfiguration::getInstance()->getSelection($this->id);
		}

		if ($selection === null || self::normalizeColorCode($selection) === '') {
			return '';
		}

		return self::getColorName($selection);

	}

	function getStorableValue($selection) {
		return ($selection === null) ? null : self::normalizeColorCode($selection);
	}

	function getComparableValue($selection) {
		return ($selection === null) ? null : self::normalizeColorCode($selection);
	}

	/**
	 * The colour is a choice among the RAL codes, picked from a dropdown in the rule editor - a chip
	 * per colour would be two hundred chips.
	 */
	protected function getSelectedField() {

		$choices = array();
		foreach (KenedoModel::getModel('ConfigboxModelRalColors')->getColors() as $code => $color) {
			$choices[(string) $code] = 'RAL '.$code;
		}

		$field = parent::getSelectedField();
		$field->label = KText::_('Color in %s');
		$field->kind = ConfigboxQuestionField::KIND_CHOICE;
		$field->choices = $choices;
		$field->selectInput = true;
		$field->description = 'The RAL colour code without the "RAL " prefix, e.g. "3020", "" when none is picked.';

		return $field;

	}

}
