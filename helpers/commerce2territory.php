<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxCommerce2Territory — where a sales partner sells: its territories, and who is responsible
 * for it at the store (the regional sales manager).
 *
 * A TERRITORY is a country, or one level below it: a state / province / region, named by its
 * ISO 3166-2 code (`AT-4`, `US-CA` - the codes `#__cbx_states.iso_code` already holds, and the
 * ones the map's outlines carry). `region_code` is '' for the whole country.
 *
 * Territories are a store feature that is switched on in the sales partner settings
 * (`partner_territories_enabled`); switched off, nothing asks for them and nothing shows them.
 *
 * OVERLAPS ARE ALLOWED AND REPORTED. Two partners may share a territory - a store may want exactly
 * that, or be in the middle of handing a region over - so an overlap never blocks a save. It is said
 * where the assignment is made, on the partner's record and on the map. Two assignments overlap when
 * they are in the same country and either is for the whole country, or both name the same region.
 * Rejected partners do not count.
 *
 * @see ConfigboxModelSalesPartnerTerritories
 * @see ConfigboxViewSalesPartnerMap
 */
class ConfigboxCommerce2Territory {

	/** @var string[]|null country code => name */
	protected static $countries;

	/** @var array[] country code => (region code => name) */
	protected static $regions = array();

	/**
	 * @var int|null A fixed "now" for resolvePeriod() when the caller hands none in: a test's clock (the
	 * recorder of tests/php/mvc-nets sets it). Null, as it is in every request of a store: the clock.
	 */
	protected static $fixedNow;

	/**
	 * @return bool Whether the store works with sales territories.
	 */
	public static function isEnabled() {
		return ConfigboxLicense::has(ConfigboxLicense::ADDON_PORTAL) && (string) ConfigboxCommerce2Settings::get('partner_territories_enabled', '0') === '1';
	}

	/**
	 * The store's countries by their names in the reader's language ("Österreich" in a German back
	 * office) where PHP knows them, else as the store keeps them (the country table holds one, English,
	 * name). The territory table, the map and the labels read these.
	 *
	 * @return string[] ISO country code => name, by name.
	 */
	public static function getCountries() {

		if (self::$countries === null) {

			self::$countries = array();

			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT `country_2_code`, `country_name` FROM `#__cbx_countries` WHERE `country_2_code` != '' ORDER BY `country_name`");
			$rows = (array) $db->loadObjectList();

			// English keeps the store's own names - they are English already, and its list is the one
			// the store chose (ICU's would rename some, "Russian Federation" to "Russia").
			$locale = str_replace('-', '_', (string) KText::getLanguageTag());
			if (stripos($locale, 'en') === 0) {
				$locale = '';
			}

			foreach ($rows as $row) {
				$code = strtoupper($row->country_2_code);
				$name = (string) $row->country_name;
				if (class_exists('Locale') && $locale !== '') {
					$local = (string) Locale::getDisplayRegion('-'.$code, $locale);
					// An unknown code comes back as itself - the store's name is better then.
					if ($local !== '' && $local !== $code) {
						$name = $local;
					}
				}
				self::$countries[$code] = $name;
			}

			// By name as the language sorts ("Österreich" with the O's, not after Z)
			if (class_exists('Collator') && $locale !== '') {
				(new Collator($locale))->asort(self::$countries);
			}
		}

		return self::$countries;
	}

	/**
	 * @param string $countryCode
	 * @return string[] ISO 3166-2 code => name of the country's states / provinces, by name. Empty for a
	 *                  country the store keeps none for.
	 */
	public static function getRegions($countryCode) {

		$countryCode = strtoupper(trim((string) $countryCode));

		if (!preg_match('/^[A-Z]{2}$/', $countryCode)) {
			return array();
		}

		if (!isset(self::$regions[$countryCode])) {

			$regions = array();

			// The states and provinces the map has outlines for (Natural Earth, ISO 3166-2) - a region
			// that cannot be drawn cannot be told apart on the map either.
			$file = KenedoPlatform::p()->getDirAssets().'/geo/regions/'.$countryCode.'.json';

			if (is_file($file)) {
				$outlines = json_decode((string) file_get_contents($file), true);
				foreach (is_array($outlines) ? $outlines : array() as $code => $outline) {
					$regions[strtoupper($code)] = isset($outline['n']) ? (string) $outline['n'] : (string) $code;
				}
			}

			// The store's own list names them as the store does - and adds what only it knows.
			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT s.`iso_code`, s.`name`
				FROM `#__cbx_states` AS s
				JOIN `#__cbx_countries` AS c ON c.`id` = s.`country_id`
				WHERE c.`country_2_code` = '".$db->getEscaped($countryCode)."' AND s.`iso_code` LIKE '".$db->getEscaped($countryCode)."-%'");

			foreach ((array) $db->loadObjectList() as $row) {
				$regions[strtoupper($row->iso_code)] = (string) $row->name;
			}

			asort($regions, SORT_FLAG_CASE | SORT_STRING);

			self::$regions[$countryCode] = $regions;
		}

		return self::$regions[$countryCode];
	}

	/**
	 * @param string $countryCode
	 * @param string $regionCode '' for the whole country
	 * @return string "Austria" or "Oberösterreich, Austria"
	 */
	public static function getLabel($countryCode, $regionCode = '') {

		$countries = self::getCountries();
		$country = isset($countries[$countryCode]) ? $countries[$countryCode] : $countryCode;

		if ((string) $regionCode === '') {
			return $country;
		}

		$regions = self::getRegions($countryCode);

		return (isset($regions[$regionCode]) ? $regions[$regionCode] : $regionCode).', '.$country;
	}

	/**
	 * Brings what somebody typed or an address holds into the stored form.
	 *
	 * @param string $countryCode
	 * @param string $regionCode ISO 3166-2 code, with or without its country ("AT-4", "4", "at-4"), or ''
	 * @return string[] array(country code, region code)
	 * @throws KenedoValidationException
	 */
	public static function normalize($countryCode, $regionCode = '') {

		$countryCode = strtoupper(trim((string) $countryCode));
		$regionCode = strtoupper(trim((string) $regionCode));

		if (!preg_match('/^[A-Z]{2}$/', $countryCode)) {
			throw new KenedoValidationException(KText::_('COMMERCE2_PARTNER_COUNTRY_INVALID', 'The country is a two-letter code, like AT or DE.'));
		}

		if ($regionCode !== '' && strpos($regionCode, $countryCode.'-') !== 0) {
			$regionCode = $countryCode.'-'.$regionCode;
		}

		if ($regionCode !== '' && !preg_match('/^[A-Z]{2}-[A-Z0-9]{1,8}$/', $regionCode)) {
			throw new KenedoValidationException(KText::_('COMMERCE2_TERRITORY_REGION_INVALID', 'That is not a region code. Use the code of a state or province, like AT-4 or US-CA.'));
		}

		return array($countryCode, $regionCode);
	}

	/**
	 * A partner's territories.
	 *
	 * @param int $partnerId
	 * @return object[] id, country_code, region_code, label - by label
	 */
	public static function getTerritories($partnerId) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id`, `country_code`, `region_code` FROM `#__cbx_sales_partner_territory` WHERE `sales_partner_id` = ".(int) $partnerId);
		$rows = (array) $db->loadObjectList();

		foreach ($rows as $row) {
			$row->label = self::getLabel($row->country_code, $row->region_code);
		}

		usort($rows, function($a, $b) { return strcasecmp($a->label, $b->label); });

		return $rows;
	}

	/**
	 * A partner's territories as the partner reads them in the partner area: the country by its name in
	 * the page's language ("Österreich" on a German page) where PHP knows it, else as the store keeps it;
	 * a region by the name the store or the map has for it.
	 *
	 * @param int    $partnerId
	 * @param string $langTag The page's language (de-DE)
	 * @return string[] "Österreich", "Bayern, Deutschland" - by name
	 */
	public static function getPlaceNames($partnerId, $langTag) {

		$locale = str_replace('-', '_', (string) $langTag);
		$names = array();

		foreach (self::getTerritories((int) $partnerId) as $territory) {

			$countries = self::getCountries();
			$country = isset($countries[$territory->country_code]) ? $countries[$territory->country_code] : (string) $territory->country_code;

			if (class_exists('Locale') && $locale !== '') {
				$local = (string) Locale::getDisplayRegion('-'.$territory->country_code, $locale);
				// An unknown code comes back as itself - the store's name is better then.
				if ($local !== '' && $local !== $territory->country_code) {
					$country = $local;
				}
			}

			if ((string) $territory->region_code === '') {
				$names[] = $country;
				continue;
			}

			$regions = self::getRegions($territory->country_code);
			$names[] = (isset($regions[$territory->region_code]) ? $regions[$territory->region_code] : (string) $territory->region_code).', '.$country;
		}

		// By name as the language sorts ("Österreich" with the O's, not after Z).
		if (class_exists('Collator') && $locale !== '') {
			(new Collator($locale))->sort($names);
		}
		else {
			usort($names, 'strcasecmp');
		}

		return $names;
	}

	/**
	 * Assigns a territory to a partner. Assigning what it already has changes nothing.
	 *
	 * @param int    $partnerId
	 * @param string $countryCode
	 * @param string $regionCode '' for the whole country
	 * @return int the territory's id
	 * @throws KenedoValidationException|KenedoNotFoundException
	 */
	public static function assign($partnerId, $countryCode, $regionCode = '') {

		list($countryCode, $regionCode) = self::normalize($countryCode, $regionCode);

		if (!ConfigboxCommerce2Partner::getPartner($partnerId)) {
			throw new KenedoNotFoundException('There is no sales partner with ID '.(int) $partnerId.'.');
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id` FROM `#__cbx_sales_partner_territory` WHERE `sales_partner_id` = :partner AND `country_code` = :country AND `region_code` = :region",
			array('partner' => (int) $partnerId, 'country' => $countryCode, 'region' => $regionCode));
		$existing = (int) $db->loadResult();

		if ($existing) {
			return $existing;
		}

		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');

		$row = new stdClass();
		$row->id = null;
		$row->sales_partner_id = (int) $partnerId;
		$row->country_code = $countryCode;
		$row->region_code = $regionCode;
		$row->created_at = $now;
		$row->updated_at = $now;
		$db->insertObject('#__cbx_sales_partner_territory', $row, 'id');

		ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::TERRITORY_ASSIGNED, (int) $row->id, array(), array(), 'assigned');

		return (int) $row->id;
	}

	/**
	 * @param int $partnerId
	 * @param int $territoryId
	 */
	public static function unassign($partnerId, $territoryId) {

		$before = ConfigboxApiRepresentation::get('territory', (int) $territoryId);

		$db = KenedoPlatform::getDb();
		$db->setQuery("DELETE FROM `#__cbx_sales_partner_territory` WHERE `id` = ".(int) $territoryId." AND `sales_partner_id` = ".(int) $partnerId);
		$db->query();

		if ($before && (int) $before['salesPartnerId'] === (int) $partnerId && $db->getAffectedRows()) {
			ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::TERRITORY_UNASSIGNED, (int) $territoryId, array(), array(), 'unassigned', $before);
		}
	}

	/**
	 * A territory as one code - what the company form and the API's `territories` list carry: the
	 * country code for a whole country (`AT`), the ISO 3166-2 code for a state or province (`AT-7`).
	 *
	 * @param string $code
	 * @return string[] array(country code, region code) - the region code '' for the whole country
	 * @throws KenedoValidationException
	 */
	public static function parseCode($code) {

		$code = strtoupper(trim((string) $code));

		return self::normalize(substr($code, 0, 2), (strlen($code) > 2) ? $code : '');
	}

	/**
	 * Makes a partner's territories the given set: what is not in it goes, what is new is added, what
	 * stays keeps its row.
	 *
	 * @param int      $partnerId
	 * @param string[] $codes As parseCode() takes them
	 * @throws KenedoValidationException
	 */
	public static function setTerritories($partnerId, array $codes) {

		$wanted = array();

		foreach ($codes as $code) {
			list($countryCode, $regionCode) = self::parseCode($code);
			$wanted[$countryCode.'|'.$regionCode] = array($countryCode, $regionCode);
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id`, `country_code`, `region_code` FROM `#__cbx_sales_partner_territory` WHERE `sales_partner_id` = ".(int) $partnerId);

		foreach ((array) $db->loadObjectList() as $row) {

			$key = $row->country_code.'|'.$row->region_code;

			if (isset($wanted[$key])) {
				unset($wanted[$key]);
			}
			else {
				$db->setQuery("DELETE FROM `#__cbx_sales_partner_territory` WHERE `id` = ".(int) $row->id);
				$db->query();
			}
		}

		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');

		foreach ($wanted as $territory) {
			$row = new stdClass();
			$row->id = null;
			$row->sales_partner_id = (int) $partnerId;
			$row->country_code = $territory[0];
			$row->region_code = $territory[1];
			$row->created_at = $now;
			$row->updated_at = $now;
			$db->insertObject('#__cbx_sales_partner_territory', $row, 'id');
		}
	}

	/**
	 * A set of territories as the company form shows it - named, and with what it shares with other
	 * partners. The set need not be stored: the form asks for the one it holds at the moment.
	 *
	 * @param int      $partnerId The partner the set is (or will be) of; 0 for a company not stored yet
	 * @param string[] $codes     As parseCode() takes them; a code that is none is left out
	 * @return array territories => array[] (code, country_code, region_code, label, overlapping), by label;
	 *               warnings => string[] one sentence per place shared with other partners
	 */
	public static function describeTerritories($partnerId, array $codes) {

		$territories = array();

		foreach ($codes as $code) {

			try {
				list($countryCode, $regionCode) = self::parseCode($code);
			}
			catch (KenedoValidationException $e) {
				continue;
			}

			$territories[$countryCode.'|'.$regionCode] = array(
				'code'         => ($regionCode !== '') ? $regionCode : $countryCode,
				'country_code' => $countryCode,
				'region_code'  => $regionCode,
				'label'        => self::getLabel($countryCode, $regionCode),
				'overlapping'  => false,
			);
		}

		$shared = array();

		foreach (self::getAllAssignments() as $other) {

			if ((int) $other->sales_partner_id === (int) $partnerId) {
				continue;
			}

			foreach ($territories as $key => $territory) {

				if ($territory['country_code'] !== $other->country_code) {
					continue;
				}

				if ($territory['region_code'] !== '' && $other->region_code !== '' && $territory['region_code'] !== $other->region_code) {
					continue;
				}

				$territories[$key]['overlapping'] = true;

				// Where the two meet: the region when one of them names one.
				$regionCode = ($territory['region_code'] !== '') ? $territory['region_code'] : (string) $other->region_code;
				$place = $territory['country_code'].'|'.$regionCode;

				if (!isset($shared[$place])) {
					$shared[$place] = array('label' => self::getLabel($territory['country_code'], $regionCode), 'partners' => array());
				}

				$shared[$place]['partners'][(int) $other->sales_partner_id] = (string) $other->company_name;
			}
		}

		$warnings = array();

		foreach ($shared as $place) {
			$warnings[] = sprintf(KText::_('COMMERCE2_TERRITORY_OVERLAP_WARNING', '%1$s is also assigned to %2$s.'), $place['label'], implode(', ', $place['partners']));
		}

		$territories = array_values($territories);
		usort($territories, function($a, $b) { return strcasecmp($a['label'], $b['label']); });

		return array('territories' => $territories, 'warnings' => $warnings);
	}

	/**
	 * Every assignment of a partner that counts (not rejected), with the partner's name.
	 *
	 * @return object[] id, sales_partner_id, country_code, region_code, company_name, status
	 */
	public static function getAllAssignments() {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT t.`id`, t.`sales_partner_id`, t.`country_code`, t.`region_code`, sp.`company_name`, sp.`status`
			FROM `#__cbx_sales_partner_territory` AS t
			JOIN `#__cbx_company` AS sp ON sp.`id` = t.`sales_partner_id`
			WHERE sp.`status` != 'rejected' AND ".ConfigboxCommerce2ManagerScope::getPartnerCondition('sp.`id`')."
			ORDER BY t.`country_code`, t.`region_code`, sp.`company_name`");

		return (array) $db->loadObjectList();
	}

	/**
	 * Territories more than one partner is assigned to.
	 *
	 * @param int $partnerId 0: every overlap. Else only those this partner is part of.
	 * @return array[] each: country_code, region_code (the narrower of the two), label,
	 *                 partners => array(partner id => company name)
	 */
	public static function getOverlaps($partnerId = 0) {

		$byCountry = array();

		foreach (self::getAllAssignments() as $assignment) {
			$byCountry[$assignment->country_code][] = $assignment;
		}

		$overlaps = array();

		foreach ($byCountry as $countryCode => $assignments) {

			$count = count($assignments);

			for ($i = 0; $i < $count; $i++) {
				for ($j = $i + 1; $j < $count; $j++) {

					$a = $assignments[$i];
					$b = $assignments[$j];

					if ((int) $a->sales_partner_id === (int) $b->sales_partner_id) {
						continue;
					}

					if ($a->region_code !== '' && $b->region_code !== '' && $a->region_code !== $b->region_code) {
						continue;
					}

					if ($partnerId && (int) $a->sales_partner_id !== (int) $partnerId && (int) $b->sales_partner_id !== (int) $partnerId) {
						continue;
					}

					// Where they actually meet: the region when one of them names one.
					$regionCode = ($a->region_code !== '') ? $a->region_code : $b->region_code;
					$key = $countryCode.'|'.$regionCode;

					if (!isset($overlaps[$key])) {
						$overlaps[$key] = array(
							'country_code' => $countryCode,
							'region_code'  => $regionCode,
							'label'        => self::getLabel($countryCode, $regionCode),
							'partners'     => array(),
						);
					}

					$overlaps[$key]['partners'][(int) $a->sales_partner_id] = (string) $a->company_name;
					$overlaps[$key]['partners'][(int) $b->sales_partner_id] = (string) $b->company_name;
				}
			}
		}

		return array_values($overlaps);
	}

	/**
	 * The overlaps of one partner, as sentences for the people assigning territories.
	 *
	 * @param int $partnerId
	 * @return string[]
	 */
	public static function getOverlapWarnings($partnerId) {

		$warnings = array();

		foreach (self::getOverlaps($partnerId) as $overlap) {

			$others = $overlap['partners'];
			unset($others[(int) $partnerId]);

			$warnings[] = sprintf(
				KText::_('COMMERCE2_TERRITORY_OVERLAP_WARNING', '%1$s is also assigned to %2$s.'),
				$overlap['label'],
				implode(', ', $others)
			);
		}

		return $warnings;
	}

	/**
	 * The partners responsible for a place: those assigned to the region, then those assigned to the
	 * whole country. Approved partners only.
	 *
	 * @param string $countryCode
	 * @param string $regionCode
	 * @return int[] partner ids
	 */
	public static function getPartnerIdsForPlace($countryCode, $regionCode = '') {

		try {
			list($countryCode, $regionCode) = self::normalize($countryCode, $regionCode);
		}
		catch (Exception $e) {
			return array();
		}

		$ids = array();

		foreach (self::getAllAssignments() as $assignment) {

			if ($assignment->status !== ConfigboxCommerce2Partner::STATUS_APPROVED || $assignment->country_code !== $countryCode) {
				continue;
			}

			if ($assignment->region_code === '' || $assignment->region_code === $regionCode) {
				// Region assignments first.
				if ($assignment->region_code !== '') {
					array_unshift($ids, (int) $assignment->sales_partner_id);
				}
				else {
					$ids[] = (int) $assignment->sales_partner_id;
				}
			}
		}

		return array_values(array_unique($ids));
	}

	/**
	 * The time spans figures can be read for.
	 *
	 * @return string[] key => label
	 */
	public static function getPeriods() {
		return array(
			'1d'  => KText::_('COMMERCE2_MAP_PERIOD_1D', 'Last 24 hours'),
			'7d'  => KText::_('COMMERCE2_MAP_PERIOD_7D', 'Last 7 days'),
			'30d' => KText::_('COMMERCE2_MAP_PERIOD_30D', 'Last 30 days'),
			'90d' => KText::_('COMMERCE2_MAP_PERIOD_90D', 'Last 90 days'),
			'12m' => KText::_('COMMERCE2_MAP_PERIOD_12M', 'Last 12 months'),
			'ytd' => KText::_('COMMERCE2_MAP_PERIOD_YTD', 'This year'),
			'all' => KText::_('COMMERCE2_MAP_PERIOD_ALL', 'All time'),
		);
	}

	/**
	 * The same periods as the picker's buttons name them - short, like the range shortcuts of a
	 * monitoring graph. The full label is the button's tooltip.
	 *
	 * @return string[] key => short label
	 */
	public static function getPeriodShortcuts() {
		return array(
			'1d'  => KText::_('COMMERCE2_MAP_SHORTCUT_1D', '1d'),
			'7d'  => KText::_('COMMERCE2_MAP_SHORTCUT_7D', '1w'),
			'30d' => KText::_('COMMERCE2_MAP_SHORTCUT_30D', '1m'),
			'90d' => KText::_('COMMERCE2_MAP_SHORTCUT_90D', '3m'),
			'12m' => KText::_('COMMERCE2_MAP_SHORTCUT_12M', '12m'),
			'ytd' => KText::_('COMMERCE2_MAP_SHORTCUT_YTD', 'YTD'),
			'all' => KText::_('COMMERCE2_MAP_SHORTCUT_ALL', 'All'),
		);
	}

	/** The period a figures request gets when it names none, or one that does not exist. */
	const DEFAULT_PERIOD = '12m';

	/**
	 * A period as timestamps (UTC, like the documents' created_at): the span itself, the span it is
	 * compared with, and into how many equal slices its trend line is cut.
	 *
	 * The comparison is the span of the same length right before - except "this year", which compares
	 * with the same days of last year, and "all time", which has nothing before it.
	 *
	 * Besides the named periods a key can be a range of days, `2026-01-01..2026-03-31` (both days
	 * included, UTC); it is compared with the same number of days right before it.
	 *
	 * @param string $key
	 * @param int|null $now
	 * @return array key, from (null = from the first document), to, prevFrom, prevTo (null = no comparison), buckets, previousLabel
	 */
	public static function resolvePeriod($key, $now = null) {

		if ($now === null) {
			$now = (self::$fixedNow === null) ? time() : self::$fixedNow;
		}
		$now = (int) $now;
		$day = 86400;

		if (preg_match('/^(\d{4}-\d{2}-\d{2})\.\.(\d{4}-\d{2}-\d{2})$/', (string) $key, $range)) {

			$from = strtotime($range[1].' 00:00:00 UTC');
			$last = strtotime($range[2].' 00:00:00 UTC');

			if ($from !== false && $last !== false) {

				if ($last < $from) {
					list($from, $last) = array($last, $from);
				}

				$to = $last + $day;
				$days = (int) round(($to - $from) / $day);

				return array(
					'key' => gmdate('Y-m-d', $from).'..'.gmdate('Y-m-d', $last), 'from' => $from, 'to' => $to - 1,
					'prevFrom' => $from - ($to - $from), 'prevTo' => $from, 'buckets' => max(2, min(15, $days)),
					'label' => ($days === 1) ? gmdate('j M Y', $from) : gmdate('j M Y', $from).' – '.gmdate('j M Y', $last),
					'previousLabel' => ($days === 1)
						? KText::_('COMMERCE2_MAP_PREVIOUS_DAY', 'the day before')
						: sprintf(KText::_('COMMERCE2_MAP_PREVIOUS_DAYS', 'the %s days before'), $days),
				);
			}
		}

		switch ($key) {

			case '1d':
				return array('key' => '1d', 'from' => $now - $day, 'to' => $now, 'prevFrom' => $now - 2 * $day, 'prevTo' => $now - $day, 'buckets' => 12,
					'previousLabel' => KText::_('COMMERCE2_MAP_PREVIOUS_1D', 'the 24 hours before'));

			case '7d':
				return array('key' => '7d', 'from' => $now - 7 * $day, 'to' => $now, 'prevFrom' => $now - 14 * $day, 'prevTo' => $now - 7 * $day, 'buckets' => 7,
					'previousLabel' => KText::_('COMMERCE2_MAP_PREVIOUS_7D', 'the 7 days before'));

			case '30d':
				return array('key' => '30d', 'from' => $now - 30 * $day, 'to' => $now, 'prevFrom' => $now - 60 * $day, 'prevTo' => $now - 30 * $day, 'buckets' => 15,
					'previousLabel' => KText::_('COMMERCE2_MAP_PREVIOUS_30D', 'the 30 days before'));

			case '90d':
				return array('key' => '90d', 'from' => $now - 90 * $day, 'to' => $now, 'prevFrom' => $now - 180 * $day, 'prevTo' => $now - 90 * $day, 'buckets' => 15,
					'previousLabel' => KText::_('COMMERCE2_MAP_PREVIOUS_90D', 'the 90 days before'));

			case 'ytd':
				$year = (int) gmdate('Y', $now);
				return array('key' => 'ytd', 'from' => gmmktime(0, 0, 0, 1, 1, $year), 'to' => $now,
					'prevFrom' => gmmktime(0, 0, 0, 1, 1, $year - 1), 'prevTo' => strtotime('-1 year', $now), 'buckets' => max(2, (int) gmdate('n', $now)),
					'previousLabel' => KText::_('COMMERCE2_MAP_PREVIOUS_YTD', 'the same time last year'));

			case 'all':
				return array('key' => 'all', 'from' => null, 'to' => $now, 'prevFrom' => null, 'prevTo' => null, 'buckets' => 12, 'previousLabel' => '');

			default:
				$from = strtotime('-12 months', $now);
				return array('key' => '12m', 'from' => $from, 'to' => $now, 'prevFrom' => strtotime('-12 months', $from), 'prevTo' => $from, 'buckets' => 12,
					'previousLabel' => KText::_('COMMERCE2_MAP_PREVIOUS_12M', 'the 12 months before'));
		}
	}

	/** The figures one place or partner carries, in the order they are filled. */
	protected static $figureKeys = array(
		'partnerOrders', 'partnerNet', 'directOrders', 'directNet',
		'partnerQuotes', 'partnerQuoteNet', 'directQuotes', 'directQuoteNet',
	);

	/**
	 * Orders or quotes with the place they count for: the country and region of the billing address,
	 * the delivery address when there is none, the selling partner's own country when there is neither.
	 *
	 * @param string $table `#__cbx_order` or `#__cbx_quote`
	 * @param string[] $leftOut statuses that do not count
	 * @param int|null $since only documents created from then on
	 * @return object[] sales_partner_id, currency, total_net, created, country_code, region_code
	 */
	protected static function loadDocuments($table, array $leftOut, $since) {

		$db = KenedoPlatform::getDb();

		$sql = "SELECT d.`sales_partner_id`, d.`currency`, d.`total_net`, COALESCE(d.`created_at`, d.`updated_at`) AS `created`,
				COALESCE(NULLIF(ba.`country_code`, ''), NULLIF(sa.`country_code`, ''), sp.`country_code`) AS `country_code`,
				IF(NULLIF(ba.`country_code`, '') IS NOT NULL, ba.`subdivision_code`, IF(NULLIF(sa.`country_code`, '') IS NOT NULL, sa.`subdivision_code`, '')) AS `region_code`
			FROM `".$table."` AS d
			LEFT JOIN `#__cbx_address` AS ba ON ba.`id` = d.`billing_address_id`
			LEFT JOIN `#__cbx_address` AS sa ON sa.`id` = d.`shipping_address_id`
			LEFT JOIN `#__cbx_company` AS sp ON sp.`id` = d.`sales_partner_id`
			WHERE d.`status` NOT IN (:left_out)";

		// A regional sales manager's figures are those of their own sales partners.
		$sql .= " AND ".ConfigboxCommerce2ManagerScope::getPartnerCondition('d.`sales_partner_id`');

		// An order that waits for its online payment is no order yet (ConfigboxCommerce2Provisional)
		if ($table === '#__cbx_order') {
			$sql .= " AND ".ConfigboxCommerce2Provisional::sqlVisible('d.');
		}

		$params = array('left_out' => $leftOut);

		if ($since !== null) {
			$sql .= " AND COALESCE(d.`created_at`, d.`updated_at`) >= :since";
			$params['since'] = gmdate('Y-m-d H:i:s', $since);
		}

		$db->setPreparedQuery($sql, $params);

		return (array) $db->loadObjectList();
	}

	/**
	 * What was ordered and quoted where, in one period, next to the period before and as a trend line.
	 *
	 * "Through partners" are documents a sales partner raised for a customer of its own; "own sales" (direct in the code) are
	 * those customers raised themselves. Cancelled orders and declined or expired quotes are left out.
	 * Values are net and in the store's base currency - a document in another currency is counted but
	 * adds nothing to the value.
	 *
	 * Each record carries the eight figures of the period, the same eight for the period before under
	 * `prev` (null when there is none to compare with) and, under `series`, the four values cut into
	 * equal slices of the period, oldest first.
	 *
	 * @param string $periodKey
	 * @return array period, label, previousLabel, hasPrevious, currency, total (record), countries, regions, partners (key => record), regionNames
	 */
	public static function getFigures($periodKey = self::DEFAULT_PERIOD) {

		$period = self::resolvePeriod($periodKey);
		$labels = self::getPeriods();
		$baseCurrency = (string) ConfigboxCurrencyHelper::getBaseCurrency()->code;
		$since = ($period['from'] === null) ? null : (($period['prevFrom'] === null) ? $period['from'] : min($period['from'], $period['prevFrom']));

		$documents = array(
			'Orders' => self::loadDocuments('#__cbx_order', array('cancelled', 'canceled'), $since),
			'Quotes' => self::loadDocuments('#__cbx_quote', array('declined', 'expired', 'draft'), $since),
		);

		$to = $period['to'];
		$from = $period['from'];

		// "All time" starts with the first document there is.
		if ($from === null) {
			$from = $to - 86400;
			foreach ($documents as $rows) {
				foreach ($rows as $row) {
					$created = $row->created ? strtotime($row->created.' UTC') : false;
					if ($created && $created < $from) {
						$from = $created;
					}
				}
			}
		}

		$buckets = (int) $period['buckets'];
		$sliceLength = max(1, ($to - $from) / $buckets);
		$hasPrevious = ($period['prevFrom'] !== null);

		$blank = array_fill_keys(self::$figureKeys, 0);
		$blank['prev'] = array_fill_keys(self::$figureKeys, 0);
		$blank['series'] = array(
			'partnerNet' => array_fill(0, $buckets, 0), 'directNet' => array_fill(0, $buckets, 0),
			'partnerQuoteNet' => array_fill(0, $buckets, 0), 'directQuoteNet' => array_fill(0, $buckets, 0),
		);

		$figures = array('total' => $blank, 'countries' => array(), 'regions' => array(), 'partners' => array());

		foreach ($documents as $noun => $rows) {

			foreach ($rows as $row) {

				$created = $row->created ? strtotime($row->created.' UTC') : $to;

				if ($created >= $from && $created <= $to) {
					$slot = 'cur';
				}
				elseif ($hasPrevious && $created >= $period['prevFrom'] && $created < $period['prevTo']) {
					$slot = 'prev';
				}
				else {
					continue;
				}

				$net = ((string) $row->currency === $baseCurrency) ? (float) $row->total_net : 0.0;
				$partnerId = (int) $row->sales_partner_id;
				$kind = $partnerId ? 'partner' : 'direct';
				$countKey = $kind.$noun;
				$netKey = ($noun === 'Orders') ? $kind.'Net' : $kind.'QuoteNet';
				$slice = min($buckets - 1, max(0, (int) floor(($created - $from) / $sliceLength)));

				// The records this document counts for.
				$targets = array(&$figures['total']);

				if ($partnerId) {
					if (!isset($figures['partners'][$partnerId])) {
						$figures['partners'][$partnerId] = $blank;
					}
					$targets[] = &$figures['partners'][$partnerId];
				}

				$countryCode = strtoupper(trim((string) $row->country_code));

				if (preg_match('/^[A-Z]{2}$/', $countryCode)) {

					if (!isset($figures['countries'][$countryCode])) {
						$figures['countries'][$countryCode] = $blank;
					}
					$targets[] = &$figures['countries'][$countryCode];

					$regionCode = strtoupper(trim((string) $row->region_code));

					if ($regionCode !== '') {

						if (strpos($regionCode, $countryCode.'-') !== 0) {
							$regionCode = $countryCode.'-'.$regionCode;
						}

						if (!isset($figures['regions'][$regionCode])) {
							$figures['regions'][$regionCode] = $blank;
						}
						$targets[] = &$figures['regions'][$regionCode];
					}
				}

				foreach ($targets as &$record) {
					if ($slot === 'cur') {
						$record[$countKey]++;
						$record[$netKey] += $net;
						$record['series'][$netKey][$slice] += $net;
					}
					else {
						$record['prev'][$countKey]++;
						$record['prev'][$netKey] += $net;
					}
				}
				unset($record, $targets);
			}
		}

		// Money to whole cents; and no "before" where there is none.
		$tidy = function(array $record) use ($hasPrevious) {

			foreach (self::$figureKeys as $key) {
				$record[$key] = is_float($record[$key]) ? round($record[$key], 2) : $record[$key];
				$record['prev'][$key] = is_float($record['prev'][$key]) ? round($record['prev'][$key], 2) : $record['prev'][$key];
			}

			foreach ($record['series'] as $key => $values) {
				$record['series'][$key] = array_map(function($value) { return round($value, 2); }, $values);
			}

			if (!$hasPrevious) {
				$record['prev'] = null;
			}

			return $record;
		};

		$regionNames = array();

		foreach (array_keys($figures['regions']) as $regionCode) {
			$countryCode = substr($regionCode, 0, 2);
			$regions = self::getRegions($countryCode);
			$regionNames[$countryCode][$regionCode] = isset($regions[$regionCode]) ? $regions[$regionCode] : $regionCode;
		}

		return array(
			'period'        => $period['key'],
			'label'         => isset($period['label']) ? $period['label'] : $labels[$period['key']],
			'previousLabel' => $period['previousLabel'],
			'hasPrevious'   => $hasPrevious,
			'currency'      => $baseCurrency,
			'total'         => $tidy($figures['total']),
			'countries'     => (object) array_map($tidy, $figures['countries']),
			'regions'       => (object) array_map($tidy, $figures['regions']),
			'partners'      => (object) array_map($tidy, $figures['partners']),
			'regionNames'   => (object) $regionNames,
		);
	}

	/**
	 * Who sells where: the partners, their territories and the overlaps. What was ordered there is
	 * a separate read (getFigures()), because it depends on the period looked at.
	 *
	 * @return array currency, partners (id => name, status, statusLabel, manager, place, url, territories),
	 *               countries (code => name, partners[], regions (code => partner ids)),
	 *               regionNames (country => code => name, where assigned), overlaps[]
	 */
	public static function getMapData() {

		$db = KenedoPlatform::getDb();
		$statusLabels = ConfigboxCommerceEnums::companyStatus();

		$db->setQuery("SELECT sp.`id`, sp.`company_name`, sp.`partner_code`, sp.`status`, sp.`city`, sp.`country_code`, m.`display_name` AS `manager_name`
			FROM `#__cbx_company` AS sp
			LEFT JOIN `#__cbx_regional_sales_manager` AS m ON m.`id` = sp.`regional_sales_manager_id`
			WHERE sp.`status` != 'rejected' AND sp.`company_type` = 'sales_partner' AND ".ConfigboxCommerce2ManagerScope::getPartnerCondition('sp.`id`')."
			ORDER BY sp.`company_name`");

		$partners = array();

		foreach ((array) $db->loadObjectList() as $row) {

			$id = (int) $row->id;

			$partners[$id] = array(
				'name'        => (string) $row->company_name,
				'code'        => trim((string) $row->partner_code),
				'status'      => (string) $row->status,
				'statusLabel' => isset($statusLabels[$row->status]) ? $statusLabels[$row->status] : (string) $row->status,
				'manager'     => (string) $row->manager_name,
				'place'       => trim(implode(', ', array_filter(array(trim((string) $row->city), trim((string) $row->country_code))))),
				'url'         => KLink::getRoute('index.php?option=com_configbox&controller=companies&task=edit&id='.$id, false),
				'territories' => 0,
			);
		}

		$names = self::getCountries();
		$countries = array();
		$regionNames = array();

		foreach (self::getAllAssignments() as $assignment) {

			$partnerId = (int) $assignment->sales_partner_id;
			$countryCode = $assignment->country_code;

			if (!isset($partners[$partnerId])) {
				continue;
			}

			$partners[$partnerId]['territories']++;

			if (!isset($countries[$countryCode])) {
				$countries[$countryCode] = array(
					// A country the store does not keep (Serbia, Kosovo, Jersey): the map has a name with its outline.
					'name' => isset($names[$countryCode]) ? $names[$countryCode] : '',
					'partners' => array(), 'regions' => array(),
				);
			}

			if ($assignment->region_code === '') {
				$countries[$countryCode]['partners'][] = $partnerId;
			}
			else {
				$countries[$countryCode]['regions'][$assignment->region_code][] = $partnerId;
				$regions = self::getRegions($countryCode);
				$regionNames[$countryCode][$assignment->region_code] = isset($regions[$assignment->region_code]) ? $regions[$assignment->region_code] : $assignment->region_code;
			}
		}

		return array(
			'currency'    => (string) ConfigboxCurrencyHelper::getBaseCurrency()->code,
			'partners'    => $partners,
			'countries'   => $countries,
			'regionNames' => $regionNames,
			'overlaps'    => self::getOverlaps(),
		);
	}

	/** Forget what this request has read. */
	public static function flushCache() {
		self::$countries = null;
		self::$regions = array();
	}

}
