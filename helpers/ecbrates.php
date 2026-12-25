<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxEcbRates - euro exchange rates of the European Central Bank, kept in #__cbx_exchange_rate.
 *
 * The One-Stop Shop return is made in euro. A document in another currency is converted at the rate the ECB published
 * for the LAST DAY OF THE PERIOD (the quarter), or - where it published none that day - for the next day it did
 * (Art. 369h(2) Directive 2006/112/EC; rateForPeriodEnd()). The EUR 10,000 threshold counts every sale at the rate of
 * its own day (rateOn()).
 *
 * Rates are fetched from the ECB's reference rate feed (fetch(); the 90-day file, or the full history for older
 * quarters) and stored; a store enters a missing one by hand under Settings - Exchange rates (source 'manual', which a
 * fetched rate never replaces). A rate is "units of the currency per 1 EUR", as the ECB publishes it.
 *
 * Endpoint: env CBX_ECB_RATES_URL, else system var `ecb_rates_url`, else the ECB's own feed.
 */
class ConfigboxEcbRates {

	const FEED_90_DAYS = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-hist-90d.xml';
	const FEED_HISTORY = 'https://www.ecb.europa.eu/stats/eurofxref/eurofxref-hist.xml';

	/** @var array memo */
	protected static $memo = array();

	/**
	 * The rate of a currency published on a day, else the last one before it (up to two weeks back).
	 *
	 * @param string $currency ISO 4217
	 * @param string $date     Y-m-d
	 * @return float|null units per EUR; 1.0 for EUR; NULL when none is known
	 */
	public static function rateOn($currency, $date) {
		$currency = strtoupper((string) $currency);
		if ($currency === 'EUR' || $currency === '') {
			return 1.0;
		}
		$date = substr((string) $date, 0, 10);
		$key = 'on|'.$currency.'|'.$date;
		if (!array_key_exists($key, self::$memo)) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `rate` FROM `#__cbx_exchange_rate` WHERE `currency` = :currency AND `rate_date` <= :date AND `rate_date` >= :since
				ORDER BY `rate_date` DESC, (`source` = 'manual') DESC LIMIT 1",
				array('currency' => $currency, 'date' => $date, 'since' => gmdate('Y-m-d', strtotime($date.' 12:00:00 UTC') - 14 * 86400)));
			$rate = $db->loadResult();
			self::$memo[$key] = ($rate !== null && (float) $rate > 0) ? (float) $rate : null;
		}
		return self::$memo[$key];
	}

	/**
	 * The rate a One-Stop Shop return takes for a period: published on its last day, else the next publication.
	 * Fetches from the ECB once when it is not stored yet.
	 *
	 * @param string $currency
	 * @param string $periodEnd Y-m-d, the last day of the quarter
	 * @return object|null {rate, date, source}; for EUR rate 1
	 */
	public static function rateForPeriodEnd($currency, $periodEnd) {

		$currency = strtoupper((string) $currency);
		if ($currency === 'EUR' || $currency === '') {
			return (object) array('rate' => 1.0, 'date' => $periodEnd, 'source' => '');
		}

		$row = self::findOnOrAfter($currency, $periodEnd);
		if (!$row && $periodEnd < gmdate('Y-m-d')) {
			self::fetch($periodEnd < gmdate('Y-m-d', strtotime('-85 days')));
			$row = self::findOnOrAfter($currency, $periodEnd);
		}

		return $row ? (object) array('rate' => (float) $row->rate, 'date' => $row->rate_date, 'source' => $row->source) : null;
	}

	/**
	 * The latest rate of a currency known on a day - what a return that is not final yet converts with while the rate of
	 * its period's last day is not published (ConfigboxTaxReport::ossReport() marks those figures "provisional").
	 * A rate entered by hand wins over a fetched one of the same day.
	 *
	 * @param string $currency ISO 4217
	 * @param string $notAfter Y-m-d, the latest day to take a rate of ('' for today)
	 * @return object|null {rate, date, source}; for EUR rate 1; NULL when no rate of the currency is stored at all
	 */
	public static function latestRate($currency, $notAfter = '') {
		$currency = strtoupper((string) $currency);
		$notAfter = ($notAfter === '') ? gmdate('Y-m-d') : substr((string) $notAfter, 0, 10);
		if ($currency === 'EUR' || $currency === '') {
			return (object) array('rate' => 1.0, 'date' => $notAfter, 'source' => '');
		}
		$key = 'latest|'.$currency.'|'.$notAfter;
		if (!array_key_exists($key, self::$memo)) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `rate`, `rate_date`, `source` FROM `#__cbx_exchange_rate` WHERE `currency` = :currency AND `rate_date` <= :date AND `rate` > 0
				ORDER BY `rate_date` DESC, (`source` = 'manual') DESC LIMIT 1", array('currency' => $currency, 'date' => $notAfter));
			$row = $db->loadObject();
			self::$memo[$key] = $row ? (object) array('rate' => (float) $row->rate, 'date' => $row->rate_date, 'source' => $row->source) : null;
		}
		return self::$memo[$key];
	}

	/**
	 * An amount in euro.
	 *
	 * @param float  $amount
	 * @param string $currency
	 * @param float  $rate units per EUR
	 * @return float
	 */
	public static function toEur($amount, $currency, $rate) {
		if (strtoupper((string) $currency) === 'EUR' || (float) $rate <= 0) {
			return round((float) $amount, 2);
		}
		return round((float) $amount / (float) $rate, 2);
	}

	/**
	 * Stores a rate entered by hand (it wins over a fetched one of the same day).
	 *
	 * @param string $currency
	 * @param string $date
	 * @param float  $rate units per EUR
	 */
	public static function setManual($currency, $date, $rate) {
		self::store(strtoupper((string) $currency), substr((string) $date, 0, 10), (float) $rate, 'manual');
	}

	/**
	 * Reads the ECB's feed and stores the rates it lists. Never throws - a feed that does not answer leaves the stored
	 * rates as they are.
	 *
	 * @param bool $fullHistory the whole history since 1999 (large) instead of the last 90 days
	 * @return int|false the number of rates stored, false when the feed could not be read
	 */
	public static function fetch($fullHistory = false) {

		$url = self::getFeedUrl($fullHistory);
		$xml = self::download($url);

		if ($xml === false || $xml === '') {
			KLog::log('ECB exchange rates could not be read from '.$url, 'warning');
			return false;
		}

		$previous = libxml_use_internal_errors(true);
		$doc = simplexml_load_string($xml);
		libxml_use_internal_errors($previous);

		if (!$doc) {
			KLog::log('ECB exchange rates: the feed at '.$url.' is no XML the shop understands', 'warning');
			return false;
		}

		$count = 0;
		$doc->registerXPathNamespace('e', 'http://www.ecb.int/vocabulary/2002-08-01/eurofxref');
		$days = $doc->xpath('//e:Cube[@time]');

		foreach ((array) $days as $day) {
			$date = (string) $day['time'];
			foreach ($day->children() as $cube) {
				$currency = (string) $cube['currency'];
				$rate = (float) $cube['rate'];
				if ($currency !== '' && $rate > 0) {
					self::store($currency, $date, $rate, 'ecb');
					$count++;
				}
			}
		}

		self::$memo = array();
		return $count;
	}

	/**
	 * @param bool $fullHistory
	 * @return string
	 */
	public static function getFeedUrl($fullHistory = false) {
		$url = getenv('CBX_ECB_RATES_URL');
		if (!$url) {
			$url = (string) ConfigboxSystemVars::getVar('ecb_rates_url');
		}
		if ($url) {
			return $url;
		}
		return $fullHistory ? self::FEED_HISTORY : self::FEED_90_DAYS;
	}

	protected static function findOnOrAfter($currency, $date) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `rate`, `rate_date`, `source` FROM `#__cbx_exchange_rate` WHERE `currency` = :currency AND `rate_date` >= :date AND `rate_date` <= :until
			ORDER BY `rate_date` ASC, (`source` = 'manual') DESC LIMIT 1",
			array('currency' => $currency, 'date' => $date, 'until' => gmdate('Y-m-d', strtotime($date.' 12:00:00 UTC') + 10 * 86400)));
		return $db->loadObject();
	}

	protected static function store($currency, $date, $rate, $source) {
		$db = KenedoPlatform::getDb();
		if ($source === 'ecb') {
			$db->setPreparedQuery("INSERT INTO `#__cbx_exchange_rate` (`currency`, `rate_date`, `rate`, `source`, `created_at`) VALUES (:currency, :date, :rate, :source, :now)
				ON DUPLICATE KEY UPDATE `rate` = IF(`source` = 'manual', `rate`, VALUES(`rate`))",
				array('currency' => $currency, 'date' => $date, 'rate' => $rate, 'source' => $source, 'now' => gmdate('Y-m-d H:i:s')));
		}
		else {
			$db->setPreparedQuery("INSERT INTO `#__cbx_exchange_rate` (`currency`, `rate_date`, `rate`, `source`, `created_at`) VALUES (:currency, :date, :rate, :source, :now)
				ON DUPLICATE KEY UPDATE `rate` = VALUES(`rate`), `source` = VALUES(`source`)",
				array('currency' => $currency, 'date' => $date, 'rate' => $rate, 'source' => $source, 'now' => gmdate('Y-m-d H:i:s')));
		}
		$db->query();
		self::$memo = array();
	}

	/**
	 * @param string $url
	 * @return string|false
	 */
	protected static function download($url) {

		if (strpos($url, 'file://') === 0) {
			$data = @file_get_contents($url);
			return ($data === false) ? false : $data;
		}

		if (!function_exists('curl_init')) {
			return false;
		}

		$handle = curl_init($url);
		curl_setopt_array($handle, array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CONNECTTIMEOUT => 5,
			CURLOPT_TIMEOUT => 30,
			CURLOPT_FOLLOWLOCATION => true,
			CURLOPT_PROTOCOLS => CURLPROTO_HTTPS | (ConfigboxLicense::isDevelopmentHost(ConfigboxLicense::getSiteHost()) ? CURLPROTO_HTTP : 0),
		));
		$raw = curl_exec($handle);
		$status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
		curl_close($handle);

		return ($raw !== false && $status >= 200 && $status < 300) ? (string) $raw : false;
	}

}
