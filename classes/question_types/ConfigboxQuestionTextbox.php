<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The stock "text box" question type: a single line.
 *
 * The selection is the entered value itself. With an input restriction of integer or decimal
 * the base class treats it as a number (min/max bounds, a numeric `selected` field), otherwise as
 * text. Nothing to add here.
 *
 * @see ConfigboxQuestion::getRuleFields()
 */
class ConfigboxQuestionTextbox extends ConfigboxQuestion {

	/**
	 * @inheritDoc The text types read the same selection - what was typed, compared as text or, with
	 * a numeric input restriction, as a number - so a saved question may move between them; the
	 * choices type only adds a suggested list on top.
	 */
	public static function getCompatibleTypes() {
		return array('textbox', 'textarea', 'choices');
	}

	/**
	 * A text box with "Is the number entered the quantity ordered?" switched on (drives_cart_quantity)
	 * is the cart line's quantity: the configurator's entry and the basket's quantity are one number,
	 * and a calculation reads it as this question's number - quantity breaks, a price table by
	 * quantity. Prices stay per piece (the cart multiplies by the quantity).
	 *
	 * @inheritDoc
	 */
	public function providesCartQuantity() {
		return !empty($this->drives_cart_quantity);
	}

	/**
	 * @inheritDoc The entry as a whole number of at least 1; null for an empty or unusable entry.
	 */
	public function getCartQuantity($selection) {

		if ($selection === null || trim((string) $selection) === '' || !is_numeric(str_replace(',', '.', trim((string) $selection)))) {
			return null;
		}

		$quantity = (int) round((float) str_replace(',', '.', trim((string) $selection)));

		return ($quantity >= 1) ? $quantity : null;
	}

	/**
	 * @inheritDoc The quantity is the whole entry.
	 */
	public function applyCartQuantity($selection, $quantity) {
		return (string) max(1, (int) $quantity);
	}

	/**
	 * A quantity entry is a whole number of at least 1, whatever the input restriction says - a
	 * fraction of a cabinet or zero cabinets is no order.
	 *
	 * @inheritDoc
	 */
	public function isValidValue($selection) {

		if ($this->providesCartQuantity() && $selection !== null && trim((string) $selection) !== '') {
			$entry = trim((string) $selection);
			if (!preg_match('/^\d+$/', $entry) || (int) $entry < 1) {
				return KText::_('QUESTION_QUANTITY_WHOLE_NUMBER', 'Please enter a whole number of at least 1.');
			}
		}

		return parent::isValidValue($selection);
	}

}
