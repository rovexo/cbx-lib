<?php
defined('CB_VALID_ENTRY') or die();

/**
 * IPinfo (ipinfo.io): Lite is free without a limit and knows the country only; Core and the plans above know region,
 * city and postal code too.
 */
class ConfigboxGeolocationProviderIpinfo extends ConfigboxGeolocationProvider {

	public function getKey() {
		return 'ipinfo';
	}

	public function getLabel() {
		return KText::_('GEOLOCATION_IPINFO', 'IPinfo');
	}

	public function getOrdering() {
		return 300;
	}

	public function getConfigFields() {
		return array(
			array(
				'name'     => 'ipinfo_plan',
				'type'     => 'select',
				'label'    => KText::_('GEOLOCATION_IPINFO_PLAN', 'Your IPinfo plan'),
				'choices'  => array(
					'lite' => KText::_('GEOLOCATION_IPINFO_LITE', 'Lite (free) – country only'),
					'core' => KText::_('GEOLOCATION_IPINFO_CORE', 'Core or higher – country, state, city and postal code'),
				),
				'default'  => 'lite',
			),
			array(
				'name'     => 'ipinfo_token',
				'type'     => 'secret',
				'label'    => KText::_('GEOLOCATION_IPINFO_TOKEN', 'Access token'),
				'required' => true,
				'helpText' => KText::_('GEOLOCATION_IPINFO_TOKEN_HELP', 'On ipinfo.io in your dashboard under Token.'),
			),
		);
	}

	public function getConfigurationProblem($settings) {
		return ($settings->get('ipinfo_token', '') === '') ? KText::_('GEOLOCATION_IPINFO_TOKEN_MISSING', 'Enter the IPinfo access token.') : '';
	}

	public function locate($ipAddress, $settings) {

		$isLite = ($settings->get('ipinfo_plan', 'lite') !== 'core');

		$answer = $this->requestJson('https://api.ipinfo.io/'.($isLite ? 'lite' : 'lookup').'/'.rawurlencode($ipAddress), array('Authorization: Bearer '.$settings->get('ipinfo_token')));
		$data = $answer['data'];

		if ($answer['status'] === 404) {
			return null;
		}

		if ($answer['status'] !== 200 || $data === null) {
			$error = isset($data['error']) ? $data['error'] : '';
			throw $this->failure($answer['status'], is_array($error) ? (string) ($error['title'] ?? '') : (string) $error);
		}

		if (!empty($data['bogon'])) {
			return null;
		}

		$place = $isLite ? $data : (isset($data['geo']) && is_array($data['geo']) ? $data['geo'] : array());

		return ConfigboxLocation::fromParts(array(
			'countryCode' => $place['country_code'] ?? '',
			'stateCode'   => $place['region_code'] ?? '',
			'stateName'   => $place['region'] ?? '',
			'city'        => $place['city'] ?? '',
			'zipcode'     => $place['postal_code'] ?? '',
			'lat'         => $place['latitude'] ?? null,
			'lon'         => $place['longitude'] ?? null,
		));
	}

}
