<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Pricing\Tax\DistanceSalesThreshold;
use Rovexo\CbxCore\Pricing\Currency\EuroAmounts;
use Rovexo\CbxCore\Pricing\Tax\OneStopShop;

/**
 * ConfigboxOss - the name from before the namespaces. Every method forwards to one of three services
 * (Rovexo\CbxCore\Pricing\Tax); new code asks for those:
 *   OneStopShop             the scheme: the store's mode, whose VAT rate a consumer in another member state pays,
 *                           gross prices kept the same
 *   DistanceSalesThreshold  the EUR 10,000 threshold: what was sold to consumers in other member states
 *   EuroAmounts             amounts in euro, in a store of any currency
 * What callers always passed (numbers as text, NULL) is cast here, and what goes out is the plain record it always
 * was: {year, current, previous, threshold, exceeded, share, warn, countedAt, passedOn, previousPassedOn} from
 * thresholdStatus() (the same one for the whole request), {total, passedOn} from countYearDetailed().
 *
 * @see docs/internal/modernization/old-and-new-names.md
 */
class ConfigboxOss {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	const MODE_OFF = OneStopShop::MODE_OFF;
	const MODE_THRESHOLD = OneStopShop::MODE_THRESHOLD;
	const MODE_REGISTERED = OneStopShop::MODE_REGISTERED;

	/** EUR, Art. 59c(1)(c) Directive 2006/112/EC */
	const THRESHOLD_EUR = DistanceSalesThreshold::AMOUNT_EUR;

	/** The dashboard warns from this share of the threshold on */
	const WARN_SHARE = DistanceSalesThreshold::WARN_SHARE;

	const CACHE_VAR = DistanceSalesThreshold::CACHE_VAR;

	/** @see OneStopShop::isOffered() */
	public static function isOffered() {
		return Cbx::get(OneStopShop::class)->isOffered();
	}

	/** @see DistanceSalesThreshold::getLabel() */
	public static function getThresholdLabel() {
		return Cbx::get(DistanceSalesThreshold::class)->getLabel();
	}

	/** @see EuroAmounts::format() */
	public static function formatEuro($amount) {
		return Cbx::get(EuroAmounts::class)->format((float) $amount);
	}

	/** @see OneStopShop::getMode() */
	public static function getMode() {
		return Cbx::get(OneStopShop::class)->getMode();
	}

	/** @see OneStopShop::getStoredMode() */
	public static function getStoredMode() {
		return Cbx::get(OneStopShop::class)->getStoredMode();
	}

	/**
	 * The settings model's callback (loadValue of oss_registered).
	 * @see OneStopShop::loadRegisteredSetting()
	 */
	public static function loadRegisteredSetting($property, $record) {
		return Cbx::get(OneStopShop::class)->loadRegisteredSetting(($property instanceof KenedoProperty) ? $property : NULL, is_object($record) ? $record : NULL);
	}

	/**
	 * The settings model's callback (storeValue of oss_registered).
	 * @see OneStopShop::storeRegisteredSetting()
	 */
	public static function storeRegisteredSetting($value, $property, $data) {
		// Yes is the text 1 alone, as the form and the API submit it
		Cbx::get(OneStopShop::class)->storeRegisteredSetting((string) $value === '1', ($property instanceof KenedoProperty) ? $property : NULL);
	}

	/** @see OneStopShop::getRegisteredSince() */
	public static function getRegisteredSince() {
		return Cbx::get(OneStopShop::class)->getRegisteredSince();
	}

	/** @see OneStopShop::isRegisteredLater() */
	public static function registeredLater() {
		return Cbx::get(OneStopShop::class)->isRegisteredLater();
	}

	/** @see OneStopShop::getModeChoices() */
	public static function getModeChoices() {
		return Cbx::get(OneStopShop::class)->getModeChoices();
	}

	/** @see OneStopShop::chargesDestination() */
	public static function chargesDestination() {
		return Cbx::get(OneStopShop::class)->chargesDestination();
	}

	/** @see OneStopShop::getTaxationCountry() */
	public static function taxationCountry($kind, $storeCode, $deliveryCode, $euRules) {
		// A kind is one of the texts of ConfigboxTaxTreatment: what is no text was never one of them
		return Cbx::get(OneStopShop::class)->getTaxationCountry(is_string($kind) ? $kind : '', (string) $storeCode, (string) $deliveryCode, (bool) $euRules);
	}

	/** @see OneStopShop::isDistanceSale() */
	public static function isDistanceSale($storeCode, $deliveryCode) {
		// What is no text was never a member state: two of those are no distance sale, as before
		return Cbx::get(OneStopShop::class)->isDistanceSale(is_string($storeCode) ? $storeCode : '', is_string($deliveryCode) ? $deliveryCode : '');
	}

	/**
	 * @see DistanceSalesThreshold::getStatus()
	 * @return stdClass The record: the same one for the whole request
	 */
	public static function thresholdStatus($fresh = false) {
		return Cbx::get(DistanceSalesThreshold::class)->getStatus((bool) $fresh)->record;
	}

	/** @see DistanceSalesThreshold::forget() */
	public static function forgetThreshold() {
		Cbx::get(DistanceSalesThreshold::class)->forget();
	}

	/** @see DistanceSalesThreshold::getAmount() */
	public static function getThreshold() {
		return Cbx::get(DistanceSalesThreshold::class)->getAmount();
	}

	/** @see DistanceSalesThreshold::countYear() */
	public static function countYear($year) {
		return Cbx::get(DistanceSalesThreshold::class)->countYear((int) $year);
	}

	/**
	 * @see DistanceSalesThreshold::countYearDetailed()
	 * @return object The record {total, passedOn}
	 */
	public static function countYearDetailed($year) {
		return Cbx::get(DistanceSalesThreshold::class)->countYearDetailed((int) $year)->toRecord();
	}

	/** @see DistanceSalesThreshold::getClassicPlacedStatuses() */
	public static function classicPlacedStatuses() {
		return Cbx::get(DistanceSalesThreshold::class)->getClassicPlacedStatuses();
	}

	/** @see EuroAmounts::inEur() */
	public static function inEur($amount, $currency, $eurRate, $date) {
		// No frozen rate is NULL or the empty text; anything else was always taken as a number
		$eurRate = ($eurRate !== NULL && $eurRate !== '') ? (float) $eurRate : NULL;
		return Cbx::get(EuroAmounts::class)->inEur((float) $amount, (string) $currency, $eurRate, (string) $date);
	}

	/** @see EuroAmounts::eurPerUnit() */
	public static function eurPerUnit($currency, $date) {
		return Cbx::get(EuroAmounts::class)->eurPerUnit((string) $currency, (string) $date);
	}

	/** @see OneStopShop::getGrossKeepFactor() */
	public static function grossKeepFactor($taxClassId, $treatment) {
		// What is no object has nothing to read: no factor, as before
		return Cbx::get(OneStopShop::class)->getGrossKeepFactor((int) $taxClassId, is_object($treatment) ? $treatment : NULL);
	}

}
