<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Says which of a product's calculations give a price away, so that an endpoint that evaluates any
 * calculation (configuratorpage/getCalculationResult) does not tell what the page hides.
 *
 * A calculation gives a price away when
 *   - a question or an answer uses it as its price, regular or recurring, also for one customer group only
 *   - its formula or code reads a price (the fields `price`, `priceRecurring`, `selectedAnswer.price`, ...)
 *   - it works with a calculation that gives a price away
 *   - nothing but price calculations use it: a rate per square metre is as telling as the price itself
 *
 * Everything else - lengths, weights, quantities, limits, texts - is no price and stays available.
 *
 * A store can say otherwise with the event onConfigBoxGetCalculationPriceKinds (a sub-calculation that
 * its own question type shows, for example).
 */
class ConfigboxCalculationPrices {

	/** @var array[] Memo of getPriceKinds(): [productId][calculationId] => kinds */
	protected static $kinds = array();

	/**
	 * Whether THIS customer may be told what a calculation comes to.
	 *
	 * @param int $calculationId
	 * @param int $productId The product the calculation belongs to
	 * @return bool
	 */
	public static function mayShowResult($calculationId, $productId) {

		$shown = ConfigboxConfiguratorApiHelper::getShownPrices($productId);

		if ($shown['questions'] && $shown['questionsRecurring']) {
			return true;
		}

		$kinds = self::getPriceKinds($calculationId, $productId);

		return ($shown['questions'] || in_array('regular', $kinds, true) == false)
			&& ($shown['questionsRecurring'] || in_array('recurring', $kinds, true) == false);
	}

	/**
	 * @param int $calculationId
	 * @param int $productId
	 * @return string[] The prices the calculation's result gives away: 'regular', 'recurring', both or none
	 */
	public static function getPriceKinds($calculationId, $productId) {

		$calculationId = (int) $calculationId;
		$productId = (int) $productId;

		if (isset(self::$kinds[$productId]) == false) {
			self::$kinds[$productId] = self::findPriceKinds($productId);
		}

		$kinds = isset(self::$kinds[$productId][$calculationId]) ? self::$kinds[$productId][$calculationId] : array();

		KenedoObserver::triggerEvent('onConfigBoxGetCalculationPriceKinds', array(&$kinds, $calculationId, $productId));

		return $kinds;
	}

	/** Forgets what was found - after a calculation or its use changed within one request. */
	public static function forget() {
		self::$kinds = array();
	}

	/**
	 * @param int $productId
	 * @return array[] calculationId => kinds, only for the calculations that give a price away
	 */
	protected static function findPriceKinds($productId) {

		$calculations = ConfigboxCacheHelper::getCalculationsForProduct($productId) ?: array();

		if (!$calculations) {
			return array();
		}

		$uses = self::getUses($productId);
		$kinds = array();
		$parts = array();

		foreach ($calculations as $id => $calculation) {
			$found = self::readCalculation($calculation);
			$kinds[$id] = $found['kinds'] + (isset($uses['prices'][$id]) ? $uses['prices'][$id] : array());
			$parts[$id] = array_intersect_key($found['parts'], $calculations);
		}

		// Up: what works with a price calculation gives that price away. Repeated until nothing is new, so
		// the order does not matter and calculations that refer to each other do no harm.
		do {
			$changed = false;
			foreach ($parts as $id => $partIds) {
				foreach ($partIds as $partId => $true) {
					$sum = $kinds[$id] + $kinds[$partId];
					$changed = $changed || (count($sum) > count($kinds[$id]));
					$kinds[$id] = $sum;
				}
			}
		} while ($changed);

		// Down: a part that only price calculations work with, and nothing else uses
		$users = array();
		foreach ($parts as $id => $partIds) {
			foreach ($partIds as $partId => $true) {
				$users[$partId][$id] = true;
			}
		}

		do {
			$changed = false;
			foreach ($users as $partId => $userIds) {
				if ($kinds[$partId] || isset($uses['other'][$partId])) {
					continue;
				}
				$sum = array();
				foreach ($userIds as $id => $true) {
					if (!$kinds[$id]) {
						continue 2;
					}
					$sum += $kinds[$id];
				}
				$kinds[$partId] = $sum;
				$changed = true;
			}
		} while ($changed);

		return array_map('array_keys', array_filter($kinds));
	}

	/**
	 * Where a product's questions and answers use calculations.
	 *
	 * @param int $productId
	 * @return array{prices: array[], other: bool[]} 'prices': [calculationId][kind] => true; 'other': the
	 *                                               calculations used for a limit, a weight or a text
	 */
	protected static function getUses($productId) {

		$db = KenedoPlatform::getDb();

		// The calculations whose results a question shows in its text count as other uses, too
		$infoColumns = '';
		foreach (ConfigboxQuestionCalculatedinfo::getCalculationProperties(true) as $column) {
			$infoColumns .= ', q.`'.$column.'`';
		}

		$db->setQuery("
			SELECT q.`calcmodel`, q.`calcmodel_recurring`, q.`calcmodel_weight`, q.`calcmodel_id_min_val`, q.`calcmodel_id_max_val`, q.`calendar_calc_min`, q.`calendar_calc_max`, q.`text_calcmodel`".$infoColumns."
			FROM `#__configbox_questions` AS q
			INNER JOIN `#__configbox_pages` AS p ON p.id = q.page_id
			WHERE p.`product_id` = ".(int) $productId);
		$questions = $db->loadObjectList() ?: array();

		$db->setQuery("
			SELECT a.`calcmodel`, a.`calcmodel_recurring`, a.`calcmodel_weight`, a.`price_calculation_overrides`, a.`price_recurring_calculation_overrides`
			FROM `#__configbox_answers` AS a
			INNER JOIN `#__configbox_questions` AS q ON q.id = a.question_id
			INNER JOIN `#__configbox_pages` AS p ON p.id = q.page_id
			WHERE p.`product_id` = ".(int) $productId);
		$answers = $db->loadObjectList() ?: array();

		$prices = array();
		$other = array();

		foreach (array_merge($questions, $answers) as $row) {

			foreach (get_object_vars($row) as $column => $value) {

				if (empty($value)) {
					continue;
				}

				$kind = (strpos($column, 'recurring') !== false) ? 'recurring' : 'regular';

				if ($column === 'price_calculation_overrides' || $column === 'price_recurring_calculation_overrides') {
					foreach ((json_decode($value, true) ?: array()) as $override) {
						if (!empty($override['calculation_id'])) {
							$prices[(int) $override['calculation_id']][$kind] = true;
						}
					}
				}
				elseif ($column === 'calcmodel' || $column === 'calcmodel_recurring') {
					$prices[(int) $value][$kind] = true;
				}
				else {
					$other[(int) $value] = true;
				}
			}
		}

		return array('prices' => $prices, 'other' => $other);
	}

	/**
	 * @param ConfigboxCalculationData $calculation
	 * @return array{kinds: bool[], parts: bool[]} 'kinds': the prices it reads itself; 'parts': the ids of the
	 *                                             calculations it works with - both as keys
	 */
	protected static function readCalculation($calculation) {

		$kinds = array();
		$parts = array();

		if ($calculation->type === 'matrix') {
			foreach (array('column_calc_id', 'row_calc_id', 'calcmodel_id_multi') as $column) {
				if (!empty($calculation->$column)) {
					$parts[(int) $calculation->$column] = true;
				}
			}
		}
		elseif ($calculation->type === 'code') {

			$code = (string) $calculation->code;

			if (preg_match_all('/Calculation\(\s*(\d+)/i', $code, $matches)) {
				$parts += array_fill_keys(array_map('intval', $matches[1]), true);
			}
			// QuestionPrice(12), QuestionPriceRecurring(12), QuestionProperty(12.selectedAnswer.price), RegardingQuestion(price)
			if (preg_match_all('/QuestionPrice\w*|(?:QuestionProperty|RegardingQuestion)\([^),]*/i', $code, $matches)) {
				foreach ($matches[0] as $term) {
					$kinds += self::getKindsOfField($term);
				}
			}
		}
		else {
			self::readTerms(json_decode((string) $calculation->calc, true) ?: array(), $kinds, $parts);
		}

		return array('kinds' => $kinds, 'parts' => $parts);
	}

	/**
	 * @param array  $terms A formula's terms, or a function's parameters (lists of terms)
	 * @param bool[] $kinds
	 * @param bool[] $parts
	 */
	protected static function readTerms(array $terms, array &$kinds, array &$parts) {

		foreach ($terms as $term) {

			if (is_array($term) == false) {
				continue;
			}

			if (isset($term['type']) == false) {
				self::readTerms($term, $kinds, $parts);
				continue;
			}

			$term = ConfigboxRulesJsonHelper::normalizeItem($term);
			$type = strtolower((string) $term['type']);

			if ($type === 'calculation' && !empty($term['value'])) {
				$parts[(int) $term['value']] = true;
			}
			elseif ($type === 'questionproperty' && isset($term['field'])) {
				$kinds += self::getKindsOfField($term['field']);
			}

			if (!empty($term['parameters']) && is_array($term['parameters'])) {
				self::readTerms($term['parameters'], $kinds, $parts);
			}
		}
	}

	/**
	 * @param string $field A question's field, or a code calculation's term with it
	 * @return bool[] The price it holds, as key
	 */
	protected static function getKindsOfField($field) {

		// QuestionPrice, QuestionPriceRecurring, price, priceRecurring, selectedAnswer.price, price_recurring
		if (stripos($field, 'price') === false) {
			return array();
		}

		return array((stripos($field, 'recurring') !== false) ? 'recurring' : 'regular' => true);
	}
}
