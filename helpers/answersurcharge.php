<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Answer prices as a surcharge (Settings > Configurator > "Answer prices": "What it costs more or less").
 *
 * With the setting on, an answer of a choice question shows what it costs more or less than the answer
 * chosen now, in the place of its price: "+ € 370.00", "− € 330.00" (a real minus sign), "same price".
 * The chosen answer says "selected". With nothing chosen yet each answer is compared with no answer, and
 * an answer without a price says "no extra cost". Where every answer of a question costs the same there
 * is no price text at all. A check box always shows what it adds. A monthly (recurring) price gets a line
 * of its own, only where it differs. The overview, the price bar, the cart and every document keep the
 * full prices: they must add up.
 *
 * The texts are made here only, from the prices the customer would see anyway (net or gross, their own
 * price list, the current quantity - ConfigboxAnswer::getPrice()), for the page (ConfigboxViewQuestion)
 * and for every selection's pricing update (ConfigboxModelCartposition::getPricing()), so a rule that
 * changes a price after a selection changes all texts of the question together.
 *
 * Every key the texts travel under names a price (priceSurcharge...), so where a customer may not see
 * prices, ConfigboxConfiguratorApiHelper::pricingForBrowser() drops them with the figures: no surcharge,
 * and no "same price" either, which would tell the prices too.
 *
 * Customizable: the texts are KText keys (ANSWER_SURCHARGE_*, overrides.ini). A store that wants other
 * rules listens to the observer event onConfigboxAnswerSurcharges, fired with the texts of one question
 * after they are made: (array &$texts, string $questionType, array $prices, int|null $selectedAnswerId).
 * What it leaves in $texts is shown, on the page and after every selection.
 */
class ConfigboxAnswerSurchargeHelper {

	/**
	 * @var string[] The question types whose answers are a choice of one: their prices become surcharges.
	 * A check box (one answer, on or off) shows what it adds.
	 */
	public static $choiceTypes = array('radiobuttons', 'images', 'dropdown');

	/**
	 * @return bool Whether the store shows answer prices as a surcharge
	 */
	public static function isOn() {
		return (CbSettings::getInstance()->get('answer_price_display') == 'surcharge');
	}

	/**
	 * The texts of one question's answers.
	 *
	 * @param string $questionType The question's question_type
	 * @param array $prices [answerId => ['price' => float, 'priceRecurring' => float]] in the shown basis
	 * @param int|null $selectedAnswerId The answer chosen now, null for none
	 * @param string $recurringLabel The recurring prices' label ("per month"), '' for none
	 * @return array [answerId => [
	 *     'priceSurchargeText' => string, 'priceSurchargeSpoken' => string, 'priceSurchargeIsAmount' => bool,
	 *     'priceRecurringSurchargeText' => string, 'priceRecurringSurchargeSpoken' => string,
	 *   ]] - '' where nothing is shown. The keys name a price (see the class).
	 */
	public static function getTexts($questionType, $prices, $selectedAnswerId, $recurringLabel = '') {

		$texts = static::makeTexts($questionType, $prices, $selectedAnswerId, $recurringLabel);

		KenedoObserver::triggerEvent('onConfigboxAnswerSurcharges', array(&$texts, $questionType, $prices, $selectedAnswerId));

		return $texts;
	}

	/**
	 * getTexts() without the observer event.
	 *
	 * @param string $questionType
	 * @param array $prices
	 * @param int|null $selectedAnswerId
	 * @param string $recurringLabel
	 * @return array
	 */
	protected static function makeTexts($questionType, $prices, $selectedAnswerId, $recurringLabel = '') {

		$texts = array();

		$isChoice = in_array($questionType, static::$choiceTypes, true);

		if ($selectedAnswerId !== null && !isset($prices[$selectedAnswerId])) {
			$selectedAnswerId = null;
		}

		$regular = static::getKindTexts($prices, 'price', $selectedAnswerId, $isChoice, '');
		$recurring = static::getKindTexts($prices, 'priceRecurring', $selectedAnswerId, $isChoice, $recurringLabel);

		// "selected", "same price" and "no extra cost" once per answer: on the one-off line, or on the
		// monthly one where only the monthly prices differ.
		$regularVaries = static::varies($prices, 'price');

		foreach ($prices as $answerId => $price) {

			$one = $regular[$answerId];
			$two = $recurring[$answerId];

			if ($regularVaries || $isChoice == false) {
				if ($two['isAmount'] == false) {
					$two = array('text' => '', 'spoken' => '', 'isAmount' => false);
				}
			}
			elseif ($one['isAmount'] == false) {
				$one = array('text' => '', 'spoken' => '', 'isAmount' => false);
			}

			$texts[$answerId] = array(
				'priceSurchargeText' => $one['text'],
				'priceSurchargeSpoken' => $one['spoken'],
				'priceSurchargeIsAmount' => $one['isAmount'],
				'priceRecurringSurchargeText' => $two['text'],
				'priceRecurringSurchargeSpoken' => $two['spoken'],
			);
		}

		return $texts;
	}

	/**
	 * The question's longest text over every answer that could be chosen - the room each answer keeps for its
	 * price (answer_pricing.php's sizer), so nothing in a tile moves and no compact answer moves to another row
	 * when the choice changes. '' where no text is shown.
	 *
	 * @param string $questionType
	 * @param array $prices See getTexts()
	 * @param string $recurringLabel
	 * @return string
	 */
	public static function getLongestText($questionType, $prices, $recurringLabel = '') {

		$isChoice = in_array($questionType, static::$choiceTypes, true);

		if (count($prices) == 0 || ($isChoice && !static::varies($prices, 'price') && !static::varies($prices, 'priceRecurring'))) {
			return '';
		}

		// The widest a text can be: the largest difference between two answers, or the largest price (compared
		// with no answer), and the words - one pass, not every answer against every other
		$candidates = array();
		if ($isChoice) {
			$candidates[] = KText::_('ANSWER_SURCHARGE_SELECTED', 'selected');
			$candidates[] = KText::_('ANSWER_SURCHARGE_SAME_PRICE', 'same price');
			$candidates[] = KText::_('ANSWER_SURCHARGE_NO_EXTRA_COST', 'no extra cost');
		}

		foreach (array('price' => '', 'priceRecurring' => $recurringLabel) as $key => $label) {
			$values = array();
			foreach ($prices as $price) {
				$values[] = round((float) $price[$key], 2);
			}
			$spread = max($values) - min($values);
			$largest = max(array_map('abs', $values));
			foreach (array($spread, $largest) as $amount) {
				if ($amount != 0) {
					$candidates[] = static::amountTexts($amount, $label, true)['text'];
					$candidates[] = static::amountTexts(-$amount, $label, true)['text'];
				}
			}
		}

		$longest = '';
		foreach ($candidates as $text) {
			if (mb_strlen($text) > mb_strlen($longest)) {
				$longest = $text;
			}
		}

		return $longest;
	}

	/**
	 * @param array $prices
	 * @param string $key 'price' or 'priceRecurring'
	 * @param int|null $selectedAnswerId
	 * @param bool $isChoice
	 * @param string $label
	 * @return array [answerId => ['text' => string, 'spoken' => string, 'isAmount' => bool]]
	 */
	protected static function getKindTexts($prices, $key, $selectedAnswerId, $isChoice, $label) {

		$out = array();
		$none = array('text' => '', 'spoken' => '', 'isAmount' => false);

		// A check box: what it adds, on or off
		if ($isChoice == false) {
			foreach ($prices as $answerId => $price) {
				$amount = round((float) $price[$key], 2);
				$out[$answerId] = ($amount == 0) ? $none : static::amountTexts($amount, $label, false);
			}
			return $out;
		}

		// All answers cost the same: no price text at all
		if (static::varies($prices, $key) == false) {
			foreach ($prices as $answerId => $price) {
				$out[$answerId] = $none;
			}
			return $out;
		}

		$basis = ($selectedAnswerId === null) ? 0.0 : (float) $prices[$selectedAnswerId][$key];

		foreach ($prices as $answerId => $price) {

			if ($selectedAnswerId !== null && $answerId == $selectedAnswerId) {
				// The control already says it is chosen: nothing more to read out
				$out[$answerId] = array('text' => KText::_('ANSWER_SURCHARGE_SELECTED', 'selected'), 'spoken' => '', 'isAmount' => false);
				continue;
			}

			$difference = round((float) $price[$key] - $basis, 2);

			if ($difference == 0) {
				if ($selectedAnswerId === null) {
					$out[$answerId] = array('text' => KText::_('ANSWER_SURCHARGE_NO_EXTRA_COST', 'no extra cost'), 'spoken' => KText::_('ANSWER_SURCHARGE_NO_EXTRA_COST', 'no extra cost'), 'isAmount' => false);
				}
				else {
					$out[$answerId] = array('text' => KText::_('ANSWER_SURCHARGE_SAME_PRICE', 'same price'), 'spoken' => KText::_('ANSWER_SURCHARGE_SAME_PRICE_SPOKEN', 'same price as your choice'), 'isAmount' => false);
				}
				continue;
			}

			$out[$answerId] = static::amountTexts($difference, $label, $selectedAnswerId !== null);
		}

		return $out;
	}

	/**
	 * @param float $difference
	 * @param string $label The recurring label, '' for the one-off price
	 * @param bool $comparedWithChoice false: compared with no answer (nothing chosen, a check box)
	 * @return array ['text' => string, 'spoken' => string, 'isAmount' => true]
	 */
	protected static function amountTexts($difference, $label, $comparedWithChoice) {

		$amount = cbprice(abs($difference));
		if ($label !== '') {
			$amount .= ' '.$label;
		}

		if ($difference > 0) {
			$text = sprintf(KText::_('ANSWER_SURCHARGE_MORE', '+ %s'), $amount);
			$spoken = $comparedWithChoice ? sprintf(KText::_('ANSWER_SURCHARGE_MORE_SPOKEN', '%s more than your choice'), $amount) : sprintf(KText::_('ANSWER_SURCHARGE_MORE_NO_CHOICE_SPOKEN', '%s more'), $amount);
		}
		else {
			$text = sprintf(KText::_('ANSWER_SURCHARGE_LESS', '− %s'), $amount);
			$spoken = sprintf(KText::_('ANSWER_SURCHARGE_LESS_SPOKEN', '%s less than your choice'), $amount);
		}

		return array('text' => $text, 'spoken' => $spoken, 'isAmount' => true);
	}

	/**
	 * @param array $prices
	 * @param string $key
	 * @return bool Whether the answers' prices of that kind differ
	 */
	protected static function varies($prices, $key) {
		$seen = array();
		foreach ($prices as $price) {
			$seen[(string) round((float) $price[$key], 2)] = true;
		}
		return count($seen) > 1;
	}

}
