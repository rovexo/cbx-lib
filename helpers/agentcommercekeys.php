<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxAgentCommerceKeys — the store's own signing key for the agent commerce protocols.
 *
 * UCP signs what the store sends (order webhooks, RFC 9421) and AP2 asks the store to sign each
 * checkout it offers (merchant_authorization, a JWS). Both need a key pair of the store's own, published
 * in the UCP profile's `keys` (a JWK Set) so a platform can check it. The protocols require ECDSA P-256
 * (ES256) - every UCP party must verify it, and AP2 wants a non-deterministic scheme.
 *
 * The private key is made on first use and kept encrypted in the Commerce settings
 * (ConfigboxSecretStore), never in a file the web server could hand out. `rotate()` replaces it; a
 * platform then reads the new public key from the profile.
 */
class ConfigboxAgentCommerceKeys {

	const SETTING = 'agent_signing_key';

	/** @var string|null */
	protected static $pem = null;

	/**
	 * @return string The private key, PEM. Made on first use.
	 */
	protected static function getPrivatePem() {

		if (self::$pem !== null) {
			return self::$pem;
		}

		$stored = (string) ConfigboxCommerce2Settings::get(self::SETTING, '');
		$pem = ($stored !== '') ? (string) ConfigboxSecretStore::decrypt($stored) : '';

		if ($pem === '' || openssl_pkey_get_private($pem) === false) {
			$pem = self::rotate();
		}

		return self::$pem = $pem;
	}

	/**
	 * Makes a new key pair and stores it.
	 *
	 * @return string The new private key, PEM
	 */
	public static function rotate() {

		$key = openssl_pkey_new(array('curve_name' => 'prime256v1', 'private_key_type' => OPENSSL_KEYTYPE_EC));
		$pem = '';
		openssl_pkey_export($key, $pem);

		ConfigboxCommerce2Settings::set(self::SETTING, ConfigboxSecretStore::encrypt($pem));
		self::$pem = $pem;

		return $pem;
	}

	/**
	 * The public key as a JWK, its kid the RFC 7638 thumbprint.
	 *
	 * @return array
	 */
	public static function getPublicJwk() {

		$details = openssl_pkey_get_details(openssl_pkey_get_private(self::getPrivatePem()));

		$jwk = array(
			'kty' => 'EC',
			'crv' => 'P-256',
			'x'   => self::b64url(str_pad($details['ec']['x'], 32, "\x00", STR_PAD_LEFT)),
			'y'   => self::b64url(str_pad($details['ec']['y'], 32, "\x00", STR_PAD_LEFT)),
		);

		$jwk['kid'] = ConfigboxAgentSignature::thumbprint($jwk);
		$jwk['use'] = 'sig';
		$jwk['alg'] = 'ES256';

		return $jwk;
	}

	/** @return string */
	public static function getKeyId() {
		$jwk = self::getPublicJwk();
		return $jwk['kid'];
	}

	/**
	 * ES256 over the data: the raw r||s signature (64 bytes), as JWS and RFC 9421 want it.
	 *
	 * @param string $data
	 * @return string
	 */
	public static function sign($data) {
		$der = '';
		openssl_sign((string) $data, $der, openssl_pkey_get_private(self::getPrivatePem()), OPENSSL_ALGO_SHA256);
		return ConfigboxAgentSignature::derToRaw($der, 32);
	}

	/**
	 * A compact JWS (ES256) of a payload.
	 *
	 * @param array  $payload
	 * @param array  $header extra header members
	 * @param bool   $detached leave the payload out (header..signature)
	 * @return string
	 */
	public static function jws(array $payload, array $header = array(), $detached = false) {

		$header = array_merge(array('alg' => 'ES256', 'kid' => self::getKeyId()), $header);
		$h = self::b64url(json_encode($header, JSON_UNESCAPED_SLASHES));
		$p = self::b64url(self::canonicalJson($payload));
		$s = self::b64url(self::sign($h.'.'.$p));

		return $detached ? $h.'..'.$s : $h.'.'.$p.'.'.$s;
	}

	/**
	 * RFC 8785 (JCS) as far as these documents need it: members sorted, no whitespace, strings as
	 * json_encode writes them unescaped. Amounts are integers here, so number formatting does not arise.
	 *
	 * @param mixed $value
	 * @return string
	 */
	public static function canonicalJson($value) {

		if (is_array($value)) {

			$isList = ($value === array()) || (array_keys($value) === range(0, count($value) - 1));

			if ($isList) {
				return '['.implode(',', array_map(array(__CLASS__, 'canonicalJson'), $value)).']';
			}

			$keys = array_map('strval', array_keys($value));
			usort($keys, function ($a, $b) {
				// JCS sorts by UTF-16 code units; for the ASCII member names used here byte order is the same.
				return strcmp($a, $b);
			});

			$parts = array();
			foreach ($keys as $key) {
				$parts[] = json_encode($key, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE).':'.self::canonicalJson($value[$key]);
			}

			return '{'.implode(',', $parts).'}';
		}

		if (is_object($value)) {
			return self::canonicalJson((array) $value) === '[]' ? '{}' : self::canonicalJson((array) $value);
		}

		return json_encode($value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_PRESERVE_ZERO_FRACTION);
	}

	/**
	 * RFC 9421 signature headers for a request the store sends (UCP webhooks).
	 *
	 * @param string $method
	 * @param string $url
	 * @param string $body
	 * @param string $contentType
	 * @return string[] Header lines: Content-Digest, Signature-Input, Signature
	 */
	public static function signRequest($method, $url, $body, $contentType = 'application/json') {

		$parts = parse_url($url);
		$authority = strtolower(isset($parts['host']) ? $parts['host'] : '');
		if (isset($parts['port']) && !in_array((int) $parts['port'], array(80, 443), true)) {
			$authority .= ':'.(int) $parts['port'];
		}
		$path = (isset($parts['path']) && $parts['path'] !== '') ? $parts['path'] : '/';

		$digest = 'sha-256=:'.base64_encode(hash('sha256', (string) $body, true)).':';
		$params = '("@method" "@authority" "@path" "content-digest" "content-type");created='.time().';keyid="'.self::getKeyId().'"';

		$base = '"@method": '.strtoupper($method)."\n"
			.'"@authority": '.$authority."\n"
			.'"@path": '.$path."\n"
			.'"content-digest": '.$digest."\n"
			.'"content-type": '.$contentType."\n"
			.'"@signature-params": '.$params;

		return array(
			'Content-Digest: '.$digest,
			'Signature-Input: sig1='.$params,
			'Signature: sig1=:'.base64_encode(self::sign($base)).':',
		);
	}

	public static function b64url($bytes) {
		return rtrim(strtr(base64_encode((string) $bytes), '+/', '-_'), '=');
	}

}

/**
 * ConfigboxAgentCommerceWebhooks — order webhooks in the protocols' own form, sent by the store's
 * webhook machinery (ConfigboxWebhookHelper) for a webhook whose format is `acp` or `ucp`.
 *
 *   ACP  POST {type: order_create | order_update, data: Order}, header
 *        Merchant-Signature: t=<unix>,v1=<hex HMAC-SHA256(secret, t + "." + body)> - the webhook's
 *        secret is the key the platform gave the store.
 *   UCP  POST the full Order, headers Webhook-Id, Webhook-Timestamp, UCP-Agent (the store's profile),
 *        and an RFC 9421 signature with the store's key (ConfigboxAgentCommerceKeys).
 *
 * Only orders placed through a checkout session of that protocol are sent; every other event and order
 * is skipped (the store's own `cbx` webhooks carry those).
 */
class ConfigboxAgentCommerceWebhooks {

	/**
	 * @param string $format acp | ucp
	 * @param string $event  A ConfigboxWebhookEvents key
	 * @param array  $data   The event's data (resourceType, resourceId ...)
	 * @return array|null The body; null = not for this webhook
	 */
	public static function envelope($format, $event, array $data) {

		$type = null;

		if ($event === 'order.created') {
			$type = 'order_create';
		}
		elseif (in_array($event, array('order.status_changed', 'order.paid', 'order.updated'), true)) {
			$type = 'order_update';
		}

		$orderId = isset($data['resourceId']) ? (int) $data['resourceId'] : 0;

		// A refund of the order's payment changes the order the agent sees (its refund adjustment).
		if ($event === 'payment.status_changed' && $orderId && self::paymentWasRefunded($orderId)) {
			$type = 'order_update';
			$orderId = self::orderOfPayment($orderId);
		}

		if ($type === null || !$orderId) {
			return null;
		}

		$session = ConfigboxAgentCommerce::findByDocument('order', $orderId);

		if (!$session || (string) $session->protocol !== $format) {
			return null;
		}

		if ($format === ConfigboxAgentCommerce::PROTOCOL_ACP) {
			return array('type' => $type, 'data' => ConfigboxAgentCommerceAcp::order($session, $orderId));
		}

		return ConfigboxAgentCommerceUcp::order($session, $orderId);
	}

	/** @return bool Whether the ledger row is refunded */
	protected static function paymentWasRefunded($paymentId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `status` FROM `#__cbx_payment` WHERE `id` = ?", array((int) $paymentId));
		return ((string) $db->loadResult() === 'refunded');
	}

	/** @return int The order of a ledger row */
	protected static function orderOfPayment($paymentId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `order_id` FROM `#__cbx_payment` WHERE `id` = ?", array((int) $paymentId));
		return (int) $db->loadResult();
	}

	/**
	 * @param string $format
	 * @param string $secret The webhook's secret
	 * @param int    $timestamp
	 * @param string $body
	 * @param string $url
	 * @param int    $deliveryId
	 * @return string[] Header lines
	 */
	public static function headers($format, $secret, $timestamp, $body, $url, $deliveryId) {

		$headers = array(
			'Content-Type: application/json',
			'Accept: application/json',
			'User-Agent: ConfigBox-AgentCommerce/1',
			'Request-Id: whd_'.(int) $deliveryId.'_'.bin2hex(random_bytes(4)),
			'Timestamp: '.gmdate('Y-m-d\TH:i:s\Z', (int) $timestamp),
		);

		if ($format === ConfigboxAgentCommerce::PROTOCOL_ACP) {
			$headers[] = 'Merchant-Signature: '.ConfigboxWebhookHelper::signature($secret, $timestamp, $body);
			return $headers;
		}

		$headers[] = 'Webhook-Id: '.(int) $deliveryId;
		$headers[] = 'Webhook-Timestamp: '.(int) $timestamp;
		$headers[] = 'UCP-Agent: profile="'.ConfigboxAgentCommerceUcp::profileUrl().'"';

		foreach (ConfigboxAgentCommerceKeys::signRequest('POST', $url, $body, 'application/json') as $line) {
			$headers[] = $line;
		}

		return $headers;
	}

}
