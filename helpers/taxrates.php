<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxTaxRates - which taxes a tax class charges at a place, and what they add up to.
 *
 * A tax rate (the default rate of a tax class, or a country's, state's, county's or city's own rate for the class)
 * is one tax - or two: it may carry a SECOND TAX with a name, a rate and the choice whether it is charged on the net
 * (the usual way: GST 5 % + PST 7 % = 12 % of the net) or on the net plus the first tax (compounded: Quebec's QST
 * until 2013, 5 % + 9.975 % of 105 % = 15.47375 %). The first tax may carry a name too (GST, HST, VAT ...); without one
 * documents use the store's usual label (COMMERCE2_STORE_TAX_AT_RATE, "VAT %s").
 *
 * THE COMBINED RATE IS WHAT A LINE IS TAXED AT, ITS TAXES ARE ROUNDED ONE BY ONE. Prices, the cart, the classic order,
 * the Commerce lines, discounts and currencies work with one rate per line, as they always did - the combined one. But
 * a line's tax at a rate of two taxes is each tax on its own base, rounded to the cent on its own, added up (taxOn(),
 * parts()) - as Canada has it: GST is the federal tax (Excise Tax Act s. 165, rounded per s. 165.2(2): half a cent and
 * more up), PST and QST are the provinces' own, each on the price without the GST (QST since 2013). 12 % of 824.49 is
 * 98.9388, but GST 41.22 + PST 57.71 = 98.93. Like the VAT, this is done per line (ConfigboxDiscountSplit::lineTax()).
 * Where a document shows the tax, each tax is a line of its own with its label (split() / expand()): the sum of the
 * lines' own amounts of it, and the taxes add up to the document's tax to the cent. A rate without a second tax is
 * exactly what it was before.
 *
 * WHICH PLACE: the most specific place with a rate of its own wins (city, county, state, country), as before - and its
 * second tax with it; rates are never added. Then, for a class that names an EU rate category, the EU rate table for
 * the country (ConfigboxEuVatRates), then the class's default rate.
 *
 * Event (a store steps in): onConfigboxResolveTaxRate(&$result, $taxClassId, $place) - $result as resolve() returns
 * it, $place {countryId, stateId, countyId, cityId, countryCode, date}. Change rate/components/source; keep rate =
 * combine(components).
 *
 * @see docs/technical/com_configbox_tax_treatment.md, docs/admin-guide/commerce/set-up-taxes.md
 */
class ConfigboxTaxRates {

	const PRIMARY = 'primary';
	const SECONDARY = 'secondary';

	/** @var array memo of resolve() per request */
	protected static $memo = array();

	/**
	 * The taxes of a tax class at a place.
	 *
	 * @param int   $taxClassId
	 * @param int   $countryId
	 * @param int   $stateId
	 * @param int   $countyId
	 * @param int   $cityId
	 * @param array $options date (Y-m-d, for the EU rate table; today if not given), skip (string[]: tax kinds a
	 *                       customer is exempt from - 'secondary' drops the second tax)
	 * @return object|null {rate: float (combined), components: array[] (kind, name, rate, compound), source: city |
	 *                     county | state | country | eu_table | default | custom, countryCode}. NULL for no such class.
	 */
	public static function resolve($taxClassId, $countryId, $stateId = 0, $countyId = 0, $cityId = 0, array $options = array()) {

		$taxClassId = (int) $taxClassId;
		$date = !empty($options['date']) ? substr((string) $options['date'], 0, 10) : gmdate('Y-m-d');
		$skip = !empty($options['skip']) ? array_values((array) $options['skip']) : array();
		$memoKey = implode('|', array($taxClassId, (int) $countryId, (int) $stateId, (int) $countyId, (int) $cityId, $date, implode(',', $skip)));

		if (array_key_exists($memoKey, self::$memo)) {
			return self::$memo[$memoKey] ? clone self::$memo[$memoKey] : null;
		}

		$taxRates = ConfigboxCacheHelper::getTaxRates();

		if (!isset($taxRates[$taxClassId]['tax_rate'])) {
			self::$memo[$memoKey] = null;
			return null;
		}

		$class = $taxRates[$taxClassId];
		$country = isset($class['country_override'][(int) $countryId]) ? $class['country_override'][(int) $countryId] : array();
		$state = isset($country['state_override'][(int) $stateId]) ? $country['state_override'][(int) $stateId] : array();
		$county = isset($state['county_tax_rate'][(int) $countyId]) ? $state['county_tax_rate'][(int) $countyId] : array();
		$city = isset($county['city_tax_rate'][(int) $cityId]) ? $county['city_tax_rate'][(int) $cityId] : array();

		$countryCode = $countryId ? self::countryCode((int) $countryId) : '';

		$found = null;
		$source = 'default';
		foreach (array('city' => $city, 'county' => $county, 'state' => $state, 'country' => $country) as $level => $place) {
			if (isset($place['tax_rate'])) {
				$found = $place;
				$source = $level;
				break;
			}
		}

		// The EU rate table, for a class that names its category (ConfigboxEuVatRates)
		if ($found === null && !empty($class['eu_rate_category']) && $countryCode !== '') {
			$euRate = ConfigboxEuVatRates::rateFor($countryCode, (string) $class['eu_rate_category'], $date);
			if ($euRate !== null) {
				$found = array('tax_rate' => $euRate);
				$source = 'eu_table';
			}
		}

		if ($found === null) {
			$found = $class;
		}

		$result = new stdClass();
		$result->components = self::componentsOf($found, $skip);
		$result->rate = self::combine($result->components);
		$result->source = $source;
		$result->countryCode = $countryCode;

		$place = (object) array('countryId' => (int) $countryId, 'stateId' => (int) $stateId, 'countyId' => (int) $countyId,
			'cityId' => (int) $cityId, 'countryCode' => $countryCode, 'date' => $date, 'skip' => $skip);
		KenedoObserver::triggerEvent('onConfigboxResolveTaxRate', array(&$result, $taxClassId, $place));

		self::$memo[$memoKey] = $result;
		return clone $result;
	}

	/**
	 * The taxes a cache entry (a place's or the class's) stands for.
	 *
	 * @param array    $entry tax_rate, tax_name, tax2_name, tax2_rate, tax2_compound
	 * @param string[] $skip  kinds left out
	 * @return array[]
	 */
	public static function componentsOf(array $entry, array $skip = array()) {

		$components = array();

		if (!in_array(self::PRIMARY, $skip, true)) {
			$components[] = array(
				'kind' => self::PRIMARY,
				'name' => isset($entry['tax_name']) ? trim((string) $entry['tax_name']) : '',
				'rate' => (float) $entry['tax_rate'],
				'compound' => false,
			);
		}

		// A second tax: a rate entered (a 0 without a name is no second tax)
		$hasSecond = isset($entry['tax2_rate']) && $entry['tax2_rate'] !== null && $entry['tax2_rate'] !== ''
			&& ((float) $entry['tax2_rate'] != 0.0 || (isset($entry['tax2_name']) && trim((string) $entry['tax2_name']) !== ''));
		if ($hasSecond && !in_array(self::SECONDARY, $skip, true)) {
			$components[] = array(
				'kind' => self::SECONDARY,
				'name' => isset($entry['tax2_name']) ? trim((string) $entry['tax2_name']) : '',
				'rate' => (float) $entry['tax2_rate'],
				'compound' => !empty($entry['tax2_compound']) && !in_array(self::PRIMARY, $skip, true),
			);
		}

		return $components;
	}

	/**
	 * The rate the taxes add up to, in percent: the first plus the second, a compounded second on the net plus the first.
	 *
	 * @param array[] $components
	 * @return float rounded to 5 decimals
	 */
	public static function combine(array $components) {
		$rate = 0.0;
		$first = 0.0;
		foreach ($components as $index => $component) {
			$r = (float) $component['rate'];
			if ($index === 0) {
				$first = $r;
				$rate += $r;
			}
			else {
				$rate += !empty($component['compound']) ? $r * (1 + $first / 100) : $r;
			}
		}
		return round($rate, 5);
	}

	/**
	 * Whether the components are more than the one tax of the old days (two taxes, or one with a name of its own).
	 *
	 * @param array[]|null $components
	 * @return bool
	 */
	public static function isSplit($components) {
		if (!is_array($components) || count($components) === 0) {
			return false;
		}
		return (count($components) > 1 || (isset($components[0]['name']) && $components[0]['name'] !== ''));
	}

	/**
	 * What a line stores in tax_components: NULL for a single tax without a name (as every line before 3.8.404).
	 *
	 * @param array[]|null $components
	 * @return string|null JSON
	 */
	public static function encode($components) {
		if (!self::isSplit($components)) {
			return null;
		}
		return json_encode(array_values($components), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
	}

	/**
	 * @param string|null $json tax_components of a line
	 * @return array[]|null
	 */
	public static function decode($json) {
		if ($json === null || $json === '') {
			return null;
		}
		$components = json_decode((string) $json, true);
		return is_array($components) ? $components : null;
	}

	/**
	 * Whether a line at this rate is taxed tax by tax (parts()): two taxes or more that add up to the rate. One tax, or
	 * components that are not the rate (a rate changed by hand, a host's own rate), is rate x net as before.
	 *
	 * @param float        $rate       percent, the combined rate the line is taxed at
	 * @param array[]|null $components
	 * @return bool
	 */
	public static function roundsSeparately($rate, $components) {
		return is_array($components) && count($components) > 1 && abs(self::combine($components) - (float) $rate) < 0.0001;
	}

	/**
	 * Each tax of a net amount on its own: on the net (a compounded one on the net plus the first tax), rounded to the
	 * cent half up (Excise Tax Act s. 165.2(2): under half a cent drops, half a cent and more is a cent).
	 *
	 * @param float   $net
	 * @param array[] $components
	 * @return float[] the amount of each tax, in the components' order
	 */
	public static function parts($net, array $components) {
		$out = array();
		$first = count($components) ? (float) reset($components)['rate'] : 0.0;
		$index = 0;
		foreach ($components as $component) {
			$base = (float) $net;
			if ($index > 0 && !empty($component['compound'])) {
				$base = self::cents($base * $first / 100) + $base;
			}
			$out[] = self::cents($base * (float) $component['rate'] / 100);
			$index++;
		}
		return $out;
	}

	/**
	 * The tax of a line: each tax on its own, rounded to the cent, added up (parts()) where the rate is made of several
	 * (roundsSeparately()); else rate x net rounded to $decimals, as it always was.
	 *
	 * @param float        $net
	 * @param float        $rate       percent
	 * @param array[]|null $components the taxes the rate is made of
	 * @param int          $decimals   for a rate of one tax (the cart rounds to the cent, the Commerce documents to 4)
	 * @return float
	 */
	public static function taxOn($net, $rate, $components = null, $decimals = 2) {
		if ((float) $rate == 0.0 || (float) $net == 0.0) {
			return 0.0;
		}
		if (self::roundsSeparately($rate, $components)) {
			return round(array_sum(self::parts($net, array_values($components))), 2);
		}
		return round((float) $net * (float) $rate / 100, (int) $decimals);
	}

	/** Rounded to the cent, half up - a product like 0.125 that a float holds as 0.12499... too */
	protected static function cents($amount) {
		return round(round((float) $amount, 6), 2);
	}

	/**
	 * A tax amount at a combined rate, split into its taxes. Each tax but the last is its own amount: the sum of the
	 * lines' own amounts of it (lineAmount, componentsByRateOf()) where those add up to the amount, else that tax on its
	 * own of the taxable amount, rounded to the cent (a discount on the document, a converted currency, lines taxed
	 * before 3.8.4xx). The last is what remains, so the taxes add up to the amount exactly.
	 *
	 * @param float   $taxable    the net the tax is on
	 * @param float   $amount     the tax at the combined rate
	 * @param array[] $components each may carry lineAmount (the lines' own sum of it)
	 * @return array[] {kind, name, rate, compound, taxable, amount}
	 */
	public static function split($taxable, $amount, array $components) {

		$out = array();
		$components = array_values($components);
		$count = count($components);
		$first = $count ? (float) $components[0]['rate'] : 0.0;
		$rest = (float) $amount;

		// The lines' own amounts, where every tax has one and they are what is charged
		$lineAmounts = array();
		foreach ($components as $component) {
			if (!isset($component['lineAmount'])) {
				$lineAmounts = null;
				break;
			}
			$lineAmounts[] = (float) $component['lineAmount'];
		}
		if ($lineAmounts !== null && abs(array_sum($lineAmounts) - (float) $amount) > 0.00005) {
			$lineAmounts = null;
		}
		$own = ($lineAmounts !== null) ? $lineAmounts : self::parts($taxable, $components);

		foreach ($components as $index => $component) {

			$base = (float) $taxable;
			if ($index > 0 && !empty($component['compound'])) {
				$base = (float) $taxable * (1 + $first / 100);
			}

			$share = ($index === $count - 1) ? round($rest, 4) : $own[$index];
			$rest -= $share;

			$out[] = array(
				'kind'     => isset($component['kind']) ? $component['kind'] : ($index ? self::SECONDARY : self::PRIMARY),
				'name'     => isset($component['name']) ? (string) $component['name'] : '',
				'rate'     => (float) $component['rate'],
				'compound' => !empty($component['compound']),
				'taxable'  => round($base, 4),
				'amount'   => $share,
			);
		}

		return $out;
	}

	/**
	 * Tax per rate, each rate whose lines carry several taxes replaced by those taxes (split()). For every place a
	 * document shows "VAT 19 %" lines: the checkout summary, the documents, the mails, the PDFs, the API.
	 *
	 * @param array[] $byRate             {rate, amount, taxable?, name?, ...} as the caller has them
	 * @param array   $componentsByRate   rateKey (ConfigboxDiscountSplit::rateKey()) => components; a rate missing here
	 *                                    stays as it is
	 * @return array[] the same shape, plus name (the tax's own name, '' for the store's usual one), kind and
	 *                 componentRate (the tax's own rate where it differs from the combined rate)
	 */
	public static function expand(array $byRate, array $componentsByRate) {

		$out = array();

		foreach ($byRate as $row) {

			$key = ConfigboxDiscountSplit::rateKey($row['rate']);
			$components = isset($componentsByRate[$key]) ? $componentsByRate[$key] : null;

			if (!self::isSplit($components)) {
				$out[] = $row;
				continue;
			}

			$taxable = isset($row['taxable']) ? (float) $row['taxable'] : ((float) $row['rate'] != 0.0 ? (float) $row['amount'] * 100 / (float) $row['rate'] : 0.0);

			foreach (self::split($taxable, (float) $row['amount'], $components) as $part) {
				$copy = $row;
				$copy['rate'] = $part['rate'];
				$copy['amount'] = $part['amount'];
				if (isset($row['taxable'])) {
					$copy['taxable'] = $part['taxable'];
				}
				if (isset($row['tax'])) {
					$copy['tax'] = $part['amount'];
				}
				$copy['name'] = $part['name'];
				$copy['kind'] = $part['kind'];
				$copy['compound'] = $part['compound'];
				$out[] = $copy;
			}
		}

		return $out;
	}

	/**
	 * The components of a document's lines by their combined rate - what expand() needs for a frozen document.
	 * A rate whose lines carry different sets of taxes is left whole (one line with the combined rate).
	 *
	 * @param string $docType quote | order
	 * @param int    $docId
	 * @return array rateKey => components
	 */
	public static function componentsOfDocument($docType, $docId) {

		$table = ($docType === 'quote') ? '#__cbx_quote_line' : '#__cbx_order_line';
		$fk = ($docType === 'quote') ? 'quote_id' : 'order_id';

		if (!ConfigboxUpdateHelper::tableFieldExists($table, 'tax_components')) {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `tax_rate`, `tax_components`, `taxable_amount` AS `net`, `tax_amount` AS `tax` FROM `".$table."` WHERE `".$fk."` = :id AND `tax_amount` <> 0", array('id' => (int) $docId));

		return self::componentsByRateOf((array) $db->loadObjectList());
	}

	/**
	 * @param object[]|array[] $lines each with tax_rate (or rate) and tax_components (JSON or array); with net and tax,
	 *                                the components get lineAmount: the sum of the lines' own amounts of each tax (parts()),
	 *                                where every line of the rate was taxed tax by tax (its tax is the sum of its parts)
	 * @return array rateKey => components (only the rates whose lines all agree)
	 */
	public static function componentsByRateOf(array $lines) {

		$out = array();
		$conflict = array();
		$sums = array();

		foreach ($lines as $line) {
			$line = (array) $line;
			$rate = isset($line['tax_rate']) ? $line['tax_rate'] : (isset($line['rate']) ? $line['rate'] : 0);
			$components = isset($line['tax_components']) ? $line['tax_components'] : (isset($line['components']) ? $line['components'] : null);
			if (is_string($components)) {
				$components = self::decode($components);
			}
			$key = ConfigboxDiscountSplit::rateKey($rate);
			$signature = self::isSplit($components) ? json_encode($components) : '';
			if (isset($out[$key]) && json_encode($out[$key]) !== ($signature ?: 'null')) {
				$conflict[$key] = true;
			}
			$out[$key] = self::isSplit($components) ? $components : null;

			// Each tax's own amount on this line
			if (!array_key_exists($key, $sums) || $sums[$key] !== null) {
				$parts = null;
				if (isset($line['net']) && isset($line['tax']) && self::roundsSeparately($rate, $components)) {
					$parts = self::parts((float) $line['net'], array_values($components));
					if (abs(array_sum($parts) - (float) $line['tax']) > 0.00005) {
						$parts = null;
					}
				}
				if ($parts === null) {
					$sums[$key] = null;
				}
				else {
					foreach ($parts as $index => $part) {
						$sums[$key][$index] = (isset($sums[$key][$index]) ? $sums[$key][$index] : 0.0) + $part;
					}
				}
			}
		}

		foreach (array_keys($conflict) as $key) {
			unset($out[$key]);
		}

		$out = array_filter($out);
		foreach ($out as $key => $components) {
			if (!empty($sums[$key])) {
				foreach (array_keys($components) as $index) {
					$out[$key][$index]['lineAmount'] = round($sums[$key][$index], 2);
				}
			}
		}

		return $out;
	}

	/**
	 * The label of one tax on a document: its own name with its rate ("PST 7%"), or the store's usual label
	 * (Commerce2QuoteService::taxAtRateLabel(), "VAT 19%").
	 *
	 * @param array|object $tax rate, name
	 * @return string
	 */
	public static function label($tax) {
		$tax = (array) $tax;
		$name = isset($tax['name']) ? trim((string) $tax['name']) : '';
		if (Commerce2QuoteService::isDefaultTaxName($name)) {
			return Commerce2QuoteService::taxAtRateLabel($tax['rate']);
		}
		return sprintf(KText::_('TAX_NAMED_AT_RATE', '%s %s'), $name, cbtaxrate((float) $tax['rate']));
	}

	/**
	 * Forget what resolve() remembered (after a rate changed in this request).
	 */
	public static function forget() {
		self::$memo = array();
		ConfigboxPrices::forgetTaxRates();
	}

	protected static function countryCode($countryId) {
		$country = ConfigboxCountryHelper::getCountry((int) $countryId);
		return ($country && !empty($country->country_2_code)) ? strtoupper((string) $country->country_2_code) : '';
	}

}
