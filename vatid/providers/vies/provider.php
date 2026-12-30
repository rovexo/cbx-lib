<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The EU's VIES service (VAT Information Exchange System), over its REST API:
 *
 *   POST https://ec.europa.eu/taxation_customs/vies/rest-api/check-vat-number
 *   {"countryCode": "DE", "vatNumber": "123456789", "requesterMemberStateCode": "AT", "requesterNumber": "U12345678"}
 *
 * answers {countryCode, vatNumber, requestDate, valid, requestIdentifier, name, address, ...} - or, when it could
 * not answer, {actionSucceed: false, errorWrappers: [{error, message}]} with status 200, 400 or 500. Contract: the
 * EC's published OpenAPI (https://ec.europa.eu/assets/taxud/vow-information/swagger_publicVAT.yaml).
 *
 * A QUALIFIED check names the store's own VAT ID as requester; only then does VIES give a consultation number
 * (requestIdentifier) - the proof that the check was made. Without a store VAT ID the check is made all the same.
 *
 * Covers the 27 member states (Greece as EL) and Northern Ireland (XI).
 *
 * WHERE IT ASKS (getEndpoint()):
 *   environment variable CBX_VIES_ENDPOINT, else the system var `vies_endpoint`:
 *     ''      production - but on a development host (*.ddev.site, *.test, localhost ...) this site's own
 *             development mock (build/vies-mock/server.php), so development sites and the E2E suite never
 *             ask the real service
 *     'live'  production, also on a development host
 *     'self'  the development mock (development hosts only; production elsewhere)
 *     a URL   that address (https; http only on a development host)
 */
class ConfigboxVatIdProviderVies extends ConfigboxVatIdProvider {

	const PRODUCTION_URL = 'https://ec.europa.eu/taxation_customs/vies/rest-api/check-vat-number';

	/** System var naming where the checks go - see the class comment. */
	const SYSVAR_ENDPOINT = 'vies_endpoint';

	/** The environment variable that overrides the system var. */
	const ENV_ENDPOINT = 'CBX_VIES_ENDPOINT';

	/** Where the development mock answers, below the component's URL (build/ never ships). */
	const MOCK_PATH = '/build/vies-mock/server.php?p=/check-vat-number';

	const CONNECT_TIMEOUT = 3;
	const TIMEOUT = 8;

	/** VIES's codes for a request it could not take as it was - the input, not the service, is wrong. */
	const BAD_INPUT_CODES = array('INVALID_INPUT', 'INVALID_REQUESTER_INFO');

	public function getKey() {
		return 'vies';
	}

	public function getTitle() {
		return KText::_('VAT_ID_PROVIDER_VIES', 'EU VIES');
	}

	public function supportsPrefix($prefix) {
		return ConfigboxVatIdValidation::isViesPrefix($prefix);
	}

	public function check($prefix, $number, $requesterPrefix, $requesterNumber) {

		$body = array('countryCode' => (string) $prefix, 'vatNumber' => (string) $number);
		if ($requesterPrefix !== '' && $requesterNumber !== '') {
			$body['requesterMemberStateCode'] = (string) $requesterPrefix;
			$body['requesterNumber'] = (string) $requesterNumber;
		}

		$response = $this->post($this->getEndpoint(), json_encode($body));

		return $this->readResponse($response);
	}

	/**
	 * What an answer of the service means.
	 *
	 * @param array $response status, body, error as post() returns them
	 * @return object see ConfigboxVatIdProvider::newAnswer()
	 */
	protected function readResponse(array $response) {

		$answer = $this->newAnswer(ConfigboxVatIdValidation::STATUS_UNAVAILABLE);

		if ($response['body'] === '') {
			$answer->errorCode = ($response['error'] !== '') ? 'NETWORK' : 'HTTP_'.(int) $response['status'];
			KLog::log('VAT ID check: VIES could not be reached ('.$answer->errorCode.' '.$response['error'].').', 'warning');
			return $answer;
		}

		$data = json_decode($response['body'], true);

		if (!is_array($data)) {
			$answer->errorCode = 'BAD_RESPONSE';
			KLog::log('VAT ID check: VIES answered HTTP '.(int) $response['status'].' with no JSON.', 'warning');
			return $answer;
		}

		// An error, with any HTTP status
		$errorCode = '';
		if (!empty($data['errorWrappers']) && is_array($data['errorWrappers'])) {
			$first = reset($data['errorWrappers']);
			$errorCode = (is_array($first) && isset($first['error'])) ? (string) $first['error'] : 'UNKNOWN';
		}
		elseif (isset($data['actionSucceed']) && $data['actionSucceed'] === false) {
			$errorCode = 'UNKNOWN';
		}
		// Some answers carry the outcome as userError: VALID / INVALID, or an error code
		elseif (!empty($data['userError']) && !in_array($data['userError'], array('VALID', 'INVALID'), true)) {
			$errorCode = (string) $data['userError'];
		}

		if ($errorCode !== '') {
			$answer->errorCode = mb_substr($errorCode, 0, 64);
			if (in_array($errorCode, self::BAD_INPUT_CODES, true) || strpos($errorCode, 'VOW-ERR') === 0) {
				$answer->status = ConfigboxVatIdValidation::STATUS_BAD_INPUT;
				$answer->requesterRejected = ($errorCode === 'INVALID_REQUESTER_INFO');
			}
			// SERVICE_UNAVAILABLE, MS_UNAVAILABLE, TIMEOUT, SERVER_BUSY, MS_MAX_CONCURRENT_REQ, GLOBAL_MAX_CONCURRENT_REQ,
			// IP_BLOCKED, VAT_BLOCKED ... - all mean: no answer now, ask again later.
			return $answer;
		}

		if (!array_key_exists('valid', $data) || !is_bool($data['valid'])) {
			$answer->errorCode = 'BAD_RESPONSE';
			return $answer;
		}

		$answer->status = $data['valid'] ? ConfigboxVatIdValidation::STATUS_VALID : ConfigboxVatIdValidation::STATUS_INVALID;
		$answer->requestIdentifier = isset($data['requestIdentifier']) ? mb_substr(trim((string) $data['requestIdentifier']), 0, 64) : '';
		$answer->name = $this->disclosed(isset($data['name']) ? $data['name'] : '');
		$answer->address = $this->disclosed(isset($data['address']) ? $data['address'] : '');

		return $answer;
	}

	/** VIES writes "---" for what the member state does not disclose. */
	protected function disclosed($text) {
		$text = trim((string) $text);
		return ($text === '---' || $text === '') ? '' : $text;
	}

	/**
	 * @return string The address the checks go to - see the class comment
	 */
	public function getEndpoint() {

		$setting = trim((string) getenv(self::ENV_ENDPOINT));
		if ($setting === '') {
			$setting = trim((string) ConfigboxSystemVars::getVar(self::SYSVAR_ENDPOINT));
		}

		$isDevelopmentHost = ConfigboxLicense::isDevelopmentHost(ConfigboxLicense::getSiteHost());

		if ($setting === 'live') {
			return self::PRODUCTION_URL;
		}

		if ($setting === '' || $setting === 'self') {
			return $isDevelopmentHost ? $this->getMockUrl() : self::PRODUCTION_URL;
		}

		if (stripos($setting, 'https://') === 0 || ($isDevelopmentHost && stripos($setting, 'http://') === 0)) {
			return $setting;
		}

		KLog::log('VAT ID check: the VIES address "'.$setting.'" is not usable here, production is asked instead.', 'warning');
		return self::PRODUCTION_URL;
	}

	/**
	 * @return bool Whether the checks go to the development mock
	 */
	public function usesMock() {
		return $this->getEndpoint() === $this->getMockUrl();
	}

	/**
	 * @return string This site's development mock
	 */
	protected function getMockUrl() {
		// A host that does not serve the component's directory says where its mock answers (Magento)
		if (\Rovexo\CbxCore\Cbx::container()->has(\Rovexo\CbxCore\Framework\Platform\TestPaths::class)) {
			return ConfigboxLicense::getSiteUrl().\Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Framework\Platform\TestPaths::class)->getViesMockPath();
		}
		return ConfigboxLicense::getSiteUrl().ConfigboxLicense::getComponentUrlPath().self::MOCK_PATH;
	}

	/**
	 * @param string $url
	 * @param string $body JSON
	 * @return array{status: int, body: string, error: string}
	 */
	protected function post($url, $body) {

		if (!function_exists('curl_init')) {
			return array('status' => 0, 'body' => '', 'error' => 'The PHP extension curl is missing.');
		}

		$handle = curl_init($url);

		curl_setopt_array($handle, array(
			CURLOPT_POST => true,
			CURLOPT_POSTFIELDS => $body,
			CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Accept: application/json'),
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_CONNECTTIMEOUT => self::CONNECT_TIMEOUT,
			CURLOPT_TIMEOUT => self::TIMEOUT,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_SSL_VERIFYPEER => true,
			CURLOPT_SSL_VERIFYHOST => 2,
		));

		$raw = curl_exec($handle);

		// The development mock is this site itself. In a container the site's name can lead to a proxy that is not
		// there, while the container's own web server has the site: try that one (as ConfigboxLicense::post()).
		if ($raw === false && curl_errno($handle) === CURLE_COULDNT_CONNECT && $url === $this->getMockUrl()) {
			curl_setopt($handle, CURLOPT_CONNECT_TO, array(parse_url($url, PHP_URL_HOST).':'.(parse_url($url, PHP_URL_PORT) ?: 443).':127.0.0.1:443'));
			$raw = curl_exec($handle);
		}

		$status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
		$error = curl_error($handle);

		return array(
			'status' => ($raw === false) ? 0 : $status,
			'body' => is_string($raw) ? $raw : '',
			'error' => ($raw === false) ? $error : '',
		);
	}

}
