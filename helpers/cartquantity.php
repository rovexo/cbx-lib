<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxCartQuantity - the quantities a cart line may carry: whole numbers from 1 to a maximum.
 *
 * The maximum is the product's own limit where it has one - the "Maximum" of the question that is the
 * line's quantity (a text box with "Is the number entered the quantity ordered?" and validation on) - and
 * DEFAULT_MAX for every other line; a line that already carries more than that (a quantity typed in the
 * configurator, an amended quote) keeps what it has as its maximum, so it can be
 * stepped down. The cart page's stepper shows the range ("Enter a whole number between 1 and 99,999.") and the quantity task refuses what lies outside it (ConfigboxControllerCart::setCartPositionQuantity,
 * which also serves the runtime API, MCP and the advisor) - both ask this class, so they never disagree.
 */
class ConfigboxCartQuantity {

	/** The most a line may carry where its product sets no limit of its own */
	const DEFAULT_MAX = 99999;

	/**
	 * @param ConfigboxCartPositionData|object $position a cart line (needs id, prod_id and quantity)
	 * @return int The largest quantity the line may carry
	 */
	public static function getMaximum($position) {

		$question = ConfigboxQuestion::getCartQuantityQuestion((int) $position->prod_id);

		if ($question && $question->validate) {
			$limit = $question->getMaximumValue(ConfigboxConfiguration::getInstance((int) $position->id)->getSelections());
			if ($limit !== null && is_numeric($limit) && (int) floor((float) $limit) >= 1) {
				return (int) floor((float) $limit);
			}
		}

		return max(self::DEFAULT_MAX, (int) $position->quantity);
	}

	/**
	 * @param mixed $value what was sent (the raw request value)
	 * @param int $maximum
	 * @return int|null The quantity, or null when it is no whole number from 1 to $maximum ('2.5', '3abc', '0')
	 */
	public static function parse($value, $maximum) {

		$value = trim((string) $value);

		if (!preg_match('/^\d{1,10}$/', $value)) {
			return null;
		}

		$quantity = (int) $value;

		return ($quantity >= 1 && $quantity <= (int) $maximum) ? $quantity : null;
	}

	/**
	 * @param int $maximum
	 * @return string "Enter a whole number between 1 and 99,999." - the number as the language groups its digits
	 */
	public static function getRangeMessage($maximum) {
		return sprintf(KText::_('CART_QUANTITY_RANGE', 'Enter a whole number between 1 and %s.'), ConfigboxCurrencyHelper::getFormattedInteger($maximum));
	}

}
