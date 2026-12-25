<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Cloudflare, for a website that is served through it: Cloudflare adds the visitor's location to each request as
 * headers, so nobody is asked and nothing waits. CF-IPCountry comes with "IP Geolocation", the others with the Managed
 * Transform "Add visitor location headers".
 *
 * A request that reaches the server past Cloudflare can carry any headers it likes. That is accepted: the location only
 * fills in the visitor's own address in advance, which they may change to anything anyway.
 */
class ConfigboxGeolocationProviderCloudflare extends ConfigboxGeolocationProvider {

	public function getKey() {
		return 'cloudflare';
	}

	public function getLabel() {
		return KText::_('GEOLOCATION_CLOUDFLARE', 'Cloudflare – for websites served through it');
	}

	public function getOrdering() {
		return 500;
	}

	public function sendsAddress() {
		return false;
	}

	public function knowsOnlyThisVisitor() {
		return true;
	}

	public function getConfigFields() {
		return array(
			$this->infoField(KText::_('GEOLOCATION_CLOUDFLARE_ABOUT', 'No key is needed. In Cloudflare, switch on the Managed Transform Add visitor location headers for your domain. With IP Geolocation alone, only the country is known.')),
		);
	}

	public function locate($ipAddress, $settings) {

		$country = strtoupper($this->getHeader('CF_IPCOUNTRY'));

		if ($country === '') {
			throw new ConfigboxGeolocationException(KText::_('GEOLOCATION_CLOUDFLARE_NO_HEADERS', 'This request came without Cloudflare\'s location headers. Switch them on in Cloudflare, and open this page through the address Cloudflare serves.'));
		}

		// XX: unknown, T1: the Tor network
		if ($country === 'XX' || !preg_match('/^[A-Z]{2}$/', $country)) {
			return null;
		}

		return ConfigboxLocation::fromParts(array(
			'countryCode' => $country,
			'stateCode'   => $this->getHeader('CF_REGION_CODE'),
			'stateName'   => $this->getHeader('CF_REGION'),
			'city'        => $this->getHeader('CF_IPCITY'),
			'zipcode'     => $this->getHeader('CF_POSTAL_CODE'),
			'lat'         => $this->getHeader('CF_IPLATITUDE'),
			'lon'         => $this->getHeader('CF_IPLONGITUDE'),
		));
	}

	/**
	 * @param string $name As in $_SERVER, without HTTP_
	 * @return string '' when it is missing or no text
	 */
	protected function getHeader($name) {
		$value = isset($_SERVER['HTTP_'.$name]) ? trim((string) $_SERVER['HTTP_'.$name]) : '';
		$value = mb_check_encoding($value, 'UTF-8') ? $value : mb_convert_encoding($value, 'UTF-8', 'ISO-8859-1');
		return mb_substr(trim(strip_tags(preg_replace('/[\x00-\x1F\x7F]+/', '', $value))), 0, 100);
	}

}
