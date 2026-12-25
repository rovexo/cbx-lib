<?php
defined('CB_VALID_ENTRY') or die();

/**
 * MaxMind's web service: GeoIP City (paid per lookup) or GeoLite City (free, limited per day). Account ID and licence
 * key are the settings maxmind_user_id and maxmind_license_key, which the database download uses too.
 */
class ConfigboxGeolocationProviderMaxmindGeoip2Web extends ConfigboxGeolocationProvider {

	const HOSTS = array(
		'geoip'   => 'https://geoip.maxmind.com',
		'geolite' => 'https://geolite.info',
	);

	public function getKey() {
		return 'maxmind_geoip2_web';
	}

	public function getLabel() {
		return KText::_('GEOLOCATION_MAXMIND_WEB', 'MaxMind – web service');
	}

	public function getOrdering() {
		return 200;
	}

	public function getConfigFields() {
		return array(
			array(
				'name'     => 'maxmind_web_service',
				'type'     => 'select',
				'label'    => KText::_('GEOLOCATION_MAXMIND_WEB_SERVICE', 'Web service'),
				'choices'  => array(
					'geoip'   => KText::_('GEOLOCATION_MAXMIND_WEB_GEOIP', 'GeoIP City (paid)'),
					'geolite' => KText::_('GEOLOCATION_MAXMIND_WEB_GEOLITE', 'GeoLite City (free, limited per day)'),
				),
				'default'  => 'geoip',
				'helpText' => KText::_('GEOLOCATION_MAXMIND_WEB_SERVICE_HELP', 'The one your MaxMind account is for. GeoLite is free and less accurate.'),
			),
		);
	}

	public function getConfigurationProblem($settings) {
		return ($settings->get('maxmind_user_id', '') === '' || $settings->get('maxmind_license_key', '') === '')
			? KText::_('GEOLOCATION_MAXMIND_ACCESS_MISSING', 'Enter the MaxMind account ID and the licence key.') : '';
	}

	public function locate($ipAddress, $settings) {

		$service = (string) $settings->get('maxmind_web_service', 'geoip');
		$hosts = self::HOSTS;
		$host = isset($hosts[$service]) ? $hosts[$service] : $hosts['geoip'];

		$answer = $this->requestJson($host.'/geoip/v2.1/city/'.rawurlencode($ipAddress), array(), $settings->get('maxmind_user_id').':'.$settings->get('maxmind_license_key'));

		if ($answer['status'] === 200 && $answer['data']) {
			return ConfigboxLocation::fromMaxMind($answer['data']);
		}

		$code = isset($answer['data']['code']) ? (string) $answer['data']['code'] : '';

		if (in_array($code, array('IP_ADDRESS_NOT_FOUND', 'IP_ADDRESS_RESERVED'), true)) {
			return null;
		}

		throw $this->failure($answer['status'], isset($answer['data']['error']) ? (string) $answer['data']['error'] : '');
	}

}
