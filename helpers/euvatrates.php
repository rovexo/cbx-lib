<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxEuVatRates - the VAT rates of the 27 EU member states, by rate category, with the date each takes effect.
 *
 * A tax class may name an EU rate category (standard, reduced ...; #__configbox_tax_classes.eu_rate_category). Where
 * the class has no rate of its own for the delivery country (a country's, state's, county's or city's rate always
 * wins), the country's rate of that category is taken from this table (ConfigboxTaxRates::resolve()). A class without
 * a category never reads it - stores that set their rates by hand keep them exactly.
 *
 * The table (#__cbx_eu_vat_rate) is seeded by migration 3.8.405 from helpers/data/eu_vat_rates.php (its sources and
 * their dates are in that file) and kept up to date by later migrations; the store edits it under Settings - EU VAT
 * rates. A row with a valid_from date in the future is a scheduled change: it applies from that day on.
 *
 * A country without a rate of the category (not every state has a super-reduced or a parking rate) gets its standard
 * rate - never less than due; the setup checklist names the gaps (gaps()) so the store enters the country's rate.
 */
class ConfigboxEuVatRates {

	const STANDARD = 'standard';
	const REDUCED = 'reduced';
	const REDUCED_LOW = 'reduced_low';
	const SUPER_REDUCED = 'super_reduced';
	const ZERO = 'zero';
	const PARKING = 'parking';

	const CATEGORIES = array(self::STANDARD, self::REDUCED, self::REDUCED_LOW, self::SUPER_REDUCED, self::ZERO, self::PARKING);

	/** The member states (Greece as GR - the table uses ISO codes, not the VAT prefix EL) */
	const COUNTRIES = array(
		'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE', 'IT', 'LV', 'LT',
		'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE',
	);

	/** @var array|null country => category => rows (valid_from descending) */
	protected static $rows = null;

	/**
	 * The categories with their labels, for the tax class form ('' = the class does not use the table).
	 *
	 * @param bool $withNone
	 * @return string[]
	 */
	public static function getCategoryChoices($withNone = true) {
		$choices = array();
		if ($withNone) {
			$choices[''] = KText::_('EU_RATE_CATEGORY_NONE', 'Not used - the rates entered here and for the countries apply');
		}
		$choices[self::STANDARD] = KText::_('EU_RATE_CATEGORY_STANDARD', 'Standard rate');
		$choices[self::REDUCED] = KText::_('EU_RATE_CATEGORY_REDUCED', 'Reduced rate');
		$choices[self::REDUCED_LOW] = KText::_('EU_RATE_CATEGORY_REDUCED_LOW', 'Second reduced rate (the lower one)');
		$choices[self::SUPER_REDUCED] = KText::_('EU_RATE_CATEGORY_SUPER_REDUCED', 'Super-reduced rate');
		$choices[self::ZERO] = KText::_('EU_RATE_CATEGORY_ZERO', 'Zero rate');
		$choices[self::PARKING] = KText::_('EU_RATE_CATEGORY_PARKING', 'Parking rate');
		return $choices;
	}

	/**
	 * The rate of a category in a member state on a day.
	 *
	 * @param string $countryCode ISO alpha-2 (GR for Greece)
	 * @param string $category    one of CATEGORIES
	 * @param string $date        Y-m-d, today if empty
	 * @return float|null NULL for a country that is not a member state (or a table without rows for it); a missing
	 *                    category falls back to the standard rate
	 */
	public static function rateFor($countryCode, $category, $date = '') {

		$countryCode = strtoupper((string) $countryCode);
		$date = ($date !== '') ? substr((string) $date, 0, 10) : gmdate('Y-m-d');

		$rows = self::getRows();

		if (!isset($rows[$countryCode])) {
			return null;
		}

		foreach (array((string) $category, self::STANDARD) as $tryCategory) {
			if (empty($rows[$countryCode][$tryCategory])) {
				continue;
			}
			foreach ($rows[$countryCode][$tryCategory] as $row) {
				if ($row['valid_from'] <= $date) {
					return (float) $row['rate'];
				}
			}
		}

		return null;
	}

	/**
	 * The member states that have no rate of a category on a day (they are charged their standard rate).
	 *
	 * @param string $category
	 * @param string $date
	 * @return string[] ISO codes
	 */
	public static function gaps($category, $date = '') {
		$date = ($date !== '') ? $date : gmdate('Y-m-d');
		$rows = self::getRows();
		$gaps = array();
		foreach (self::COUNTRIES as $code) {
			$has = false;
			foreach (isset($rows[$code][$category]) ? $rows[$code][$category] : array() as $row) {
				if ($row['valid_from'] <= $date) {
					$has = true;
					break;
				}
			}
			if (!$has) {
				$gaps[] = $code;
			}
		}
		return $gaps;
	}

	/**
	 * Rate changes that take effect after today, for the dashboard and the setup checklist.
	 *
	 * @return array[] country_code, category, rate, valid_from
	 */
	public static function scheduledChanges() {
		$today = gmdate('Y-m-d');
		$out = array();
		foreach (self::getRows() as $country => $categories) {
			foreach ($categories as $category => $rows) {
				foreach ($rows as $row) {
					if ($row['valid_from'] > $today) {
						$out[] = array('country_code' => $country, 'category' => $category, 'rate' => (float) $row['rate'], 'valid_from' => $row['valid_from']);
					}
				}
			}
		}
		return $out;
	}

	/**
	 * Every row, grouped.
	 * @return array
	 */
	protected static function getRows() {

		if (self::$rows !== null) {
			return self::$rows;
		}

		self::$rows = array();

		if (!ConfigboxUpdateHelper::tableExists('#__cbx_eu_vat_rate')) {
			return self::$rows;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `country_code`, `category`, `rate`, `valid_from` FROM `#__cbx_eu_vat_rate` ORDER BY `country_code`, `category`, `valid_from` DESC");

		foreach ((array) $db->loadAssocList() as $row) {
			self::$rows[strtoupper($row['country_code'])][$row['category']][] = $row;
		}

		return self::$rows;
	}

	/**
	 * Forget the rows read in this request (after the table changed).
	 */
	public static function forget() {
		self::$rows = null;
		ConfigboxTaxRates::forget();
	}

	/**
	 * Writes the shipped rates (helpers/data/eu_vat_rates.php) into the table: a row the store has not changed is
	 * brought up to date, one it changed (is_seed = 0) is kept. Used by the migrations that ship rates.
	 *
	 * @param array[] $rates rows: country_code, category, rate, valid_from, note
	 * @param string  $source what the rows were taken from, with its date
	 * @return int rows written
	 */
	public static function seed(array $rates, $source) {

		$db = KenedoPlatform::getDb();
		$written = 0;

		foreach ($rates as $rate) {

			$db->setPreparedQuery("SELECT `id`, `rate`, `is_seed` FROM `#__cbx_eu_vat_rate` WHERE `country_code` = :country AND `category` = :category AND `valid_from` = :from",
				array('country' => $rate['country_code'], 'category' => $rate['category'], 'from' => $rate['valid_from']));
			$existing = $db->loadObject();

			if ($existing && !(int) $existing->is_seed) {
				continue;
			}

			$row = new stdClass();
			$row->country_code = strtoupper($rate['country_code']);
			$row->category = $rate['category'];
			$row->rate = (float) $rate['rate'];
			$row->valid_from = $rate['valid_from'];
			$row->note = isset($rate['note']) ? (string) $rate['note'] : null;
			$row->source = (string) $source;
			$row->is_seed = 1;

			if ($existing) {
				$row->id = (int) $existing->id;
				$db->updateObject('#__cbx_eu_vat_rate', $row, 'id');
			}
			else {
				$db->insertObject('#__cbx_eu_vat_rate', $row, 'id');
			}
			$written++;
		}

		self::forget();
		return $written;
	}

	/**
	 * A member state's name for the EU rate screens: its short name in the reader's language as PHP's intl knows it
	 * ("Czechia", "Slovakia" - the names the EU uses), in English too. The store's country list may hold older long
	 * forms ("Czech Republic", "Slovakia (Slovak Republic)"); those stay the store's for addresses and documents.
	 * Without intl, the store's name; without that, the code.
	 *
	 * @param string $code ISO 3166-1 alpha-2
	 * @return string
	 */
	public static function memberStateName($code) {
		$code = strtoupper((string) $code);
		if (class_exists('Locale')) {
			$locale = str_replace('-', '_', (string) KText::getLanguageTag());
			$name = (string) Locale::getDisplayRegion('-'.$code, ($locale !== '') ? $locale : 'en');
			if ($name !== '' && $name !== $code) {
				return $name;
			}
		}
		$countryId = (int) ConfigboxCountryHelper::getCountryIdByCountry2Code($code);
		$name = $countryId ? (string) ConfigboxCountryHelper::getCountryName($countryId) : '';
		return ($name !== '') ? $name : $code;
	}

	/**
	 * The EU rates as one tax class sees them (Settings - Tax classes - EU rates, view admintaxclasseurates): per member
	 * state the current standard and reduced rates, the shipped rate of the class's category, the class's own rate for
	 * the country (an override - #__configbox_tax_class_rates with only the country set, which ConfigboxTaxRates::
	 * resolve() prefers to the table) and the next scheduled change of the category's rate.
	 *
	 * @param int $classId
	 * @return object {classId, category, rows[]}; rows: {code, name, countryId, standard, reduced[], categoryRate
	 *                (shipped, today), validFrom (of that rate), override (float|null), change ({rate, validFrom}|null)}
	 */
	public static function getClassTable($classId) {

		$classId = (int) $classId;
		$category = self::getClassCategory($classId);
		$rows = self::getRows();
		$today = gmdate('Y-m-d');

		// Names and ids first: they query, and a query between preparing and loading would replace the prepared one
		$countries = array();
		foreach (self::COUNTRIES as $code) {
			$countryId = (int) ConfigboxCountryHelper::getCountryIdByCountry2Code($code);
			$countries[$code] = array('id' => $countryId, 'name' => self::memberStateName($code));
		}

		$overrides = self::getClassOverrides($classId);

		$current = function ($code, $cat) use ($rows, $today) {
			foreach (isset($rows[$code][$cat]) ? $rows[$code][$cat] : array() as $row) {
				if ($row['valid_from'] <= $today) {
					return $row;
				}
			}
			return null;
		};

		$out = array();
		foreach (self::COUNTRIES as $code) {
			$usedCategory = ($category !== '') ? $category : self::STANDARD;
			$used = $current($code, $usedCategory) ?: $current($code, self::STANDARD);
			$standard = $current($code, self::STANDARD);
			$reduced = array();
			foreach (array(self::REDUCED_LOW, self::REDUCED) as $cat) {
				$row = $current($code, $cat);
				if ($row) {
					$reduced[] = (float) $row['rate'];
				}
			}
			$change = null;
			foreach (isset($rows[$code][$usedCategory]) ? $rows[$code][$usedCategory] : array() as $row) {
				if ($row['valid_from'] > $today && ($change === null || $row['valid_from'] < $change['validFrom'])) {
					$change = array('rate' => (float) $row['rate'], 'validFrom' => $row['valid_from']);
				}
			}
			sort($reduced);
			$countryId = $countries[$code]['id'];
			$out[] = (object) array(
				'code' => $code, 'name' => $countries[$code]['name'], 'countryId' => $countryId,
				'standard' => $standard ? (float) $standard['rate'] : null,
				'reduced' => $reduced,
				'categoryRate' => $used ? (float) $used['rate'] : null,
				'validFrom' => $used ? (string) $used['valid_from'] : '',
				'override' => ($countryId && isset($overrides[$countryId])) ? $overrides[$countryId] : null,
				'change' => $change ? (object) $change : null,
			);
		}

		usort($out, function ($a, $b) { return strcoll($a->name, $b->name); });

		$table = (object) array('classId' => $classId, 'category' => $category, 'rows' => $out);
		KenedoObserver::triggerEvent('onConfigboxBuildTaxClassEuRates', array(&$table));
		return $table;
	}

	/**
	 * @param int $classId
	 * @return string the class's EU rate category, '' for none
	 */
	public static function getClassCategory($classId) {
		if (!ConfigboxUpdateHelper::tableFieldExists('#__configbox_tax_classes', 'eu_rate_category')) {
			return '';
		}
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `eu_rate_category` FROM `#__configbox_tax_classes` WHERE `id` = :id", array('id' => (int) $classId));
		return (string) $db->loadResult();
	}

	/**
	 * The class's own rates for whole countries: country id => rate.
	 *
	 * @param int $classId
	 * @return float[]
	 */
	public static function getClassOverrides($classId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `country_id`, `tax_rate` FROM `#__configbox_tax_class_rates`
			WHERE `tax_class_id` = :id AND `country_id` IS NOT NULL AND `state_id` IS NULL AND `county_id` IS NULL AND `city_id` IS NULL AND `tax_rate` IS NOT NULL",
			array('id' => (int) $classId));
		$out = array();
		foreach ((array) $db->loadObjectList() as $row) {
			$out[(int) $row->country_id] = (float) $row->tax_rate;
		}
		return $out;
	}

	/**
	 * Sets the EU rate category a class uses ('' for none). Open quotes follow (ConfigboxQuoteTaxRates).
	 *
	 * @param int    $classId
	 * @param string $category one of CATEGORIES or ''
	 * @return bool false for an unknown category
	 */
	public static function setClassCategory($classId, $category) {
		$category = (string) $category;
		if ($category !== '' && !in_array($category, self::CATEGORIES, true)) {
			return false;
		}
		ConfigboxQuoteTaxRates::follow(function () use ($classId, $category) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("UPDATE `#__configbox_tax_classes` SET `eu_rate_category` = :category WHERE `id` = :id",
				array('category' => ($category === '') ? null : $category, 'id' => (int) $classId));
			$db->query();
			self::afterClassChange();
		});
		KenedoObserver::triggerEvent('onConfigboxAfterSetTaxClassEuCategory', array((int) $classId, $category));
		return true;
	}

	/**
	 * Sets or clears a class's own rate for a member state (null: back to the shipped rate). Keeps the rest of the
	 * class's row for the country (tax code, names, a second tax). Open quotes follow (ConfigboxQuoteTaxRates).
	 *
	 * @param int        $classId
	 * @param string     $countryCode one of COUNTRIES
	 * @param float|null $rate percent, 0-99.99
	 * @return bool false for a country that is not a member state or not in the country list, or a rate out of range
	 */
	public static function setClassOverride($classId, $countryCode, $rate) {

		$countryCode = strtoupper((string) $countryCode);
		$countryId = in_array($countryCode, self::COUNTRIES, true) ? (int) ConfigboxCountryHelper::getCountryIdByCountry2Code($countryCode) : 0;
		if (!$countryId || ($rate !== null && ((float) $rate < 0 || (float) $rate >= 100))) {
			return false;
		}

		$request = array('classId' => (int) $classId, 'countryCode' => $countryCode, 'rate' => ($rate === null) ? null : round((float) $rate, 2));
		KenedoObserver::triggerEvent('onConfigboxBeforeSetTaxClassEuOverride', array(&$request));
		$rate = $request['rate'];

		ConfigboxQuoteTaxRates::follow(function () use ($classId, $countryId, $rate) {
			$db = KenedoPlatform::getDb();
			// The unique key does not see rows with NULL places as equal, so look first
			$db->setPreparedQuery("SELECT `tax_code`, `tax_name`, `tax2_name`, `tax2_rate` FROM `#__configbox_tax_class_rates`
				WHERE `tax_class_id` = :class AND `country_id` = :country AND `state_id` IS NULL AND `county_id` IS NULL AND `city_id` IS NULL",
				array('class' => (int) $classId, 'country' => $countryId));
			$existing = $db->loadObject();

			$where = "WHERE `tax_class_id` = :class AND `country_id` = :country AND `state_id` IS NULL AND `county_id` IS NULL AND `city_id` IS NULL";
			if ($existing) {
				$keepsMore = ((string) $existing->tax_code !== '' || (string) $existing->tax_name !== '' || (string) $existing->tax2_name !== '' || $existing->tax2_rate !== null);
				if ($rate === null && !$keepsMore) {
					$db->setPreparedQuery("DELETE FROM `#__configbox_tax_class_rates` ".$where, array('class' => (int) $classId, 'country' => $countryId));
				}
				else {
					$db->setPreparedQuery("UPDATE `#__configbox_tax_class_rates` SET `tax_rate` = :rate ".$where, array('rate' => $rate, 'class' => (int) $classId, 'country' => $countryId));
				}
				$db->query();
			}
			elseif ($rate !== null) {
				$db->setPreparedQuery("INSERT INTO `#__configbox_tax_class_rates` (`tax_class_id`, `country_id`, `tax_rate`) VALUES (:class, :country, :rate)",
					array('class' => (int) $classId, 'country' => $countryId, 'rate' => $rate));
				$db->query();
			}
			self::afterClassChange();
		});

		KenedoObserver::triggerEvent('onConfigboxAfterSetTaxClassEuOverride', array((int) $classId, $countryCode, $rate));
		return true;
	}

	/**
	 * Where the shipped rates came from, for the line under the table: the source of the newest shipped row.
	 *
	 * @return string '' when none is known
	 */
	public static function getShippedSource() {
		if (!ConfigboxUpdateHelper::tableExists('#__cbx_eu_vat_rate')) {
			return '';
		}
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `source` FROM `#__cbx_eu_vat_rate` WHERE `is_seed` = 1 AND `source` IS NOT NULL AND `source` <> '' ORDER BY `id` DESC LIMIT 1");
		return (string) $db->loadResult();
	}

	/**
	 * The tax rates are cached: drop them after a class's rates changed.
	 */
	protected static function afterClassChange() {
		ConfigboxCacheHelper::purgeCache();
		self::forget();
	}

}
