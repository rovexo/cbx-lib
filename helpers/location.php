<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Http\ClientAddress;
use Rovexo\CbxCore\Framework\Http\TrustedProxies;
use Rovexo\CbxCore\Store\Places\IpLocations;
use Rovexo\CbxCore\Store\Places\StateFipsCodes;

/**
 * ConfigboxLocationHelper - the name from before the namespaces: the visitor's address, and where an address is.
 * Every method forwards to a service; new code asks for that.
 *
 * Rovexo\CbxCore\Framework\Http:
 *   ClientAddress    the address a request came from (get(); getFrom() for given server values and proxies)
 *   TrustedProxies   the reverse proxies the store trusts (get(), parse(), isTrusted())
 * Rovexo\CbxCore\Store\Places:
 *   IpLocations      where an address is (get(), getCountryCode(), getCity(), getZipCode(), getCoordinates())
 *   StateFipsCodes   the FIPS number of a US state or Canadian province (get())
 *
 * What comes back is what always came back: FALSE where there is no location, NULL where there is no address.
 *
 * @see docs/internal/modernization/old-and-new-names.md
 */
class ConfigboxLocationHelper {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	/**
	 * @param string|null $ipAddress NULL for the visitor's
	 * @return bool|object $coords Object holding lat and lon, FALSE without a location
	 * @see IpLocations::getCoordinates()
	 */
	static public function getCoordsByIp($ipAddress = NULL) {
		$ipAddress = ($ipAddress !== NULL) ? (string) $ipAddress : null;
		$coordinates = Cbx::get(IpLocations::class)->getCoordinates($ipAddress);
		// FALSE without a location only, as it always was
		return ($coordinates !== null || Cbx::get(IpLocations::class)->get($ipAddress) !== null) ? $coordinates : false;
	}

	/**
	 * @param string|null $ipAddress NULL for the visitor's
	 * @return bool|string|null ISO 3166-1 alpha-2 country code, FALSE without a location
	 * @see IpLocations::getCountryCode()
	 */
	static public function getCountryCodeByIp($ipAddress = NULL) {
		$ipAddress = ($ipAddress !== NULL) ? (string) $ipAddress : null;
		$code = Cbx::get(IpLocations::class)->getCountryCode($ipAddress);
		// FALSE without a location only, as it always was
		return ($code !== null || Cbx::get(IpLocations::class)->get($ipAddress) !== null) ? $code : false;
	}

	/**
	 * @param string|null $ipAddress NULL for the visitor's
	 * @return bool|string|null City name, FALSE without a location
	 * @see IpLocations::getCity()
	 */
	static public function getCityByIp($ipAddress = NULL) {
		$ipAddress = ($ipAddress !== NULL) ? (string) $ipAddress : null;
		$city = Cbx::get(IpLocations::class)->getCity($ipAddress);
		// FALSE without a location only, as it always was
		return ($city !== null || Cbx::get(IpLocations::class)->get($ipAddress) !== null) ? $city : false;
	}

	/**
	 * @param string|null $ipAddress NULL for the visitor's
	 * @return bool|string|null ZIP code, FALSE without a location
	 * @see IpLocations::getZipCode()
	 */
	static public function getZipCodeByIp($ipAddress = NULL) {
		$ipAddress = ($ipAddress !== NULL) ? (string) $ipAddress : null;
		$zipCode = Cbx::get(IpLocations::class)->getZipCode($ipAddress);
		// FALSE without a location only, as it always was
		return ($zipCode !== null || Cbx::get(IpLocations::class)->get($ipAddress) !== null) ? $zipCode : false;
	}

	/**
	 * Where an address is. A store's function overrideGetLocationByIp($ipAddress) may answer in the provider's place:
	 * NULL from it leaves the address to the provider, FALSE says nobody knows.
	 *
	 * @param string|null $ipAddress NULL for the visitor's
	 * @return bool|object|ConfigboxLocation FALSE without a location
	 * @see IpLocations::get()
	 */
	static public function getLocationByIp($ipAddress = NULL) {
		$location = Cbx::get(IpLocations::class)->get(($ipAddress !== NULL) ? (string) $ipAddress : null);
		return ($location !== null) ? $location : false;
	}

	/**
	 * The visitor's address - IPv4 or IPv6, despite the name.
	 *
	 * @return string|null NULL where there is no connection (the command line)
	 * @see ClientAddress::get()
	 */
	static public function getClientIpV4Address() {
		return Cbx::get(ClientAddress::class)->get();
	}

	/**
	 * The visitor's address: the connection's (REMOTE_ADDR), or what a proxy the store trusts says in X-Forwarded-For.
	 *
	 * @param array|null    $server         $_SERVER, or a stand-in for tests
	 * @param string[]|null $trustedProxies addresses and CIDR ranges; null for the store's setting
	 * @return string|null
	 * @see ClientAddress::getFrom()
	 */
	static public function getClientAddress($server = null, $trustedProxies = null) {
		// What is no list has no REMOTE_ADDR, and names no proxy
		if ($server !== null && !is_array($server)) {
			return null;
		}
		if ($trustedProxies !== null && !is_array($trustedProxies)) {
			$trustedProxies = array();
		}
		return Cbx::get(ClientAddress::class)->getFrom($server, $trustedProxies);
	}

	/**
	 * The store's trusted reverse proxies. Empty (the default) means: no forwarded header is believed at all.
	 *
	 * @return string[] addresses and CIDR ranges
	 * @see TrustedProxies::get()
	 */
	public static function getTrustedProxies() {
		return Cbx::get(TrustedProxies::class)->get();
	}

	/**
	 * @param string $value addresses and CIDR ranges, one a line or separated by commas, semicolons or blanks
	 * @return string[] The entries that are an address, or an address with a prefix length
	 * @see TrustedProxies::parse()
	 */
	public static function parseProxyList($value) {
		return Cbx::get(TrustedProxies::class)->parse((string) $value);
	}

	/**
	 * @param string   $address
	 * @param string[] $proxies addresses and CIDR ranges
	 * @return bool
	 * @see TrustedProxies::isTrusted()
	 */
	public static function isTrustedProxy($address, $proxies) {
		return Cbx::get(TrustedProxies::class)->isTrusted((string) $address, is_array($proxies) ? $proxies : array());
	}

	/**
	 * The FIPS number of a US state or Canadian province, as the store's state records carry it.
	 *
	 * @param string $countryCode US or CA
	 * @param string $stateCode   The state's ISO 3166-2 code without the country (CA, QC), or ''
	 * @param string $stateName   The state's name, used where there is no code
	 * @return string|null
	 * @see StateFipsCodes::get()
	 */
	public static function getStateFips($countryCode, $stateCode, $stateName = '') {
		// What is no text was looked up as a code, and is none
		if (!is_string($stateCode)) {
			return NULL;
		}
		return Cbx::get(StateFipsCodes::class)->get((string) $countryCode, $stateCode, (string) $stateName);
	}

}
