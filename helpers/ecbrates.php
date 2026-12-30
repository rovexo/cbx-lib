<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Pricing\Currency\EcbRates;

/**
 * ConfigboxEcbRates - the name from before the namespaces. Every method forwards to the service EcbRates
 * (Rovexo\CbxCore\Pricing\Currency); new code asks for that. What callers always passed (numbers as text, NULL) is cast here,
 * and a rate goes out as the plain record {rate, date, source} it always was.
 *
 * @see docs/internal/modernization/old-and-new-names.md
 */
class ConfigboxEcbRates {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	const FEED_90_DAYS = EcbRates::FEED_90_DAYS;
	const FEED_HISTORY = EcbRates::FEED_HISTORY;

	/** @see EcbRates::rateOn() */
	public static function rateOn($currency, $date) {
		return Cbx::get(EcbRates::class)->rateOn((string) $currency, (string) $date);
	}

	/** @see EcbRates::rateForPeriodEnd() */
	public static function rateForPeriodEnd($currency, $periodEnd) {
		$rate = Cbx::get(EcbRates::class)->rateForPeriodEnd((string) $currency, (string) $periodEnd);
		return $rate ? $rate->toRecord() : NULL;
	}

	/** @see EcbRates::latestRate() */
	public static function latestRate($currency, $notAfter = '') {
		$rate = Cbx::get(EcbRates::class)->latestRate((string) $currency, (string) $notAfter);
		return $rate ? $rate->toRecord() : NULL;
	}

	/** @see EcbRates::toEur() */
	public static function toEur($amount, $currency, $rate) {
		return Cbx::get(EcbRates::class)->toEur((float) $amount, (string) $currency, (float) $rate);
	}

	/** @see EcbRates::setManual() */
	public static function setManual($currency, $date, $rate) {
		Cbx::get(EcbRates::class)->setManual((string) $currency, (string) $date, (float) $rate);
	}

	/** @see EcbRates::fetch() */
	public static function fetch($fullHistory = false) {
		return Cbx::get(EcbRates::class)->fetch((bool) $fullHistory);
	}

	/** @see EcbRates::getFeedUrl() */
	public static function getFeedUrl($fullHistory = false) {
		return Cbx::get(EcbRates::class)->getFeedUrl((bool) $fullHistory);
	}

}
