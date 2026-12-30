<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Pricing\Tax\EuVatRates;

/**
 * ConfigboxEuVatRates - the name from before the namespaces. Every method forwards to the service EuVatRates
 * (Rovexo\CbxCore\Pricing\Tax); new code asks for that. What callers always passed (numbers as text, NULL) is cast here,
 * and what goes out is what it always was: a scheduled change as the array {country_code, category, rate, valid_from},
 * a class's table as the plain record {classId, category, rows[]}.
 *
 * @see docs/internal/modernization/old-and-new-names.md
 */
class ConfigboxEuVatRates {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	const STANDARD = EuVatRates::STANDARD;
	const REDUCED = EuVatRates::REDUCED;
	const REDUCED_LOW = EuVatRates::REDUCED_LOW;
	const SUPER_REDUCED = EuVatRates::SUPER_REDUCED;
	const ZERO = EuVatRates::ZERO;
	const PARKING = EuVatRates::PARKING;

	const CATEGORIES = EuVatRates::CATEGORIES;

	const COUNTRIES = EuVatRates::COUNTRIES;

	/** @see EuVatRates::getCategoryChoices() */
	public static function getCategoryChoices($withNone = true) {
		return Cbx::get(EuVatRates::class)->getCategoryChoices((bool) $withNone);
	}

	/** @see EuVatRates::rateFor() */
	public static function rateFor($countryCode, $category, $date = '') {
		// Only the empty text ever meant today. NULL was no day at all, and no rate applies on no day
		if ($date !== '' && (string) $date === '') {
			return NULL;
		}
		return Cbx::get(EuVatRates::class)->rateFor((string) $countryCode, (string) $category, (string) $date);
	}

	/** @see EuVatRates::gaps() */
	public static function gaps($category, $date = '') {
		// As in rateFor(): on no day no state has a rate, so every one is a gap
		if ($date !== '' && (string) $date === '') {
			return EuVatRates::COUNTRIES;
		}
		return Cbx::get(EuVatRates::class)->gaps((string) $category, (string) $date);
	}

	/** @see EuVatRates::scheduledChanges() */
	public static function scheduledChanges() {
		$changes = array();
		foreach (Cbx::get(EuVatRates::class)->scheduledChanges() as $rate) {
			$changes[] = $rate->toRecord();
		}
		return $changes;
	}

	/** @see EuVatRates::forget() */
	public static function forget() {
		Cbx::get(EuVatRates::class)->forget();
	}

	/** @see EuVatRates::seed() */
	public static function seed(array $rates, $source) {
		return Cbx::get(EuVatRates::class)->seed($rates, (string) $source);
	}

	/** @see EuVatRates::memberStateName() */
	public static function memberStateName($code) {
		return Cbx::get(EuVatRates::class)->memberStateName((string) $code);
	}

	/** @see EuVatRates::getClassTable() */
	public static function getClassTable($classId) {
		return Cbx::get(EuVatRates::class)->getClassTable((int) $classId)->record;
	}

	/** @see EuVatRates::getClassCategory() */
	public static function getClassCategory($classId) {
		return Cbx::get(EuVatRates::class)->getClassCategory((int) $classId);
	}

	/** @see EuVatRates::getClassOverrides() */
	public static function getClassOverrides($classId) {
		return Cbx::get(EuVatRates::class)->getClassOverrides((int) $classId);
	}

	/** @see EuVatRates::setClassCategory() */
	public static function setClassCategory($classId, $category) {
		return Cbx::get(EuVatRates::class)->setClassCategory((int) $classId, (string) $category);
	}

	/** @see EuVatRates::setClassOverride() */
	public static function setClassOverride($classId, $countryCode, $rate) {
		return Cbx::get(EuVatRates::class)->setClassOverride((int) $classId, (string) $countryCode, ($rate === NULL) ? NULL : (float) $rate);
	}

	/** @see EuVatRates::getShippedSource() */
	public static function getShippedSource() {
		return Cbx::get(EuVatRates::class)->getShippedSource();
	}

}
