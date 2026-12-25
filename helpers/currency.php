<?php
class ConfigboxCurrencyHelper {

	/**
	 * @var ConfigboxCurrencyData
	 */
	static protected $baseCurrency;

	/**
	 * @var ConfigboxCurrencyData
	 */
	static protected $currentCurrency;


	/**
	 * @return ConfigboxCurrencyData[]
	 */
	static function &getCurrencies() {
		return ConfigboxCacheHelper::getCurrencies();
	}

	/**
	 * @param object $obj
	 * @param null|float $multiplier
	 */
	static function appendCurrencyPrices(&$obj, $multiplier = NULL) {

		if ($multiplier === NULL) {
			$multiplier = self::getCurrency()->multiplicator;
		}

		foreach ($obj as $key=>$value) {
			if (strpos($key,'base') === 0 && is_numeric($value)) {
				$newKey = lcfirst(substr($key,4));
				$obj->$newKey = round($value * $multiplier, 2);
			}
		}
	}

	/**
	 * @param float $price The normal number
	 * @param bool $symbol If you want the currency symbol or not
	 * @param bool $emptyOnZero If true, a zero price returns an empty string
	 * @param int $decimals Amount of decimals (default is 2)
	 * @return string Nicely formatted, localized price (e.g. € 20.00, or 20,00 € in a language whose
	 *                CURRENCY_FORMAT_PATTERN puts the symbol after the amount)
	 */
	static function getFormatted($price, $symbol = true, $emptyOnZero = false, $decimals = 2) {
		if ($emptyOnZero && $price == 0) {
			return '';
		}
		$marks = self::getNumberMarks();
		$amount = number_format($price, $decimals, $marks[0], $marks[1]);
		return $symbol ? self::applyCurrencyPattern(self::getCurrency()->symbol, $amount) : $amount;
	}

	/**
	 * Where the current language writes the currency symbol: the language pack's CURRENCY_FORMAT_PATTERN,
	 * with {symbol} and {amount} in it - "{symbol} {amount}" (€ 1,234.56, the default and what every
	 * language without the key shows) or "{amount} {symbol}" (1.234,56 €). The admin dashboard's
	 * charts read the same pattern (commerceDashboard.js), so both sides agree.
	 *
	 * @return string The pattern
	 */
	static function getCurrencyPattern() {
		static $patterns = array();
		$tag = KText::getLanguageTag();
		if (!isset($patterns[$tag])) {
			$pattern = (string) KText::_('CURRENCY_FORMAT_PATTERN', '{symbol} {amount}');
			// A pack that loses a placeholder must not lose the amount
			$patterns[$tag] = (strpos($pattern, '{amount}') !== false && strpos($pattern, '{symbol}') !== false) ? $pattern : '{symbol} {amount}';
		}
		return $patterns[$tag];
	}

	/**
	 * @param string $symbol    The currency symbol (or ISO code)
	 * @param string $amount    The amount, already formatted
	 * @return string The two put together the way the current language writes prices. A negative amount
	 *                keeps its minus in front of the whole price: "-€ 172.20" and "-172,20 €", never
	 *                "€ -172.20" (number_format() puts the minus on the number, the pattern then puts the
	 *                symbol before it).
	 */
	static function applyCurrencyPattern($symbol, $amount) {
		$amount = (string) $amount;
		$minus = '';
		if ($amount !== '' && $amount[0] === '-') {
			$minus = '-';
			$amount = substr($amount, 1);
		}
		return $minus.str_replace(array('{symbol}', '{amount}'), array((string) $symbol, $amount), self::getCurrencyPattern());
	}

	/**
	 * An amount of a document, formatted in the document's own currency - never the visitor's. The amount
	 * is already in that currency (documents freeze their amounts with their currency); this only prints
	 * it, with that currency's symbol (its ISO code when the store no longer has the currency).
	 *
	 * @param float  $price
	 * @param string $isoCode The document's currency (ISO 4217)
	 * @param int    $decimals
	 * @return string e.g. "CHF 1,234.50"
	 */
	static function getFormattedIn($price, $isoCode, $decimals = 2) {
		$currency = self::getAnyCurrency((string) $isoCode);
		$symbol = ($currency && $currency->symbol !== '') ? $currency->symbol : (string) $isoCode;
		$marks = self::getNumberMarks();
		return self::applyCurrencyPattern($symbol, number_format((float) $price, $decimals, $marks[0], $marks[1]));
	}

	/**
	 * An amount with the symbol given, in the current language's number marks and currency pattern -
	 * for screens that already know which symbol to print (the dashboards). number_format() with its
	 * defaults wrote "3,800 €" in a German back office.
	 *
	 * @param float  $price
	 * @param string $symbol   The symbol to print, as is (escape it for HTML before you pass it)
	 * @param int    $decimals
	 * @return string e.g. "€ 3,800" or "3.800 €"
	 */
	static function getFormattedWithSymbol($price, $symbol, $decimals = 2) {
		$marks = self::getNumberMarks();
		return self::applyCurrencyPattern($symbol, number_format((float) $price, $decimals, $marks[0], $marks[1]));
	}

	/**
	 * A currency of the store whether it is enabled or not - documents keep a currency the store has
	 * switched off since. getCurrencies() and the lookups above know the enabled ones only.
	 *
	 * @param int|string $idOrCode The currency's id or ISO code
	 * @return object|null id, code, symbol, multiplicator, base, default, published
	 */
	static function getAnyCurrency($idOrCode) {

		static $all = null;

		if ($all === null) {
			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT `id`, `code`, `symbol`, `multiplicator`, `base`, `default`, `published`, `ordering` FROM `#__configbox_currencies` ORDER BY `ordering`, `id`");
			$all = (array) $db->loadObjectList();
		}

		foreach ($all as $currency) {
			if ((is_int($idOrCode) || ctype_digit((string) $idOrCode)) ? ((int) $currency->id === (int) $idOrCode) : ((string) $currency->code === (string) $idOrCode)) {
				return $currency;
			}
		}

		return null;
	}

	/**
	 * The current language's decimal mark and digit grouping symbol, translated once per language
	 * and request. getFormatted() runs for every answer price a configurator page or a makeSelection
	 * response carries - 9,000 times on a 50-question page - and the two translations per call
	 * were most of what it cost.
	 *
	 * @return string[] [decimal mark, digit grouping symbol]
	 */
	protected static function getNumberMarks() {
		static $marks = array();
		$tag = KText::getLanguageTag();
		if (!isset($marks[$tag])) {
			$marks[$tag] = array(KText::_('DECIMAL_MARK', '.'), KText::_('DIGIT_GROUPING_SYMBOL', ','));
		}
		return $marks[$tag];
	}

	/**
	 * A number with decimals as the reader writes it: the language's decimal mark and digit grouping, no trailing
	 * zeros - "197,46" in German, "197.46" in English. For reading only, never for a field or a file a machine reads.
	 *
	 * @param float|string $number
	 * @param int          $maxDecimals
	 * @param bool         $trimZeros false: always $maxDecimals decimals ("2.0")
	 * @return string
	 */
	static function getFormattedDecimal($number, $maxDecimals = 4, $trimZeros = true) {
		$marks = self::getNumberMarks();
		$text = number_format((float) $number, (int) $maxDecimals, '.', '');
		if ($trimZeros && strpos($text, '.') !== false) {
			$text = rtrim(rtrim($text, '0'), '.');
		}
		if ($text === '' || $text === '-0') {
			$text = '0';
		}
		$parts = explode('.', $text);
		$whole = number_format((float) $parts[0], 0, '', $marks[1]);
		if ($parts[0] === '-0') {
			$whole = '-0';
		}
		return $whole.(isset($parts[1]) ? $marks[0].$parts[1] : '');
	}

	/**
	 * A whole number (a quantity) in the current language's digit grouping.
	 *
	 * @param int $number
	 * @return string e.g. "99,999" or "99.999"
	 */
	static function getFormattedInteger($number) {
		$marks = self::getNumberMarks();
		return number_format((int) $number, 0, $marks[0], $marks[1]);
	}

	/**
	 * @param float $taxRate
	 * @param bool $symbol If you want a % sign or not
	 * @return string
	 */
	static function getFormattedTaxRate($taxRate, $symbol = true) {

		if ($taxRate === '') {
			return '';
		}

		// Whole rates without decimals, others with two - or three where the rate has them (Quebec's QST is 9.975 %)
		$taxRate = round((float) $taxRate, 4);
		$decimals = ($taxRate - floor($taxRate) == 0) ? 0 : ((round($taxRate, 2) == $taxRate) ? 2 : ((round($taxRate, 3) == $taxRate) ? 3 : 4));
		$marks = self::getNumberMarks();
		$formatted = number_format($taxRate, $decimals, $marks[0], $marks[1]).($symbol ? '%' : '');
		return $formatted;
	}

	/**
	 * @param int $id
	 * @return ConfigboxCurrencyData|null
	 */
	static function getCurrencyById($id) {
		$currencies = self::getCurrencies();
		return (!empty($currencies[$id])) ? $currencies[$id] : NULL;
	}

	/**
	 * @param string $code Currency ISO code (as set up in the currencies)
	 * @return ConfigboxCurrencyData|null
	 */
	static function getCurrencyByIsoCode($code) {
		$currencies = self::getCurrencies();
		foreach ($currencies as $currency) {
			if ($currency->code == $code) {
				return $currency;
			}
		}
		return NULL;
	}

	/**
	 * @return null|object Currency object or NULL if we can't figure one out
	 */
	static function determineCurrentCurrency() {

		// Magento has its own currencies and its own switcher.
		if (KenedoPlatform::getName() == 'magento2') {
			return ConfigboxCacheHelper::getMagentoCurrentCurrency();
		}

		$currencies = self::getCurrencies();

		// A signed-in account sees its preferred currency (its company's, else its own). Where the store lets
		// customers switch, their choice in the switcher (this request's or this session's) comes first;
		// where it does not, the storefront shows the preferred currency, else the default one.
		$preferred = self::getSignedInPreferredCurrency();
		$maySwitch = self::customersMaySwitch();

		$currencyId = $maySwitch ? KRequest::getInt('currency_id', KSession::get('currency_id', 0, 'com_configbox')) : 0;

		// The switcher's choice lasts beyond the request it was made in.
		if ($maySwitch && KRequest::getInt('currency_id', 0) && isset($currencies[KRequest::getInt('currency_id', 0)])) {
			KSession::set('currency_id', KRequest::getInt('currency_id', 0), 'com_configbox');
		}

		if (!$currencyId && $preferred && isset($currencies[(int) $preferred->id])) {
			$currencyId = (int) $preferred->id;
		}

		if (!$currencyId) {
			foreach ($currencies as $currency) {
				if ($currency->default == 1) {
					$currencyId = $currency->id;
					break;
				}
			}
		}

		$current = NULL;

		foreach($currencies as $currency) {
			if ($currency->id == $currencyId) {
				$current = $currency;
			}
		}

		if ($current) {
			return $current;
		}

		foreach($currencies as $currency) {
			if ($currency->default == 1) {
				$current = $currency;
				break;
			}
		}

		if ($current == NULL) {
			KLog::log('Could determine the current currency. Really bad, choose a default in settings -> currencies.', 'error');
		}

		return $current;

	}

	/**
	 * @return object|null The currency the storefront shows when nobody chose or prefers one
	 */
	static function getDefaultCurrency() {
		foreach (self::getCurrencies() as $currency) {
			if ($currency->default == 1) {
				return $currency;
			}
		}
		return null;
	}

	/**
	 * Whether customers may pick a currency in the storefront's switcher (setting "Customers may switch
	 * currency in the storefront"; on by default). Off, the switcher is not shown and the storefront
	 * shows a signed-in account's preferred currency, else the store's default one.
	 *
	 * @return bool
	 */
	static function customersMaySwitch() {
		$value = CbSettings::getInstance()->get('customers_may_switch_currency');
		return ($value === null || $value === '' || (string) $value === '1');
	}

	/**
	 * Whether the storefront has a currency choice of its own in this request: the switcher's (this
	 * request's or the session's) or a signed-in account's preferred one.
	 *
	 * @return bool
	 */
	static function hasStorefrontChoice() {
		return (KRequest::getInt('currency_id', 0) > 0 || (int) KSession::get('currency_id', 0, 'com_configbox') > 0 || self::getSignedInPreferredCurrency() !== null);
	}

	/**
	 * The signed-in account's preferred currency (ConfigboxDocumentCurrency::getPreferredForCbUser), or null
	 * for a guest, an account without one, or one the store has disabled since.
	 *
	 * @return object|null
	 */
	static function getSignedInPreferredCurrency() {

		if (PHP_SAPI === 'cli' || !KenedoPlatform::p()->isLoggedIn()) {
			return null;
		}

		$cbUserId = (int) ConfigboxUserHelper::getUserId();
		if (!$cbUserId) {
			return null;
		}

		static $byUser = array();
		if (!array_key_exists($cbUserId, $byUser)) {
			try {
				$byUser[$cbUserId] = ConfigboxDocumentCurrency::getPreferredForCbUser($cbUserId);
			}
			catch (Exception $e) {
				// Before the preferred currency columns exist (an update still to run) nobody prefers one.
				$byUser[$cbUserId] = null;
			}
		}

		return $byUser[$cbUserId];
	}

	/**
	 * On sign-in: the storefront's currency becomes the account's preferred one (catalog, configurator,
	 * cart, new quotes) - a choice made in the switcher as a guest does not carry over.
	 *
	 * @param int $cbUserId
	 * @return void
	 */
	static function applyPreferredCurrency($cbUserId) {

		try {
			$preferred = ConfigboxDocumentCurrency::getPreferredForCbUser((int) $cbUserId);
		}
		catch (Exception $e) {
			return;
		}

		if ($preferred) {
			KSession::set('currency_id', (int) $preferred->id, 'com_configbox');
			self::$currentCurrency = null;
		}
		else {
			KSession::delete('currency_id', 'com_configbox');
			self::$currentCurrency = null;
		}
	}

	/**
	 * @return ConfigboxCurrencyData Currency object or NULL if we can't figure one out
	 */
	static function determineBaseCurrency() {

		$currencies = self::getCurrencies();

		$base = NULL;

		foreach($currencies as $currency) {
			if ($currency->base) {
				$base = $currency;
				break;
			}
		}

		if ($base == NULL) {
			KLog::log('Could not find a base currency. Really bad, choose one in settings -> currencies.', 'error');
		}

		return $base;

	}

	/**
	 * @return ConfigboxCurrencyData Currency object
	 */
	static function getBaseCurrency() {

		if (empty(self::$baseCurrency)) {
			self::$baseCurrency = self::determineBaseCurrency();
		}

		return self::$baseCurrency;

	}

	/**
	 * @return ConfigboxCurrencyData Currency object
	 */
	static function getCurrency() {

		if (empty(self::$currentCurrency)) {
			self::$currentCurrency = self::determineCurrentCurrency();
		}

		return self::$currentCurrency;

	}

	/**
	 * Sets the currency used throughout the runtime
	 * @param int|string|object $input 		Either the ID or ISO code of the currency or an object with the right data
	 * @param boolean 			$remember	If you want the system to remember it for the session
	 * @return boolean true if things went well, false otherwise (most likely when the currency don't exist in the system)
	 */
	static function setCurrency($input, $remember = false) {

		$current = NULL;

		if (is_numeric($input)) {

			$currencies = self::getCurrencies();

			foreach($currencies as $currency) {
				if ($currency->id == $input) {
					$current = $currency;
				}
			}

		}
		elseif (is_string($input)) {

			$currencies = self::getCurrencies();

			foreach($currencies as $currency) {
				if ($currency->code == $input) {
					$current = $currency;
				}
			}

		}
		elseif (is_object($input)) {

			$current = $input;

		}

		if ($current !== NULL) {
			self::$currentCurrency = $current;
			if ($remember) {
				KSession::set('currency_id', $current->id, 'com_configbox');
			}
			return true;
		}
		else {
			KLog::log('Setting currency with input "'.var_export($input, true).'" failed. Check what is going on.', 'error');
			return false;
		}

	}

}