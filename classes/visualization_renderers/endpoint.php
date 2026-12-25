<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Asks a program of the store's choice over HTTP: posts the configuration as JSON and takes the picture, the 3D model or
 * both from the answer. The contract is docs/technical/com_configbox_visualization_endpoint.md, its shapes are
 * ConfigboxVisualizationSchemas.
 *
 * The address is typed by an administrator and may be in the store's own network. An address the ANSWER names is
 * followed only on the same host, or on the public internet (ConfigboxRemoteFileHelper).
 */
class ConfigboxVisualizationRendererEndpoint extends ConfigboxVisualizationRenderer {

	const DEFAULT_TIMEOUT = 10;
	const MAX_TIMEOUT = 60;
	const CONNECT_TIMEOUT = 5;

	/** Both files in base64 inside JSON, and a little for the rest */
	const MAX_ANSWER_BYTES = 50331648;

	/** Answers that say something about the endpoint, not about this configuration */
	const OUTAGE_STATUSES = array(401, 403, 404, 405, 408, 429);

	public function getKey() {
		return 'endpoint';
	}

	public function getLabel() {
		return KText::_('VISUALIZATION_ENDPOINT', 'A program at a web address');
	}

	public function getOrdering() {
		return 100;
	}

	public function isAvailableOverApi() {
		return false;
	}

	/** What decides the picture is the program over there, not this file. */
	public function getVersion() {
		return '1';
	}

	public function getConfigFields() {
		return array(
			array(
				'name' => 'url', 'type' => 'text', 'required' => true,
				'label' => KText::_('VISUALIZATION_ENDPOINT_URL', 'Web address'),
				'tooltip' => KText::_('VISUALIZATION_ENDPOINT_URL_HINT', 'CBX sends the product and the selections there and expects the image back. For example https://images.example.com/render'),
			),
			array(
				'name' => 'secret', 'type' => 'secret',
				'label' => KText::_('VISUALIZATION_ENDPOINT_SECRET', 'Signing secret'),
				'tooltip' => KText::_('VISUALIZATION_ENDPOINT_SECRET_HINT', 'Any long random text that the program knows as well. CBX signs each request with it, so the program can tell that it comes from your store. Leave it empty to send no signature.'),
			),
			array(
				'name' => 'authorization', 'type' => 'secret',
				'label' => KText::_('VISUALIZATION_ENDPOINT_AUTHORIZATION', 'Authorization header'),
				'tooltip' => KText::_('VISUALIZATION_ENDPOINT_AUTHORIZATION_HINT', 'Only if the program asks for one: the whole value, for example Bearer and a key.'),
			),
			array(
				'name' => 'timeout', 'type' => 'text', 'default' => (string) self::DEFAULT_TIMEOUT,
				'label' => KText::_('VISUALIZATION_ENDPOINT_TIMEOUT', 'Wait at most (seconds)'),
				'tooltip' => KText::_('VISUALIZATION_ENDPOINT_TIMEOUT_HINT', 'From 1 to 60. After that the product image shows instead.'),
			),
		);
	}

	public function getConfigurationProblem($settings) {

		$url = trim((string) $settings->get('url', ''));

		if ($url === '') {
			return KText::_('VISUALIZATION_ENDPOINT_NO_URL', 'Enter the web address of the program that makes the images.');
		}

		$parts = parse_url($url);

		if (!is_array($parts) || empty($parts['host']) || !in_array(strtolower($parts['scheme'] ?? ''), array('http', 'https'), true)) {
			return KText::_('VISUALIZATION_ENDPOINT_BAD_URL', 'The web address has to begin with https:// or http://.');
		}

		if (isset($parts['user']) || isset($parts['pass'])) {
			return KText::_('VISUALIZATION_ENDPOINT_URL_LOGIN', 'Put the login into the authorization header, not into the web address.');
		}

		$timeout = trim((string) $settings->get('timeout', ''));

		if ($timeout !== '' && (!ctype_digit($timeout) || (int) $timeout < 1 || (int) $timeout > self::MAX_TIMEOUT)) {
			return KText::_('VISUALIZATION_ENDPOINT_BAD_TIMEOUT', 'The waiting time has to be a whole number from 1 to 60.');
		}

		return '';
	}

	public function render(ConfigboxVisualizationRequest $request, $settings) {

		$url = trim((string) $settings->get('url', ''));
		$body = json_encode($request->toArray(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
		$timeout = max(1, min(self::MAX_TIMEOUT, (int) $settings->get('timeout', '') ?: self::DEFAULT_TIMEOUT));

		$answer = $this->send($url, $body, $this->getHeaders($body, $settings), $timeout);

		if ($answer['error'] !== '') {
			throw new ConfigboxVisualizationException(sprintf(KText::_('VISUALIZATION_ENDPOINT_UNREACHABLE', 'The program did not answer: %s'), $answer['error']), true);
		}

		if ($answer['status'] === 204) {
			return null;
		}

		if ($answer['status'] < 200 || $answer['status'] > 299) {
			$isOutage = $answer['status'] < 400 || $answer['status'] >= 500 || in_array($answer['status'], self::OUTAGE_STATUSES, true);
			throw new ConfigboxVisualizationException(sprintf(KText::_('VISUALIZATION_ENDPOINT_STATUS', 'The program answered with status %1$s. %2$s'), $answer['status'], $this->getErrorText($answer['body'])), $isOutage);
		}

		return $this->readAnswer($answer['body'], $url, $timeout);
	}

	/**
	 * @param string $body
	 * @param KStorage $settings
	 * @return string[]
	 */
	protected function getHeaders($body, $settings) {

		$headers = array(
			'Content-Type: application/json; charset=utf-8',
			'Accept: application/json, image/png, image/jpeg, image/webp, '.ConfigboxVisualizationResult::MODEL_MIME_TYPE,
			'User-Agent: ConfigBox-Visualization/'.ConfigboxVisualizationRequest::VERSION,
			// curl would wait for "100 Continue" with a longer body
			'Expect:',
		);

		$secret = (string) $settings->get('secret', '');
		$authorization = trim((string) $settings->get('authorization', ''));

		if ($secret !== '') {
			$headers[] = 'X-CBX-Signature: '.ConfigboxWebhookHelper::signature($secret, time(), $body);
		}

		if ($authorization !== '') {
			$headers[] = 'Authorization: '.preg_replace('/[\r\n]+/', '', $authorization);
		}

		return $headers;
	}

	/**
	 * @param string $url
	 * @param string|null $body null: a GET request
	 * @param string[] $headers
	 * @param int $timeout Seconds
	 * @return array{status: int, body: string, error: string}
	 */
	protected function send($url, $body, array $headers, $timeout) {

		if (!function_exists('curl_init')) {
			return array('status' => 0, 'body' => '', 'error' => 'This server has no cURL extension.');
		}

		$received = '';
		$isTooBig = false;
		$handle = curl_init();

		$options = array(
			CURLOPT_URL            => $url,
			CURLOPT_HTTPHEADER     => $headers,
			CURLOPT_CONNECTTIMEOUT => min($timeout, self::CONNECT_TIMEOUT),
			CURLOPT_TIMEOUT        => $timeout,
			// A signed request goes where the administrator said, nowhere else
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_PROTOCOLS      => CURLPROTO_HTTP | CURLPROTO_HTTPS,
			CURLOPT_WRITEFUNCTION  => function($handle, $piece) use (&$received, &$isTooBig) {
				if (strlen($received) + strlen($piece) > self::MAX_ANSWER_BYTES) {
					$isTooBig = true;
					return 0;
				}
				$received .= $piece;
				return strlen($piece);
			},
		);

		if ($body !== null) {
			$options[CURLOPT_POST] = true;
			$options[CURLOPT_POSTFIELDS] = $body;
		}

		curl_setopt_array($handle, $options);

		$isDone = curl_exec($handle);
		$status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
		$error = $isDone ? '' : (string) curl_error($handle);

		if ($isTooBig) {
			$error = 'The answer is bigger than '.(self::MAX_ANSWER_BYTES / 1048576).' MB.';
		}

		return array('status' => $status, 'body' => $received, 'error' => $error);
	}

	/**
	 * @param string $body
	 * @param string $endpointUrl
	 * @param int $timeout
	 * @return ConfigboxVisualizationResult|null
	 * @throws ConfigboxVisualizationException
	 */
	protected function readAnswer($body, $endpointUrl, $timeout) {

		if (strncmp($body, 'glTF', 4) === 0) {
			return ConfigboxVisualizationResult::fromModel($body);
		}

		if (strncmp(ltrim($body), '{', 1) !== 0) {
			if ($body === '') {
				throw new ConfigboxVisualizationException(KText::_('VISUALIZATION_ENDPOINT_EMPTY', 'The program answered with nothing. For "no image of this configuration" it has to answer with status 204.'));
			}
			return ConfigboxVisualizationResult::fromImage($body);
		}

		$data = json_decode($body, true);

		if (!is_array($data)) {
			throw new ConfigboxVisualizationException(KText::_('VISUALIZATION_ENDPOINT_BAD_JSON', 'The JSON of the answer cannot be read.'));
		}

		// Many frameworks wrap every answer
		if (!isset($data['image']) && !isset($data['model']) && isset($data['data']) && is_array($data['data'])) {
			$data = $data['data'];
		}

		$result = new ConfigboxVisualizationResult();

		if (!empty($data['image'])) {
			$result->setImage($this->readFile('image', $data['image'], $endpointUrl, $timeout, ConfigboxVisualizationResult::MAX_IMAGE_BYTES));
		}

		if (!empty($data['model'])) {
			$result->setModel($this->readFile('model', $data['model'], $endpointUrl, $timeout, ConfigboxVisualizationResult::MAX_MODEL_BYTES));
		}

		if (!$result->hasImage() && !$result->hasModel()) {
			if (array_key_exists('image', $data) || array_key_exists('model', $data)) {
				return null;
			}
			throw new ConfigboxVisualizationException(KText::_('VISUALIZATION_ENDPOINT_NO_FILE', 'The JSON of the answer has neither "image" nor "model".'));
		}

		return $result;
	}

	/**
	 * @param string $name image or model
	 * @param mixed $file {data: base64} or {url: address}
	 * @param string $endpointUrl
	 * @param int $timeout
	 * @param int $maxBytes
	 * @return string The file's bytes
	 * @throws ConfigboxVisualizationException
	 */
	protected function readFile($name, $file, $endpointUrl, $timeout, $maxBytes) {

		if (is_array($file) && isset($file['data']) && is_string($file['data'])) {

			$bytes = base64_decode(preg_replace('#^data:[^,]*,#', '', $file['data']), true);

			if ($bytes === false || $bytes === '') {
				throw new ConfigboxVisualizationException(sprintf(KText::_('VISUALIZATION_ENDPOINT_BAD_DATA', '"%s.data" in the answer is not base64.'), $name));
			}

			return $bytes;
		}

		if (!is_array($file) || !isset($file['url']) || !is_string($file['url'])) {
			throw new ConfigboxVisualizationException(sprintf(KText::_('VISUALIZATION_ENDPOINT_BAD_FILE', '"%s" in the answer needs "url" or "data".'), $name));
		}

		$url = $this->makeAbsolute(trim($file['url']), $endpointUrl);

		if ($this->getOrigin($url) !== '' && $this->getOrigin($url) === $this->getOrigin($endpointUrl)) {

			$answer = $this->send($url, null, array('User-Agent: ConfigBox-Visualization/'.ConfigboxVisualizationRequest::VERSION), $timeout);

			if ($answer['error'] !== '' || $answer['status'] !== 200) {
				throw new ConfigboxVisualizationException(sprintf(KText::_('VISUALIZATION_ENDPOINT_NO_DOWNLOAD', 'The file at "%1$s.url" could not be fetched: %2$s'), $name, ($answer['error'] !== '') ? $answer['error'] : 'status '.$answer['status']));
			}

			return $answer['body'];
		}

		try {
			$download = ConfigboxRemoteFileHelper::download($url, $maxBytes);
		}
		catch (ConfigboxRemoteFileException $e) {
			throw new ConfigboxVisualizationException(sprintf(KText::_('VISUALIZATION_ENDPOINT_NO_DOWNLOAD', 'The file at "%1$s.url" could not be fetched: %2$s'), $name, $e->getMessage()));
		}

		$bytes = (string) file_get_contents($download['path']);
		@unlink($download['path']);

		return $bytes;
	}

	/**
	 * @param string $url An address, or a path from the root of the endpoint's host
	 * @param string $endpointUrl
	 * @return string
	 */
	protected function makeAbsolute($url, $endpointUrl) {
		return (strncmp($url, '/', 1) === 0 && strncmp($url, '//', 2) !== 0) ? $this->getOrigin($endpointUrl).$url : $url;
	}

	/**
	 * @param string $url
	 * @return string scheme://host:port, '' for an address that is none or carries a login
	 */
	protected function getOrigin($url) {

		$parts = parse_url($url);
		$scheme = is_array($parts) ? strtolower($parts['scheme'] ?? '') : '';

		if (!in_array($scheme, array('http', 'https'), true) || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
			return '';
		}

		return $scheme.'://'.strtolower($parts['host']).':'.($parts['port'] ?? (($scheme === 'https') ? 443 : 80));
	}

	/**
	 * @param string $body The body of a refusal
	 * @return string What it says, short
	 */
	protected function getErrorText($body) {

		$data = json_decode($body, true);

		foreach (array($data['message'] ?? null, $data['error']['message'] ?? null, $data['error'] ?? null, $data['detail'] ?? null) as $text) {
			if (is_string($text) && trim($text) !== '') {
				return mb_substr(trim($text), 0, 200);
			}
		}

		$text = preg_replace('#<(style|script)\b[^>]*>.*?</\1>#is', ' ', mb_scrub($body, 'UTF-8'));

		return mb_substr(trim(preg_replace('/\s+/', ' ', strip_tags((string) $text))), 0, 200);
	}

}
