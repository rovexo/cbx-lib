<?php

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Pricing\Currency\Currency;
use Rovexo\CbxCore\Pricing\Currency\CurrencyContext;
use Rovexo\CbxCore\Pricing\Currency\CurrencyRepository;
use Rovexo\CbxCore\Pricing\NumberFormatter;
use Rovexo\CbxCore\Pricing\PriceFormatter;

/**
 * The static class from before the namespaces. Every method forwards to the service that replaced it and
 * takes what callers used to pass (a price as a string, NULL): the services are strict about types, this
 * class is where the old leniency is kept. A currency goes out as the record it has always been
 * (Currency::$record), so nothing changes for old callers or in API responses.
 *
 * New code asks for the service: Cbx::get(PriceFormatter::class)->format($price), or names it in its
 * constructor. The old names are in docs/internal/modernization/old-and-new-names.md.
 *
 * @deprecated Use PriceFormatter, NumberFormatter, CurrencyContext and CurrencyRepository (Rovexo\CbxCore\Pricing)
 */
class ConfigboxCurrencyHelper {

	/**
	 * Marks the component's own forwarding class. A class of this name without it is a store's
	 * system_overrides copy, which then stands in for the services as well (LegacyOverrideProxy).
	 */
	const CBX_FACADE = true;

	/**
	 * @return ConfigboxCurrencyData[]
	 * @deprecated CurrencyRepository::getEnabled()
	 */
	static function &getCurrencies() {
		$currencies = array();
		foreach (Cbx::get(CurrencyRepository::class)->getEnabled() as $id => $currency) {
			$currencies[$id] = $currency->record;
		}
		return $currencies;
	}

	/**
	 * @template T of object
	 * @param T $obj
	 * @param-out T $obj
	 * @param null|float|int|string $multiplier
	 * @deprecated CurrencyContext::appendConvertedPrices()
	 */
	static function appendCurrencyPrices(&$obj, $multiplier = NULL) {
		Cbx::get(CurrencyContext::class)->appendConvertedPrices($obj, ($multiplier === NULL) ? NULL : (float) $multiplier);
	}

	/**
	 * @param float $price The normal number
	 * @param bool $symbol If you want the currency symbol or not
	 * @param bool $emptyOnZero If true, a zero price returns an empty string
	 * @param int $decimals Amount of decimals (default is 2)
	 * @return string
	 * @deprecated PriceFormatter::format()
	 */
	static function getFormatted($price, $symbol = true, $emptyOnZero = false, $decimals = 2) {
		return Cbx::get(PriceFormatter::class)->format((float) $price, (bool) $symbol, (bool) $emptyOnZero, (int) $decimals);
	}

	/**
	 * @return string The pattern
	 * @deprecated PriceFormatter::getPattern()
	 */
	static function getCurrencyPattern() {
		return Cbx::get(PriceFormatter::class)->getPattern();
	}

	/**
	 * @param string $symbol
	 * @param string $amount
	 * @return string
	 * @deprecated PriceFormatter::applyPattern()
	 */
	static function applyCurrencyPattern($symbol, $amount) {
		return Cbx::get(PriceFormatter::class)->applyPattern((string) $symbol, (string) $amount);
	}

	/**
	 * @param float  $price
	 * @param string $isoCode The document's currency (ISO 4217)
	 * @param int    $decimals
	 * @return string e.g. "CHF 1,234.50"
	 * @deprecated PriceFormatter::formatIn()
	 */
	static function getFormattedIn($price, $isoCode, $decimals = 2) {
		return Cbx::get(PriceFormatter::class)->formatIn((float) $price, (string) $isoCode, (int) $decimals);
	}

	/**
	 * @param float  $price
	 * @param string $symbol
	 * @param int    $decimals
	 * @return string e.g. "€ 3,800" or "3.800 €"
	 * @deprecated PriceFormatter::formatWithSymbol()
	 */
	static function getFormattedWithSymbol($price, $symbol, $decimals = 2) {
		return Cbx::get(PriceFormatter::class)->formatWithSymbol((float) $price, (string) $symbol, (int) $decimals);
	}

	/**
	 * @param int|string $idOrCode The currency's id or ISO code
	 * @return object|null id, code, symbol, multiplicator, base, default, published
	 * @deprecated CurrencyRepository::find()
	 */
	static function getAnyCurrency($idOrCode) {
		$currency = Cbx::get(CurrencyRepository::class)->find(is_int($idOrCode) ? $idOrCode : (string) $idOrCode);
		return $currency ? $currency->record : NULL;
	}

	/**
	 * @param float|string $number
	 * @param int          $maxDecimals
	 * @param bool         $trimZeros
	 * @return string
	 * @deprecated NumberFormatter::formatDecimal()
	 */
	static function getFormattedDecimal($number, $maxDecimals = 4, $trimZeros = true) {
		return Cbx::get(NumberFormatter::class)->formatDecimal((float) $number, (int) $maxDecimals, (bool) $trimZeros);
	}

	/**
	 * @param int $number
	 * @return string e.g. "99,999" or "99.999"
	 * @deprecated NumberFormatter::formatInteger()
	 */
	static function getFormattedInteger($number) {
		return Cbx::get(NumberFormatter::class)->formatInteger((int) $number);
	}

	/**
	 * @param float $taxRate
	 * @param bool $symbol If you want a % sign or not
	 * @return string
	 * @deprecated NumberFormatter::formatTaxRate()
	 */
	static function getFormattedTaxRate($taxRate, $symbol = true) {
		if ($taxRate === '') {
			return '';
		}
		return Cbx::get(NumberFormatter::class)->formatTaxRate((float) $taxRate, (bool) $symbol);
	}

	/**
	 * @param int $id
	 * @return ConfigboxCurrencyData|null
	 * @deprecated CurrencyRepository::getById()
	 */
	static function getCurrencyById($id) {
		$currency = Cbx::get(CurrencyRepository::class)->getById((int) $id);
		return $currency ? $currency->record : NULL;
	}

	/**
	 * @param string $code Currency ISO code (as set up in the currencies)
	 * @return ConfigboxCurrencyData|null
	 * @deprecated CurrencyRepository::getByCode()
	 */
	static function getCurrencyByIsoCode($code) {
		$currency = Cbx::get(CurrencyRepository::class)->getByCode((string) $code);
		return $currency ? $currency->record : NULL;
	}

	/**
	 * @return null|object Currency object or NULL if we can't figure one out
	 * @deprecated CurrencyContext::determine()
	 */
	static function determineCurrentCurrency() {
		$currency = Cbx::get(CurrencyContext::class)->determine();
		return $currency ? $currency->record : NULL;
	}

	/**
	 * @return object|null The currency the storefront shows when nobody chose or prefers one
	 * @deprecated CurrencyRepository::getDefault()
	 */
	static function getDefaultCurrency() {
		$currency = Cbx::get(CurrencyRepository::class)->getDefault();
		return $currency ? $currency->record : NULL;
	}

	/**
	 * @return bool
	 * @deprecated CurrencyContext::customersMaySwitch()
	 */
	static function customersMaySwitch() {
		return Cbx::get(CurrencyContext::class)->customersMaySwitch();
	}

	/**
	 * @return bool
	 * @deprecated CurrencyContext::hasStorefrontChoice()
	 */
	static function hasStorefrontChoice() {
		return Cbx::get(CurrencyContext::class)->hasStorefrontChoice();
	}

	/**
	 * @return object|null
	 * @deprecated CurrencyContext::getSignedInPreferred()
	 */
	static function getSignedInPreferredCurrency() {
		$currency = Cbx::get(CurrencyContext::class)->getSignedInPreferred();
		return $currency ? $currency->record : NULL;
	}

	/**
	 * @param int $cbUserId
	 * @return void
	 * @deprecated CurrencyContext::applyPreferred()
	 */
	static function applyPreferredCurrency($cbUserId) {
		Cbx::get(CurrencyContext::class)->applyPreferred((int) $cbUserId);
	}

	/**
	 * @return ConfigboxCurrencyData Currency object or NULL if we can't figure one out
	 * @deprecated CurrencyRepository::determineBase()
	 */
	static function determineBaseCurrency() {
		$currency = Cbx::get(CurrencyRepository::class)->determineBase();
		return $currency ? $currency->record : NULL;
	}

	/**
	 * @return ConfigboxCurrencyData Currency object
	 * @deprecated CurrencyRepository::getBase()
	 */
	static function getBaseCurrency() {
		$currency = Cbx::get(CurrencyRepository::class)->getBase();
		return $currency ? $currency->record : NULL;
	}

	/**
	 * @return ConfigboxCurrencyData Currency object
	 * @deprecated CurrencyContext::get()
	 */
	static function getCurrency() {
		$currency = Cbx::get(CurrencyContext::class)->get();
		return $currency ? $currency->record : NULL;
	}

	/**
	 * @param int|string|object $input 		Either the ID or ISO code of the currency or an object with the right data
	 * @param boolean 			$remember	If you want the system to remember it for the session
	 * @return boolean true if things went well, false otherwise
	 * @deprecated CurrencyContext::set()
	 */
	static function setCurrency($input, $remember = false) {
		if (!is_int($input) && !is_string($input) && !is_object($input)) {
			if (!is_numeric($input)) {
				KLog::log('Setting currency with input "'.var_export($input, true).'" failed. Check what is going on.', 'error');
				return false;
			}
			$input = (int) $input;
		}
		// A currency as old code has it: a record. The services know it as a Currency.
		if (is_object($input) && !($input instanceof Currency)) {
			$input = Cbx::get(CurrencyRepository::class)->fromRecord($input);
		}
		return Cbx::get(CurrencyContext::class)->set($input, (bool) $remember);
	}

}
