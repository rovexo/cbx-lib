<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxPartnerLocator — the storefront's dealer locator: a page where visitors find the store's
 * sales partners near them, see them on a map, and send one a message.
 *
 * WHO IS LISTED: companies of the sales partner type that are active (`approved`, not suspended) and
 * marked "Show on the dealer locator" (`locator_listed`, on by default). Nothing else about them leaves
 * the server: the page gets a public projection (getPublicPartners()) - name, address, phone,
 * website, logo, coordinates - and never an e-mail address, an employee, a price or a figure.
 *
 * SWITCHED OFF BY DEFAULT (`partner_locator_enabled`). While it is off - or while sales partners are off,
 * or not in the licence - the page and every task of it answer 404, whatever address they are reached
 * by (a menu item, the SEF word, or a plain index.php?option=com_configbox&view=partnerlocator).
 *
 * THE MAP: the store's own (an SVG world map drawn from the outlines the back office's territory map
 * uses, assets/geo) or Google Maps with the store's key (`partner_locator_map`, `partner_locator_google_key`).
 *
 * WHERE THINGS ARE: ConfigboxGeocoder, with the service the store chose (`partner_locator_geocoder`).
 * A partner's coordinates are looked up when its address is saved (refreshCoordinates()), on the
 * page for the few that have none yet (a small budget per request), and by the CLI command
 * configbox:locator:geocode. Coordinates entered by hand are kept.
 *
 * THE CONTACT FORM (`partner_locator_contact`): goes to every employee of the partner whose account is
 * not suspended, each by their own e-mail; with none, to the company's own address. The visitor's
 * address is in the text (never the sender) so the partner answers by replying to it.
 *
 * The settings live in the Commerce settings store under `partner_*` keys, so they rest while sales
 * partners are switched off (ConfigboxCommerce2SettingsFields::isDormantPartnerSetting()).
 *
 * @see docs/admin-guide/commerce/set-up-the-dealer-locator.md
 */
class ConfigboxPartnerLocator {

	const MAP_OWN = 'own';
	const MAP_GOOGLE = 'google';

	/** The view and controller name */
	const VIEW = 'partnerlocator';

	/** The page's word in SEF addresses when no menu item points at it (router.php reads it back) */
	const PATH_WORD = 'dealer-locator';

	/** How many partners without coordinates one page view may look up (the services are slow, the cache is not) */
	const LOOKUP_BUDGET = 2;

	/** The contact form's trap: a field hidden from people. Filled in = a bot; it is told "sent" and nothing goes. */
	const HONEYPOT = 'company_website';

	/** Message length limits of the contact form */
	const MESSAGE_MIN = 10;
	const MESSAGE_MAX = 5000;

	// ============================================================================================
	// Settings
	// ============================================================================================

	/**
	 * @return bool The store's own switch (Settings > Sales partners > Dealer locator)
	 */
	public static function isSwitchedOn() {
		return (string) ConfigboxCommerce2Settings::get('partner_locator_enabled', '0') === '1';
	}

	/**
	 * @return bool Whether the page exists: sales partners on and licensed, and the locator switched on
	 */
	public static function isEnabled() {
		return ConfigboxCommerce2Partner::isEnabled() && self::isSwitchedOn();
	}

	/**
	 * @return string[] map => label
	 */
	public static function getMapChoices() {
		return array(
			self::MAP_OWN => KText::_('LOCATOR_MAP_OWN', 'Built-in map (no key needed)'),
			self::MAP_GOOGLE => KText::_('LOCATOR_MAP_GOOGLE', 'Google Maps (needs a Google Maps API key)'),
		);
	}

	/**
	 * @return string The map the store chose. Google only with a key - without one the built-in map shows.
	 */
	public static function getMapProvider() {
		$chosen = (string) ConfigboxCommerce2Settings::get('partner_locator_map', self::MAP_OWN);
		return ($chosen === self::MAP_GOOGLE && self::getGoogleKey() !== '') ? self::MAP_GOOGLE : self::MAP_OWN;
	}

	/**
	 * @return string The Google Maps API key ('' for none). It reaches the browser - Google keys for
	 *                Maps JavaScript are public by design and are protected by restricting them to the site.
	 */
	public static function getGoogleKey() {
		return trim((string) ConfigboxCommerce2Settings::get('partner_locator_google_key', ''));
	}

	/**
	 * @return string ConfigboxGeocoder::SERVICE_* - Google only with a key
	 */
	public static function getGeocoder() {
		$chosen = (string) ConfigboxCommerce2Settings::get('partner_locator_geocoder', ConfigboxGeocoder::SERVICE_OSM);
		if (!array_key_exists($chosen, ConfigboxGeocoder::getServices())) {
			$chosen = ConfigboxGeocoder::SERVICE_OSM;
		}
		if ($chosen === ConfigboxGeocoder::SERVICE_GOOGLE && self::getGoogleKey() === '') {
			return ConfigboxGeocoder::SERVICE_OSM;
		}
		return $chosen;
	}

	/**
	 * @return bool Whether visitors may send a partner a message from the locator
	 */
	public static function contactEnabled() {
		return (string) ConfigboxCommerce2Settings::get('partner_locator_contact', '1') !== '0';
	}

	/**
	 * Makes the menu follow the switch: on, the items ConfigBox made for the page are shown again and a
	 * language still without one gets one (ConfigboxSetupMenu); off, they are hidden, so the menu has
	 * no entry leading to a 404. Items an admin made by hand are left alone. Never fails the caller -
	 * a menu that cannot take an item is logged, and the dashboard's checklist names what is missing.
	 *
	 * @return int Items created or shown again
	 */
	public static function syncMenuItems() {

		if (!ConfigboxSetupMenu::isAvailable()) {
			return 0;
		}

		$page = array('key' => 'dealer_locator', 'link' => self::getLink(), 'hostPage' => '', 'access' => 'all');

		try {
			if (!self::isEnabled()) {
				KenedoPlatform::p()->setStorefrontMenuItemsVisible($page, false);
				return 0;
			}

			$changed = KenedoPlatform::p()->setStorefrontMenuItemsVisible($page, true);
			$made = ConfigboxSetupMenu::createMissing(array('dealer_locator'));

			return $changed + (int) $made['created'];
		}
		catch (Exception $e) {
			KLog::log('Dealer locator menu items not updated: '.$e->getMessage(), 'warning');
			return 0;
		}
	}

	/**
	 * @return string The page's address, before routing
	 */
	public static function getLink() {
		return 'index.php?option=com_configbox&view='.self::VIEW;
	}

	/**
	 * The note above the "Dealer locator" fields of a company: whether the page is on, and where to change that.
	 *
	 * @return string HTML
	 */
	public static function getCompanyGroupNote() {

		if (KenedoPlatform::p()->isAdminArea() == false) {
			return '';
		}

		$settings = '';
		if (class_exists('ConfigboxBackOfficePermissions') && ConfigboxBackOfficePermissions::canEditSettings()) {
			$settings = ' <a class="ajax-target-link" href="'.hsc(ConfigboxCommerce2SettingsFields::getSettingsLink('sales_partners_start')).'">'.hsc(KText::_('LOCATOR_COMPANY_NOTE_SETTINGS', 'Dealer locator settings')).'</a>';
		}

		if (self::isSwitchedOn() == false) {
			return hsc(KText::_('LOCATOR_COMPANY_NOTE_OFF', 'The dealer locator is switched off - nothing of this shows in your shop until you switch it on in the settings, under Sales partners.')).$settings;
		}

		return hsc(KText::_('LOCATOR_COMPANY_NOTE_ON', 'How this sales partner shows on the dealer locator page of your shop: its address, phone and website from above, its logo, and a pin where it is.')).$settings;
	}

	// ============================================================================================
	// The partners, as visitors see them
	// ============================================================================================

	/**
	 * The rows of the listed partners.
	 *
	 * @param int $partnerId 0: all
	 * @return object[]
	 */
	protected static function loadListed($partnerId = 0) {

		$params = array(
			'type' => ConfigboxCommerce2Company::TYPE_SALES_PARTNER,
			'status' => ConfigboxCommerce2Partner::STATUS_APPROVED,
		);
		if ($partnerId) {
			$params['id'] = (int) $partnerId;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_company`
			WHERE `company_type` = :type AND `status` = :status AND `locator_listed` = 1".($partnerId ? " AND `id` = :id" : "")."
			ORDER BY `company_name`, `id`", $params);

		return (array) $db->loadObjectList();
	}

	/**
	 * Whether a partner is on the locator right now (listed, active, and the locator on).
	 *
	 * @param int $partnerId
	 * @return bool
	 */
	public static function isListed($partnerId) {
		return self::isEnabled() && (int) $partnerId > 0 && count(self::loadListed((int) $partnerId)) === 1;
	}

	/**
	 * What the page gets about each listed partner. Nothing that is not on a business card.
	 *
	 * @param bool $lookUpMissing Look up coordinates of a few partners that have none (the page does)
	 * @return array[] id, name, street, postal, city, region, country, countryName, phone, phoneHref,
	 *                 website, websiteLabel, logo, lat, lng, serves (country codes), canContact
	 */
	public static function getPublicPartners($lookUpMissing = false) {

		$rows = self::loadListed();

		if ($lookUpMissing && self::getGeocoder() !== ConfigboxGeocoder::SERVICE_NONE) {
			$budget = self::LOOKUP_BUDGET;
			foreach ($rows as $row) {
				if ($budget > 0 && ($row->latitude === null || $row->longitude === null) && (string) $row->geo_source !== 'manual' && self::addressOf($row)) {
					$budget--;
					self::refreshCoordinates((int) $row->id);
				}
			}
			$rows = self::loadListed();
		}

		$countries = ConfigboxCommerce2Territory::getCountries();
		$serves = self::getServedCountries();
		$contact = self::contactEnabled();
		$reachable = $contact ? self::getReachablePartnerIds(array_map(function($row) { return (int) $row->id; }, $rows)) : array();

		$partners = array();

		foreach ($rows as $row) {

			$country = strtoupper((string) $row->country_code);
			$website = self::normalizeWebsite((string) $row->website);
			$phone = trim((string) $row->company_phone);

			$partners[] = array(
				'id' => (int) $row->id,
				'name' => (string) $row->company_name,
				'street' => trim(implode(', ', array_filter(array(trim((string) $row->address_line1), trim((string) $row->address_line2))))),
				'postal' => trim((string) $row->postal_code),
				'city' => trim((string) $row->city),
				'region' => self::getRegionName($row),
				'country' => $country,
				'countryName' => isset($countries[$country]) ? $countries[$country] : $country,
				'phone' => $phone,
				'phoneHref' => ($phone !== '') ? 'tel:'.preg_replace('/[^0-9+]/', '', $phone) : '',
				'website' => $website,
				'websiteLabel' => ($website !== '') ? preg_replace('#^https?://(www\.)?#i', '', rtrim($website, '/')) : '',
				'logo' => self::getLogoUrl($row),
				'lat' => ($row->latitude !== null && $row->longitude !== null) ? (float) $row->latitude : null,
				'lng' => ($row->latitude !== null && $row->longitude !== null) ? (float) $row->longitude : null,
				'serves' => isset($serves[(int) $row->id]) ? $serves[(int) $row->id] : array(),
				'canContact' => $contact && in_array((int) $row->id, $reachable, true),
			);
		}

		return $partners;
	}

	/**
	 * @param object $row
	 * @return string
	 */
	protected static function getRegionName($row) {

		if (empty($row->state_id)) {
			return '';
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `name` FROM `#__configbox_states` WHERE `id` = :id", array('id' => (int) $row->state_id));

		return (string) $db->loadResult();
	}

	/**
	 * The countries each partner sells in, while the store works with territories (a whole country or
	 * part of it - the locator says "sells in <country>").
	 *
	 * @return array partner id => string[] country codes
	 */
	protected static function getServedCountries() {

		if (ConfigboxCommerce2Territory::isEnabled() == false) {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT DISTINCT `sales_partner_id`, `country_code` FROM `#__cbx_sales_partner_territory` ORDER BY `country_code`");

		$served = array();
		foreach ((array) $db->loadObjectList() as $row) {
			$served[(int) $row->sales_partner_id][] = strtoupper((string) $row->country_code);
		}

		return $served;
	}

	/**
	 * @param string $website as entered
	 * @return string an http(s) address, or '' when it is none
	 */
	public static function normalizeWebsite($website) {

		$website = trim($website);

		if ($website === '') {
			return '';
		}

		if (!preg_match('#^https?://#i', $website)) {
			$website = 'https://'.$website;
		}

		return (filter_var($website, FILTER_VALIDATE_URL) !== false) ? $website : '';
	}

	/**
	 * The logo as the locator shows it: the resized copy (KenedoPropertyImage mutation `locator`), or
	 * the original while there is none (an upload from before the resize, or one that could not be resized).
	 *
	 * @param object $row
	 * @return string URL, '' without a logo
	 */
	public static function getLogoUrl($row) {

		$file = trim((string) $row->logo);

		if ($file === '' || strpos($file, '/') !== false || strpos($file, '..') !== false) {
			return '';
		}

		$dir = KenedoPlatform::p()->getDirDataStore().'/public/partner_logos';
		$url = KenedoPlatform::p()->getUrlDataStore().'/public/partner_logos';

		// <id>-<serial>.<ext> -> <id>-locator-<serial>.webp (KenedoPropertyImage::getMutationFileNames()).
		$base = preg_replace('#\.[^.]*$#', '', $file);
		$parts = explode('-', $base);
		$serial = (count($parts) > 1) ? array_pop($parts) : '';
		$resized = implode('-', $parts).'-locator'.($serial !== '' ? '-'.$serial : '').'.webp';

		if (is_file($dir.'/'.$resized)) {
			return $url.'/'.rawurlencode($resized);
		}

		return is_file($dir.'/'.$file) ? $url.'/'.rawurlencode($file) : '';
	}

	/**
	 * Gives a company a logo from a file on the server - the sample data's, a CLI import's - named and
	 * resized exactly as an upload through the company form is (the `logo` image property: the
	 * original as <id>-<serial>.<ext>, the locator's copy as <id>-locator-<serial>.webp, fitted into
	 * 480 x 240 and never enlarged). The files of a previous logo are removed.
	 *
	 * @param int $companyId
	 * @param string $sourcePath A PNG, JPG, WebP or GIF
	 * @return string The stored file name
	 * @throws Exception when the file is no picture or cannot be written
	 */
	public static function storeLogo($companyId, $sourcePath) {

		$extension = strtolower(pathinfo($sourcePath, PATHINFO_EXTENSION));

		if (!in_array($extension, array('png', 'jpg', 'jpeg', 'webp', 'gif'), true) || !is_file($sourcePath)) {
			throw new Exception('A logo has to be a PNG, JPG, WebP or GIF file: '.$sourcePath);
		}

		$dir = KenedoPlatform::p()->getDirDataStore().'/public/partner_logos';

		if (!is_dir($dir) && !mkdir($dir, 0777, true)) {
			throw new Exception('The folder for logos could not be created: '.$dir);
		}

		foreach ((array) glob($dir.'/'.(int) $companyId.'-*') as $old) {
			@unlink($old);
		}

		$serial = str_pad((string) rand(1, 1000), 4, '0', STR_PAD_LEFT);
		$original = (int) $companyId.'-'.$serial.'.'.$extension;
		$resized = (int) $companyId.'-locator-'.$serial.'.webp';

		if (!copy($sourcePath, $dir.'/'.$original)) {
			throw new Exception('The logo could not be copied to '.$dir);
		}

		$driver = (extension_loaded('imagick') && class_exists('Imagick')) ? new Intervention\Image\Drivers\Imagick\Driver() : new Intervention\Image\Drivers\Gd\Driver();
		$manager = new Intervention\Image\ImageManager($driver);
		$image = $manager->read($dir.'/'.$original);
		$image->scaleDown(480, 240);
		$image->toWebp(88)->save($dir.'/'.$resized);

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_company` SET `logo` = :logo WHERE `id` = :id", array('logo' => $original, 'id' => (int) $companyId));
		$db->query();

		return $original;
	}

	// ============================================================================================
	// Coordinates
	// ============================================================================================

	/**
	 * The parts of a company's address the geocoder is asked about; null when there is too little.
	 *
	 * @param object $row
	 * @return array|null
	 */
	public static function addressOf($row) {

		$address = array(
			'street' => trim((string) $row->address_line1),
			'postal' => trim((string) $row->postal_code),
			'city' => trim((string) $row->city),
			'region' => self::getRegionName($row),
			'country' => strtoupper(trim((string) $row->country_code)),
		);

		if ($address['postal'] === '' && $address['city'] === '') {
			return null;
		}

		return $address;
	}

	/**
	 * Before a company is stored: what the form says about the coordinates.
	 *   - a pair entered or changed by hand: kept as it is (`manual`), the address no longer moves it
	 *   - both emptied: forgotten, so they are looked up again from the address
	 *   - unchanged: as before (the form does not carry how they came about)
	 *
	 * @param object $data The record being stored
	 * @param object|null $oldRow The stored row, null for a new company
	 */
	public static function prepareCoordinates($data, $oldRow) {

		$data->geo_source = $oldRow ? $oldRow->geo_source : null;
		$data->geo_hash = $oldRow ? $oldRow->geo_hash : null;

		if (!property_exists($data, 'latitude') && !property_exists($data, 'longitude')) {
			return;
		}

		$lat = isset($data->latitude) && trim((string) $data->latitude) !== '' ? round((float) $data->latitude, 6) : null;
		$lng = isset($data->longitude) && trim((string) $data->longitude) !== '' ? round((float) $data->longitude, 6) : null;

		if ($lat === null || $lng === null) {
			$data->latitude = null;
			$data->longitude = null;
			$data->geo_source = null;
			$data->geo_hash = null;
			return;
		}

		$oldLat = ($oldRow && $oldRow->latitude !== null) ? round((float) $oldRow->latitude, 6) : null;
		$oldLng = ($oldRow && $oldRow->longitude !== null) ? round((float) $oldRow->longitude, 6) : null;

		if ($oldLat === null || $oldLng === null || abs($lat - $oldLat) > 0.0000005 || abs($lng - $oldLng) > 0.0000005) {
			$data->geo_source = 'manual';
			$data->geo_hash = null;
		}
	}

	/**
	 * Looks a sales partner's coordinates up from its address when they are missing or the address
	 * changed since - unless they were entered by hand, the locator is off, or the store chose no service.
	 * Never throws.
	 *
	 * @param int $companyId
	 * @param bool $force Look up even when the address did not change (CLI --force); never over a hand-set pair
	 * @return string updated | unchanged | manual | not-found | skipped
	 */
	public static function refreshCoordinates($companyId, $force = false) {

		try {

			if (self::isSwitchedOn() == false || self::getGeocoder() === ConfigboxGeocoder::SERVICE_NONE) {
				return 'skipped';
			}

			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT * FROM `#__cbx_company` WHERE `id` = :id", array('id' => (int) $companyId));
			$row = $db->loadObject();

			if (!$row || (string) $row->company_type !== ConfigboxCommerce2Company::TYPE_SALES_PARTNER) {
				return 'skipped';
			}

			if ((string) $row->geo_source === 'manual') {
				return 'manual';
			}

			$address = self::addressOf($row);

			if (!$address) {
				return 'skipped';
			}

			$hash = sha1(mb_strtolower(implode('|', $address)));

			if (!$force && $row->latitude !== null && $row->longitude !== null && (string) $row->geo_hash === $hash) {
				return 'unchanged';
			}

			$place = ConfigboxGeocoder::geocode($address);

			if (!$place) {
				return 'not-found';
			}

			$db->setPreparedQuery("UPDATE `#__cbx_company` SET `latitude` = :lat, `longitude` = :lng, `geo_source` = :source, `geo_hash` = :hash WHERE `id` = :id AND (`geo_source` IS NULL OR `geo_source` != 'manual')", array(
				'lat' => $place['lat'], 'lng' => $place['lng'], 'source' => $place['service'], 'hash' => $hash, 'id' => (int) $row->id,
			));
			$db->query();

			return 'updated';
		}
		catch (Throwable $e) {
			KLog::log('Looking up the coordinates of company '.(int) $companyId.' failed: '.$e->getMessage(), 'warning');
			return 'not-found';
		}
	}

	/**
	 * Looks up the coordinates of every sales partner that needs them (configbox:locator:geocode): one
	 * after the other, a second apart for OpenStreetMap's usage policy. Ends by removing expired answers
	 * from the lookup cache.
	 *
	 * @param bool $force Look up again also where the address did not change (never over a hand-set pair)
	 * @param callable|null $onPartner function(object $row, string $outcome) after each partner
	 * @return int[] outcome => count (updated, unchanged, manual, not-found, skipped)
	 */
	public static function refreshAllCoordinates($force = false, $onPartner = null) {

		$counts = array('updated' => 0, 'unchanged' => 0, 'manual' => 0, 'not-found' => 0, 'skipped' => 0);

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id`, `company_name` FROM `#__cbx_company` WHERE `company_type` = :type ORDER BY `company_name`", array('type' => ConfigboxCommerce2Company::TYPE_SALES_PARTNER));
		$rows = $db->loadObjectList();

		$service = self::getGeocoder();
		$lookups = count(ConfigboxGeocoder::$requests);

		foreach ($rows as $row) {

			$outcome = self::refreshCoordinates((int) $row->id, $force);
			$counts[$outcome]++;

			if ($onPartner) {
				call_user_func($onPartner, $row, $outcome);
			}

			// A request went out: OpenStreetMap allows one a second.
			if ($service === ConfigboxGeocoder::SERVICE_OSM && count(ConfigboxGeocoder::$requests) > $lookups) {
				$lookups = count(ConfigboxGeocoder::$requests);
				usleep(1100000);
			}
		}

		ConfigboxGeocoder::prune();

		return $counts;
	}

	/**
	 * Finds the sales partners nearest to a place - the same search the locator page runs, for callers
	 * without a browser: the storefront's AI advisor and the storefront MCP server (find_dealers).
	 *
	 * The place is a postal code and/or a city in a country, or coordinates. Partners with a pin are
	 * ranked by distance; without a usable place (or with a place nobody could find) the partners in
	 * that country and those who serve it come first. Each result is getPublicPartner()'s record plus
	 * distanceKm (null when unknown) and inCountry (lies in or serves the country searched).
	 *
	 * @param array $where country (ISO 2), postal, city, lat, lng - any of them
	 * @param int $limit 1-20
	 * @return array origin (what the place was resolved to, or null), partners (ranked), total (listed partners)
	 */
	public static function findNearest(array $where, $limit = 5) {

		$limit = max(1, min(20, (int) $limit));
		$country = strtoupper(preg_replace('/[^A-Za-z]/', '', isset($where['country']) ? (string) $where['country'] : ''));
		$country = (strlen($country) === 2) ? $country : '';
		$postal = isset($where['postal']) ? trim((string) $where['postal']) : '';
		$city = isset($where['city']) ? mb_substr(trim((string) $where['city']), 0, 100) : '';

		$origin = null;

		if (isset($where['lat'], $where['lng']) && is_numeric($where['lat']) && is_numeric($where['lng']) && ConfigboxGeocoder::isValidPoint((float) $where['lat'], (float) $where['lng'])) {
			$origin = array('lat' => (float) $where['lat'], 'lng' => (float) $where['lng'], 'countryCode' => $country, 'postalCode' => '', 'place' => '');
		}
		elseif ($postal !== '' || $city !== '') {
			$origin = ConfigboxGeocoder::geocode(array('postal' => $postal, 'city' => $city, 'country' => $country));
		}

		if ($origin && $country === '' && !empty($origin['countryCode'])) {
			$country = strtoupper((string) $origin['countryCode']);
		}

		$partners = self::getPublicPartners(false);

		foreach ($partners as &$partner) {
			$partner['distanceKm'] = ($origin && $partner['lat'] !== null) ? round(ConfigboxGeocoder::distanceKm($origin['lat'], $origin['lng'], $partner['lat'], $partner['lng']), 1) : null;
			$partner['inCountry'] = ($country !== '') && ($partner['country'] === $country || in_array($country, $partner['serves'], true));
		}
		unset($partner);

		usort($partners, function($a, $b) {
			// With a place: nearest first, partners without a pin last. Without: the country's first.
			if ($a['distanceKm'] !== null || $b['distanceKm'] !== null) {
				if ($a['distanceKm'] === null) {
					return 1;
				}
				if ($b['distanceKm'] === null) {
					return -1;
				}
				return $a['distanceKm'] <=> $b['distanceKm'];
			}
			if ($a['inCountry'] !== $b['inCountry']) {
				return $a['inCountry'] ? -1 : 1;
			}
			return strcasecmp($a['name'], $b['name']);
		});

		return array(
			'origin' => $origin ? array('lat' => $origin['lat'], 'lng' => $origin['lng'], 'country' => $country, 'postalCode' => (string) $origin['postalCode'], 'place' => (string) $origin['place']) : null,
			'partners' => array_slice($partners, 0, $limit),
			'total' => count($partners),
		);
	}

	/**
	 * One listed partner as the public sees it (getPublicPartners' record), plus the address of its page
	 * on the locator (pageUrl - opens its details, where the contact form is).
	 *
	 * @param int $partnerId
	 * @return array|null null when it is not listed (or the locator is off)
	 */
	public static function getPublicPartner($partnerId) {

		if (!self::isEnabled()) {
			return null;
		}

		foreach (self::getPublicPartners(false) as $partner) {
			if ($partner['id'] === (int) $partnerId) {
				$partner['pageUrl'] = self::getPartnerPageUrl($partner['id']);
				return $partner;
			}
		}

		return null;
	}

	/**
	 * @param int $partnerId
	 * @return string The locator page with that partner's details open (absolute)
	 */
	public static function getPartnerPageUrl($partnerId) {
		return ConfigboxStorefrontCatalogHelper::absoluteUrl(KLink::getRoute(self::getLink(), false)).'#dealer-'.(int) $partnerId;
	}

	/**
	 * Where a visitor's search points to: a postal code in a country, or a country alone.
	 *
	 * @param string $countryCode
	 * @param string $postalCode
	 * @return array|null lat, lng, countryCode, postalCode, place
	 */
	public static function locate($countryCode, $postalCode) {

		$countryCode = strtoupper(preg_replace('/[^A-Za-z]/', '', (string) $countryCode));
		$postalCode = mb_substr(trim(preg_replace('/[^\p{L}\p{N} -]/u', '', (string) $postalCode)), 0, 16);

		if (strlen($countryCode) !== 2) {
			$countryCode = '';
		}

		if ($postalCode === '' && $countryCode === '') {
			return null;
		}

		if ($postalCode === '') {
			// A country alone: its middle, so the nearest partners come first.
			return ConfigboxGeocoder::geocode(array('country' => $countryCode));
		}

		return ConfigboxGeocoder::geocode(array('postal' => $postalCode, 'country' => $countryCode));
	}

	// ============================================================================================
	// The contact form
	// ============================================================================================

	/**
	 * Of these partners, those a message can reach (an active employee with an address, or the company's own).
	 *
	 * @param int[] $partnerIds
	 * @return int[]
	 */
	protected static function getReachablePartnerIds(array $partnerIds) {

		$reachable = array();

		foreach ($partnerIds as $partnerId) {
			if (self::getRecipients($partnerId)) {
				$reachable[] = (int) $partnerId;
			}
		}

		return $reachable;
	}

	/**
	 * Who gets a visitor's message: every employee of the partner whose account is not suspended and
	 * has an e-mail address. A partner without any such employee: its own company address. Without
	 * that either: nobody (the page then offers no form for it).
	 *
	 * @param int $partnerId
	 * @return string[] addresses, each once
	 */
	public static function getRecipients($partnerId) {

		$addresses = array();

		foreach (ConfigboxCommerce2PartnerTeam::getColleagues((int) $partnerId) as $colleague) {
			$email = trim((string) $colleague->email);
			if (empty($colleague->suspended_at) && $email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
				$addresses[strtolower($email)] = $email;
			}
		}

		if (!$addresses) {
			$partner = ConfigboxCommerce2Partner::getPartner((int) $partnerId);
			$email = $partner ? trim((string) $partner->company_email) : '';
			if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
				$addresses[strtolower($email)] = $email;
			}
		}

		return array_values($addresses);
	}

	/**
	 * Checks a visitor's message and sends it to the partner.
	 *
	 * @param int $partnerId
	 * @param array $input name, email, phone, postal, message
	 * @param string $via page (the locator's form), assistant (the shop's AI advisor) or agent (a customer's
	 *                    AI agent over the storefront MCP server) - the partner's e-mail says which
	 * @return string[] The addresses it went to
	 * @throws KenedoValidationException with messages by field (name, email, message) when something is missing or wrong,
	 *                                   or without a field when the partner cannot be written to
	 */
	public static function sendMessage($partnerId, array $input, $via = 'page') {

		$values = array();
		foreach (array('name' => 200, 'email' => 254, 'phone' => 64, 'postal' => 32, 'message' => self::MESSAGE_MAX) as $field => $max) {
			$value = str_replace("\r\n", "\n", (string) ($input[$field] ?? ''));
			// No line breaks where a line is meant (the subject is made of the name).
			$value = ($field === 'message') ? trim($value) : trim(preg_replace('/\s+/u', ' ', $value));
			$values[$field] = mb_substr($value, 0, $max);
		}
		$values['phone'] = ConfigboxPhoneHelper::normalize($values['phone']);

		$issues = array();

		if ($values['name'] === '') {
			$issues['name'] = KText::_('LOCATOR_CONTACT_NAME_MISSING', 'Enter your name.');
		}
		if ($values['email'] === '' || filter_var($values['email'], FILTER_VALIDATE_EMAIL) === false) {
			$issues['email'] = KText::_('LOCATOR_CONTACT_EMAIL_INVALID', 'Enter a valid email address, so the sales partner can answer you.');
		}
		if (mb_strlen($values['message']) < self::MESSAGE_MIN) {
			$issues['message'] = KText::_('LOCATOR_CONTACT_MESSAGE_SHORT', 'Write a few words about what you are looking for.');
		}

		if ($issues) {
			$list = array();
			foreach ($issues as $field => $message) {
				$list[] = array('field' => $field, 'label' => '', 'message' => $message);
			}
			throw new KenedoValidationException(KText::_('LOCATOR_CONTACT_CHECK_FIELDS', 'Check the marked fields.'), $list);
		}

		if (self::contactEnabled() == false || self::isListed($partnerId) == false) {
			throw new KenedoValidationException(KText::_('LOCATOR_CONTACT_NOT_POSSIBLE', 'This sales partner cannot be contacted here. Please use its phone number or website.'));
		}

		$recipients = self::getRecipients($partnerId);
		$partner = ConfigboxCommerce2Partner::getPartner((int) $partnerId);

		if (!$recipients || !$partner) {
			throw new KenedoValidationException(KText::_('LOCATOR_CONTACT_NOT_POSSIBLE', 'This sales partner cannot be contacted here. Please use its phone number or website.'));
		}

		$shop = ConfigboxStoreHelper::getStoreRecord();
		$shopName = ($shop && !empty($shop->shopname)) ? (string) $shop->shopname : KenedoPlatform::p()->getMailerFromName();

		$subject = sprintf(KText::_('LOCATOR_CONTACT_MAIL_SUBJECT', 'Enquiry from %s via the dealer locator'), $values['name']);

		$lines = array();
		$lines[] = sprintf(KText::_('LOCATOR_CONTACT_MAIL_INTRO', 'A visitor of %1$s found %2$s on the dealer locator and sent you this message. Please answer them directly at the e-mail address below - replying to this e-mail does not reach them.'), $shopName, (string) $partner->company_name);
		if ($via === 'assistant') {
			$lines[] = KText::_('LOCATOR_CONTACT_MAIL_VIA_ASSISTANT', 'The visitor sent this message through the shop\'s AI assistant.');
		}
		elseif ($via === 'agent') {
			$lines[] = KText::_('LOCATOR_CONTACT_MAIL_VIA_AGENT', 'An AI agent acting for a customer of the shop passed this message on.');
		}
		$lines[] = '';
		$lines[] = KText::_('LOCATOR_CONTACT_LABEL_NAME', 'Name').': '.$values['name'];
		$lines[] = KText::_('LOCATOR_CONTACT_LABEL_EMAIL', 'E-mail').': '.$values['email'];
		if ($values['phone'] !== '') {
			$lines[] = KText::_('LOCATOR_CONTACT_LABEL_PHONE', 'Phone').': '.$values['phone'];
		}
		if ($values['postal'] !== '') {
			$lines[] = KText::_('LOCATOR_CONTACT_LABEL_POSTAL', 'Postal code').': '.$values['postal'];
		}
		$lines[] = '';
		$lines[] = KText::_('LOCATOR_CONTACT_LABEL_MESSAGE', 'Message').':';
		$lines[] = $values['message'];

		$body = implode("\n", $lines);

		$fromEmail = ($shop && !empty($shop->shopemailsales)) ? $shop->shopemailsales : KenedoPlatform::p()->getMailerFromEmail();
		$fromName = $shopName;

		if (empty($fromEmail)) {
			KLog::log('This site has no sender address configured - a dealer locator message to sales partner '.(int) $partnerId.' was not sent.', 'error');
			throw new KenedoValidationException(KText::_('LOCATOR_CONTACT_SEND_FAILED', 'Your message could not be sent. Please try again later, or call the sales partner.'));
		}

		$html = ConfigboxMailHelper::frameText($body);
		$sentTo = array();

		foreach ($recipients as $recipient) {
			if (KenedoPlatform::p()->sendEmail($fromEmail, $fromName, $recipient, $subject, $html, true)) {
				$sentTo[] = $recipient;
			}
			else {
				KLog::log('The mailer did not accept a dealer locator message to '.$recipient.' (sales partner '.(int) $partnerId.').', 'error');
			}
		}

		if (!$sentTo) {
			throw new KenedoValidationException(KText::_('LOCATOR_CONTACT_SEND_FAILED', 'Your message could not be sent. Please try again later, or call the sales partner.'));
		}

		KLog::log('Dealer locator: a visitor\'s message went to sales partner '.(int) $partnerId.' ('.count($sentTo).' recipient(s)).', 'info');

		return $sentTo;
	}

}
