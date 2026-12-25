<?php
defined('CB_VALID_ENTRY') or die();

/**
 * A service that says where a visitor is, from the IP address (Settings > IP Geolocation tracking).
 *
 * One class per provider: classes/geolocation_providers/<key>.php in the component, or geolocation_providers/<key>.php
 * in the customization folder (class CustomGeolocationProvider<Key>). Each is a choice of "Geolocation service"; its
 * settings (getConfigFields()) show while it is chosen.
 *
 * A provider only answers "where is this address". Whether anybody asks, the visitor's address behind a proxy, keeping
 * the answer for the session and leaving a failing service alone for a while is ConfigboxGeolocation's job.
 *
 * Guide with a sample: docs/customization/com_configbox_geolocation_providers.md
 *
 * @see ConfigboxGeolocation
 * @see ConfigboxGeolocationProviderRegistry
 */
abstract class ConfigboxGeolocationProvider {

	/** Seconds: the visitor's first page waits for the answer. */
	const CONNECT_TIMEOUT = 2;
	const TIMEOUT = 3;

	/**
	 * The provider's key: the file name, and what the setting stores.
	 * @return string
	 */
	abstract public function getKey();

	/**
	 * What the Settings screen offers it as.
	 * @return string
	 */
	abstract public function getLabel();

	/**
	 * Where the address is.
	 *
	 * @param string $ipAddress IPv4 or IPv6, a public one
	 * @param KStorage $settings The values of getConfigFields(), secrets decrypted, and maxmind_user_id / maxmind_license_key
	 * @return ConfigboxLocation|null null: the service does not know the address
	 * @throws ConfigboxGeolocationException The service could not answer; the message is for the store's staff
	 */
	abstract public function locate($ipAddress, $settings);

	/**
	 * The provider's settings, declared like a payment provider's: each an array with `name`, `type`
	 * (text | select | toggle | secret | info), `label`, and optionally `required`, `choices`, `default`, `helpText`,
	 * `tooltip`, `showWhen`.
	 *
	 * Any name will do except maxmind_user_id and maxmind_license_key: each provider's settings are kept apart from the
	 * others', and stay stored while another one is chosen.
	 *
	 * @return array[]
	 */
	public function getConfigFields() {
		return array();
	}

	/**
	 * A sentence about what is missing in the settings, '' when they are complete.
	 *
	 * @param KStorage $settings
	 * @return string
	 */
	public function getConfigurationProblem($settings) {
		return '';
	}

	/**
	 * Whether the visitor's IP address leaves the store's server for the lookup. The answer is then kept with the
	 * visitor's session, and a failing service is left alone for some minutes.
	 *
	 * @return bool
	 */
	public function sendsAddress() {
		return true;
	}

	/**
	 * Whether the provider only knows the visitor of this very request (a proxy's headers) and no other address.
	 * @return bool
	 */
	public function knowsOnlyThisVisitor() {
		return false;
	}

	/**
	 * The place among the choices, lower first. The shipped ones have 100 to 500.
	 * @return int
	 */
	public function getOrdering() {
		return 1000;
	}

	/**
	 * An `info` field for the top of the settings.
	 *
	 * @param string $text
	 * @return array
	 */
	protected function infoField($text) {
		return array('name' => $this->getKey().'_about', 'type' => 'info', 'label' => '', 'helpText' => $text);
	}

	/**
	 * Asks a service for JSON. Never follows redirects, so a key is sent to nobody but the address given.
	 *
	 * @param string $url
	 * @param string[] $headers
	 * @param string $basicAuth 'user:password', '' for none
	 * @return array{status: int, data: array|null} data null when the answer is no JSON object
	 * @throws ConfigboxGeolocationException When there is no connection
	 */
	protected function requestJson($url, array $headers = array(), $basicAuth = '') {

		if (!function_exists('curl_init')) {
			throw new ConfigboxGeolocationException(KText::_('GEOLOCATION_NO_CURL', 'This server lacks the PHP extension curl, which the lookup needs.'));
		}

		$options = array(
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CONNECTTIMEOUT => self::CONNECT_TIMEOUT,
			CURLOPT_TIMEOUT => self::TIMEOUT,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_HTTPHEADER => array_merge(array('Accept: application/json'), $headers),
		);

		if ($basicAuth !== '') {
			$options[CURLOPT_HTTPAUTH] = CURLAUTH_BASIC;
			$options[CURLOPT_USERPWD] = $basicAuth;
		}

		$handle = curl_init($url);
		curl_setopt_array($handle, $options);
		$body = curl_exec($handle);
		$status = (int) curl_getinfo($handle, CURLINFO_HTTP_CODE);
		$error = curl_error($handle);
		unset($handle);

		if ($body === false) {
			throw new ConfigboxGeolocationException(sprintf(KText::_('GEOLOCATION_NO_CONNECTION', 'The service could not be reached: %s'), $error));
		}

		$data = json_decode((string) $body, true);

		return array('status' => $status, 'data' => is_array($data) ? $data : null);
	}

	/**
	 * What went wrong, from the HTTP status - the same words for every service.
	 *
	 * @param int $status
	 * @param string $detail What the service said
	 * @return ConfigboxGeolocationException
	 */
	protected function failure($status, $detail = '') {

		$status = (int) $status;

		if ($status === 401 || $status === 403) {
			$message = KText::_('GEOLOCATION_KEY_REFUSED', 'The service refused the access data. Check them, and that your plan includes this lookup.');
		}
		elseif ($status === 402 || $status === 429) {
			$message = KText::_('GEOLOCATION_QUOTA_USED', 'The lookups of your plan are used up for now.');
		}
		else {
			$message = sprintf(KText::_('GEOLOCATION_SERVICE_FAILED', 'The service answered with an error (HTTP %s).'), $status);
		}

		$detail = trim(mb_substr(strip_tags((string) $detail), 0, 200));

		return new ConfigboxGeolocationException(($detail === '') ? $message : $message.' '.$detail);
	}

}
