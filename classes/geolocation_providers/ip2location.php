<?php
defined('CB_VALID_ENTRY') or die();

/**
 * IP2Location.io: country, region, city and postal code on every plan, the free one included (which asks for a visible
 * link to them). The region comes as a name; only the bigger plans add its code.
 */
class ConfigboxGeolocationProviderIp2location extends ConfigboxGeolocationProvider {

	public function getKey() {
		return 'ip2location';
	}

	public function getLabel() {
		return KText::_('GEOLOCATION_IP2LOCATION', 'IP2Location.io');
	}

	public function getOrdering() {
		return 400;
	}

	public function getConfigFields() {
		return array(
			array(
				'name'     => 'ip2location_key',
				'type'     => 'secret',
				'label'    => KText::_('GEOLOCATION_IP2LOCATION_KEY', 'API key'),
				'required' => true,
				'helpText' => KText::_('GEOLOCATION_IP2LOCATION_KEY_HELP', 'On ip2location.io in your dashboard. The free plan asks for a visible link to IP2Location.io on your website.'),
			),
		);
	}

	public function getConfigurationProblem($settings) {
		return ($settings->get('ip2location_key', '') === '') ? KText::_('GEOLOCATION_IP2LOCATION_KEY_MISSING', 'Enter the IP2Location.io API key.') : '';
	}

	public function locate($ipAddress, $settings) {

		$answer = $this->requestJson('https://api.ip2location.io/?'.http_build_query(array('ip' => $ipAddress, 'format' => 'json')), array('Authorization: Bearer '.$settings->get('ip2location_key')));
		$data = $answer['data'];

		if ($answer['status'] !== 200 || $data === null || isset($data['error'])) {
			throw $this->failure($answer['status'], isset($data['error']['error_message']) ? (string) $data['error']['error_message'] : '');
		}

		return ConfigboxLocation::fromParts(array(
			'countryCode' => $data['country_code'] ?? '',
			'stateCode'   => $data['region']['code'] ?? '',
			'stateName'   => $data['region_name'] ?? '',
			'city'        => $data['city_name'] ?? '',
			'zipcode'     => $data['zip_code'] ?? '',
			'lat'         => $data['latitude'] ?? null,
			'lon'         => $data['longitude'] ?? null,
		));
	}

}
