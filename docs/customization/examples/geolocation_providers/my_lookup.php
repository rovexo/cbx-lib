<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Sample: a geolocation service of the store's own, asked over HTTPS with a key.
 *
 * Copy it to geolocation_providers/my_lookup.php in the customization folder, and choose "My lookup service" in
 * Settings > IP Geolocation tracking.
 *
 * The service is expected to answer GET <address>/<ip> with {"country":"AT","region":"Styria","city":"Graz","zip":"8010"}.
 */
class CustomGeolocationProviderMyLookup extends ConfigboxGeolocationProvider {

	public function getKey() {
		return 'my_lookup';
	}

	public function getLabel() {
		return KText::_('MY_LOOKUP', 'My lookup service');
	}

	public function getConfigFields() {
		return array(
			array('name' => 'address', 'type' => 'text', 'label' => KText::_('MY_LOOKUP_ADDRESS', 'Address of the service'), 'required' => true),
			array('name' => 'key', 'type' => 'secret', 'label' => KText::_('MY_LOOKUP_KEY', 'Key'), 'required' => true),
		);
	}

	public function getConfigurationProblem($settings) {
		return ($settings->get('address', '') === '' || $settings->get('key', '') === '')
			? KText::_('MY_LOOKUP_MISSING', 'Enter the address of the service and the key.')
			: '';
	}

	public function locate($ipAddress, $settings) {

		$url = rtrim($settings->get('address', ''), '/').'/'.rawurlencode($ipAddress);
		$answer = $this->requestJson($url, array('Authorization: Bearer '.$settings->get('key', '')));

		if ($answer['status'] === 404) {
			return null;
		}

		if ($answer['status'] !== 200 || empty($answer['data']['country'])) {
			throw $this->failure($answer['status'], '');
		}

		return ConfigboxLocation::fromParts(array(
			'countryCode' => $answer['data']['country'],
			'stateName'   => $answer['data']['region'] ?? '',
			'city'        => $answer['data']['city'] ?? '',
			'zipcode'     => $answer['data']['zip'] ?? '',
		));
	}

}
