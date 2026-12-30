<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Pricing\Tax\DocumentTaxes;
use Rovexo\CbxCore\Pricing\Tax\TaxComponents;
use Rovexo\CbxCore\Pricing\Tax\TaxRateResolver;

/**
 * ConfigboxTaxRates - the name from before the namespaces. Every method forwards to a service of
 * Rovexo\CbxCore\Pricing\Tax; new code asks for that:
 *
 *   TaxRateResolver  which taxes a tax class charges at a place (resolve(), forget())
 *   TaxComponents    what a rate is made of and what it comes to on an amount (taxOn(), parts(), split(), expand() ...)
 *   DocumentTaxes    the taxes of a quote or an order as the document shows them (componentsOfDocument(), label())
 *
 * What callers always passed (numbers as text, NULL, a record for an array) is cast here, and the taxes of a place go
 * out as the plain record {components, rate, source, countryCode} they always were.
 *
 * @see docs/internal/modernization/old-and-new-names.md
 */
class ConfigboxTaxRates {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	const PRIMARY = TaxComponents::PRIMARY;
	const SECONDARY = TaxComponents::SECONDARY;

	/**
	 * @param array $options date (Y-m-d, for the EU rate table; today if not given), skip (string[]: tax kinds a
	 *                       customer is exempt from - 'secondary' drops the second tax)
	 * @return object|null {components, rate, source, countryCode}. NULL for no such class.
	 * @see TaxRateResolver::resolve()
	 */
	public static function resolve($taxClassId, $countryId, $stateId = 0, $countyId = 0, $cityId = 0, array $options = array()) {
		$date = !empty($options['date']) ? (string) $options['date'] : '';
		$skip = !empty($options['skip']) ? array_values((array) $options['skip']) : array();
		$taxes = Cbx::get(TaxRateResolver::class)->resolve((int) $taxClassId, (int) $countryId, (int) $stateId, (int) $countyId, (int) $cityId, $date, $skip);
		return $taxes ? $taxes->toRecord() : NULL;
	}

	/** @see TaxComponents::fromEntry() */
	public static function componentsOf(array $entry, array $skip = array()) {
		return Cbx::get(TaxComponents::class)->fromEntry($entry, $skip);
	}

	/** @see TaxComponents::combine() */
	public static function combine(array $components) {
		return Cbx::get(TaxComponents::class)->combine($components);
	}

	/** @see TaxComponents::isSplit() */
	public static function isSplit($components) {
		return Cbx::get(TaxComponents::class)->isSplit(is_array($components) ? $components : NULL);
	}

	/** @see TaxComponents::encode() */
	public static function encode($components) {
		return Cbx::get(TaxComponents::class)->encode(is_array($components) ? $components : NULL);
	}

	/** @see TaxComponents::decode() */
	public static function decode($json) {
		return Cbx::get(TaxComponents::class)->decode(($json === NULL) ? NULL : (string) $json);
	}

	/** @see TaxComponents::roundsSeparately() */
	public static function roundsSeparately($rate, $components) {
		return Cbx::get(TaxComponents::class)->roundsSeparately((float) $rate, is_array($components) ? $components : NULL);
	}

	/** @see TaxComponents::parts() */
	public static function parts($net, array $components) {
		return Cbx::get(TaxComponents::class)->parts((float) $net, $components);
	}

	/** @see TaxComponents::taxOn() */
	public static function taxOn($net, $rate, $components = null, $decimals = 2) {
		return Cbx::get(TaxComponents::class)->taxOn((float) $net, (float) $rate, is_array($components) ? $components : NULL, (int) $decimals);
	}

	/** @see TaxComponents::split() */
	public static function split($taxable, $amount, array $components) {
		return Cbx::get(TaxComponents::class)->split((float) $taxable, (float) $amount, $components);
	}

	/** @see TaxComponents::expand() */
	public static function expand(array $byRate, array $componentsByRate) {
		return Cbx::get(TaxComponents::class)->expand($byRate, $componentsByRate);
	}

	/** @see DocumentTaxes::componentsByRate() */
	public static function componentsOfDocument($docType, $docId) {
		return Cbx::get(DocumentTaxes::class)->componentsByRate((string) $docType, (int) $docId);
	}

	/** @see TaxComponents::byRateOf() */
	public static function componentsByRateOf(array $lines) {
		return Cbx::get(TaxComponents::class)->byRateOf($lines);
	}

	/**
	 * @param array|object $tax rate, name
	 * @see DocumentTaxes::label()
	 */
	public static function label($tax) {
		return Cbx::get(DocumentTaxes::class)->label((array) $tax);
	}

	/** @see TaxRateResolver::forget() */
	public static function forget() {
		Cbx::get(TaxRateResolver::class)->forget();
	}

}
