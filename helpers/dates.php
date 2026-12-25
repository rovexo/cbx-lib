<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Counting with days, for calculations, rules and the date limits of calendar questions.
 *
 * IN A FORMULA A DATE IS A UNIX TIMESTAMP - that is what the term "Date in <question>" reads
 * (ConfigboxQuestionCalendar::getComparableValue()). The three formula functions here take and return
 * such timestamps, so a formula never has to know about seconds: `date + 5` with the plain operator
 * adds five SECONDS, plusDays(date, 5) adds five days.
 *
 * 0 STANDS FOR "NO DATE" (an unanswered question reads as 0 in a formula). So 1970-01-01 cannot be told
 * from "nothing" where the server's time zone is UTC - the price of formulas knowing numbers only.
 *
 * @see ConfigboxCalcTermFunction::getAllowedFunctions()
 * @see ConfigboxConditionDateDifference
 * @see ConfigboxQuestionCalendar::getMinimumValue()
 */
class ConfigboxDatesHelper {

	/**
	 * Numbers closer to 0 than this are not taken for a date: they are a count (of days, of pieces) that
	 * ended up where a date belongs. It is a little over a day of 1970.
	 */
	const SMALLEST_TIMESTAMP = 100000;

	/**
	 * Formula function "Today": the start of the current day in the store's time zone, as a timestamp.
	 *
	 * @return int
	 */
	public static function today() {
		return (int) strtotime(self::getToday());
	}

	/**
	 * Today's date in the store's time zone - one day for every visitor, wherever they and the server are.
	 *
	 * @return string YYYY-MM-DD
	 */
	public static function getToday() {
		return KenedoTimeHelper::getFormattedIn('now', 'Y-m-d', ConfigboxTimeZoneHelper::getStoreZoneName());
	}

	/**
	 * Formula function "Days between": whole days from the first date to the second. Negative when the
	 * second is earlier, 0 on the same day - and 0 when one of the dates is missing.
	 *
	 * @param int|float|string|null $from Timestamp or date
	 * @param int|float|string|null $to Timestamp or date
	 * @return int
	 */
	public static function daysBetween($from = 0, $to = 0) {
		$days = self::getDifference($from, $to);
		return ($days === null) ? 0 : $days;
	}

	/**
	 * Formula function "Date plus days": the date that many days later (earlier with a negative number).
	 * Parts of a day are rounded. 0 - no date - when the date is missing.
	 *
	 * @param int|float|string|null $date Timestamp or date
	 * @param int|float $days
	 * @return int
	 */
	public static function plusDays($date = 0, $days = 0) {

		$day = self::getDay($date);

		if ($day === null) {
			return 0;
		}

		return (int) strtotime($day.' '.sprintf('%+d', (int) round((float) $days)).' days');

	}

	/**
	 * Whole days from one date to the other, or null when one of them is missing. Counted on the
	 * calendar, so the hour that daylight saving takes or gives does not matter.
	 *
	 * @param int|float|string|null $from Timestamp or date
	 * @param int|float|string|null $to Timestamp or date
	 * @return int|null
	 */
	public static function getDifference($from, $to) {

		$fromDay = self::getDay($from);
		$toDay = self::getDay($to);

		if ($fromDay === null || $toDay === null) {
			return null;
		}

		return (int) round((strtotime($toDay.' 00:00:00 UTC') - strtotime($fromDay.' 00:00:00 UTC')) / 86400);

	}

	/**
	 * Whether a text is a date that exists. strtotime() alone takes February 31 for a day in March.
	 *
	 * @param mixed $value
	 * @return bool
	 */
	public static function isDate($value) {

		if (is_string($value) === false || strtotime($value) === false) {
			return false;
		}

		if (preg_match('/^(\d{4})-(\d{1,2})-(\d{1,2})(\D|$)/', trim($value), $parts)) {
			return checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1]);
		}

		return true;

	}

	/**
	 * The day a value names: a timestamp as formulas carry it, or a date as a selection or a column holds it.
	 *
	 * @param int|float|string|null $value
	 * @return string|null YYYY-MM-DD, null for "no date" (empty, 0, a number that is no timestamp, no date at all)
	 */
	public static function getDay($value) {

		if ($value === null || $value === '' || is_scalar($value) === false || is_bool($value)) {
			return null;
		}

		if (is_numeric($value)) {
			return (abs((float) $value) < self::SMALLEST_TIMESTAMP) ? null : date('Y-m-d', (int) $value);
		}

		$timestamp = strtotime((string) $value);

		return ($timestamp === false) ? null : date('Y-m-d', $timestamp);

	}

	/**
	 * Whether a calculation returns a date. Known for formulas only: a matrix holds numbers, and a code calculation that
	 * is to show a date returns it as text.
	 *
	 * @param int $calculationId
	 * @return bool
	 */
	public static function isDateCalculation($calculationId) {

		// Calculations being looked at: two that use each other must not go round for ever
		static $open = array();

		$calculationId = (int) $calculationId;

		if ($calculationId === 0 || isset($open[$calculationId])) {
			return false;
		}

		$calculation = ConfigboxCacheHelper::getCalculation($calculationId);

		if (empty($calculation) || $calculation->type !== 'formula') {
			return false;
		}

		$open[$calculationId] = true;

		try {
			return self::isDateFormula(json_decode((string) $calculation->calc, true));
		}
		finally {
			unset($open[$calculationId]);
		}

	}

	/**
	 * Whether a formula, or one parameter of a function in it, comes to a date: it is a single term that returns one.
	 * With operators it is a number; days are added with the function "Date plus days".
	 *
	 * @param array[]|mixed $terms
	 * @return bool
	 * @see ConfigboxCalcTerm::returnsDate()
	 */
	public static function isDateFormula($terms) {

		if (is_array($terms) === false || count($terms) !== 1) {
			return false;
		}

		$term = reset($terms);

		// Brackets around it
		if (is_array($term) && isset($term['type']) === false) {
			return self::isDateFormula($term);
		}

		if (is_array($term) === false) {
			return false;
		}

		return ConfigboxCalcTerm::getTerm($term['type'])->returnsDate($term);

	}

	/**
	 * A date in the store's date format, for customers.
	 *
	 * @param int|float|string|null $value Timestamp or date
	 * @return string '' for "no date"
	 */
	public static function getFormatted($value) {
		$day = self::getDay($value);
		return ($day === null) ? '' : KenedoTimeHelper::getFormattedOnly($day, KText::_('CALENDAR_DATE_FORMAT_PHP'));
	}

}
