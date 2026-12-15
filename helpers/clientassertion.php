<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxClientAssertion - private_key_jwt client authentication (RFC 7523 §2.2, OpenID Connect
 * Core §9) for machine clients: the system signs a short JWT with its private key, the store checks it
 * with the public key the company registered (a PEM key, or a JWKS URL the store fetches).
 *
 * WHAT IS CHECKED: the signature (RS256/384/512, PS256 is not offered, ES256/384); `iss` and `sub` are
 * the client id; `aud` names this store's token endpoint (or its issuer); `exp` is in the future and
 * at most one hour away; `nbf`/`iat` are not in the future; `jti` was not seen before (replay) - kept
 * until the assertion would have expired anyway.
 *
 * A JWKS URL must be https; it is fetched with a short timeout, never following redirects, and kept
 * for an hour (and again when a `kid` is not in the copy, at most once a minute).
 *
 * @see ConfigboxOauthHelper::issueForMachineClient()
 */
class ConfigboxClientAssertion {

	const TYPE = 'urn:ietf:params:oauth:client-assertion-type:jwt-bearer';

	/** The algorithms accepted, and how openssl names their hash. */
	const ALGORITHMS = array(
		'RS256' => array('rsa', OPENSSL_ALGO_SHA256, 0),
		'RS384' => array('rsa', OPENSSL_ALGO_SHA384, 0),
		'RS512' => array('rsa', OPENSSL_ALGO_SHA512, 0),
		'ES256' => array('ec', OPENSSL_ALGO_SHA256, 32),
		'ES384' => array('ec', OPENSSL_ALGO_SHA384, 48),
	);

	const MAX_LIFETIME = 3600;
	const LEEWAY = 60;
	const JWKS_CACHE_SECONDS = 3600;

	/**
	 * Checks an assertion and answers the client it proves.
	 *
	 * @param string $assertion
	 * @param string $clientIdParam The client_id sent beside it, '' when none.
	 * @return object The client row
	 * @throws Exception "invalid_client: ..." for every failure
	 */
	public static function verify($assertion, $clientIdParam = '') {

		$parts = explode('.', (string) $assertion);

		if (count($parts) !== 3) {
			throw new Exception('invalid_client: the client assertion is not a signed JWT.');
		}

		$header = json_decode(self::b64($parts[0]), true);
		$claims = json_decode(self::b64($parts[1]), true);
		$signature = self::b64($parts[2]);

		if (!is_array($header) || !is_array($claims) || $signature === '') {
			throw new Exception('invalid_client: the client assertion cannot be read.');
		}

		$alg = isset($header['alg']) ? (string) $header['alg'] : '';

		if (!isset(self::ALGORITHMS[$alg])) {
			throw new Exception('invalid_client: the client assertion is signed with '.($alg !== '' ? $alg : 'no algorithm').'; this store takes '.implode(', ', array_keys(self::ALGORITHMS)).'.');
		}

		$clientId = isset($claims['iss']) ? (string) $claims['iss'] : '';

		if ($clientId === '' || !isset($claims['sub']) || (string) $claims['sub'] !== $clientId || ($clientIdParam !== '' && $clientIdParam !== $clientId)) {
			throw new Exception('invalid_client: iss and sub of the client assertion must both be the client id.');
		}

		$client = ConfigboxOauthHelper::getClient($clientId);

		if (!$client || (int) $client->revoked === 1 || (string) $client->auth_method !== 'private_key_jwt') {
			throw new Exception('invalid_client: this client does not sign in with a key.');
		}

		self::checkAudience($claims);
		self::checkTimes($claims);

		$key = self::getKey($client, isset($header['kid']) ? (string) $header['kid'] : '');
		$spec = self::ALGORITHMS[$alg];

		if ($spec[0] === 'ec') {
			$signature = self::ecdsaToDer($signature, $spec[2]);
		}

		$ok = openssl_verify($parts[0].'.'.$parts[1], $signature, $key, $spec[1]);

		if ($ok !== 1) {
			throw new Exception('invalid_client: the signature of the client assertion does not match the registered key.');
		}

		self::useJti($clientId, $claims);

		return $client;
	}

	/**
	 * @param array $claims
	 * @throws Exception
	 */
	protected static function checkAudience(array $claims) {

		$audiences = isset($claims['aud']) ? (array) $claims['aud'] : array();
		$ours = array(ConfigboxOauthHelper::getEndpoint('token'), ConfigboxOauthHelper::getIssuer(), rtrim(ConfigboxOauthHelper::getIssuer(), '/').'/');

		foreach ($audiences as $audience) {
			if (in_array((string) $audience, $ours, true)) {
				return;
			}
		}

		throw new Exception('invalid_client: the audience (aud) of the client assertion must be '.ConfigboxOauthHelper::getEndpoint('token').'.');
	}

	/**
	 * @param array $claims
	 * @throws Exception
	 */
	protected static function checkTimes(array $claims) {

		$now = time();

		if (!isset($claims['exp']) || !is_numeric($claims['exp']) || (int) $claims['exp'] < $now - self::LEEWAY) {
			throw new Exception('invalid_client: the client assertion has expired (exp).');
		}

		if ((int) $claims['exp'] > $now + self::MAX_LIFETIME + self::LEEWAY) {
			throw new Exception('invalid_client: the client assertion lives too long; exp may be at most one hour ahead.');
		}

		foreach (array('nbf', 'iat') as $claim) {
			if (isset($claims[$claim]) && is_numeric($claims[$claim]) && (int) $claims[$claim] > $now + self::LEEWAY) {
				throw new Exception('invalid_client: the client assertion is not valid yet ('.$claim.').');
			}
		}

		if (empty($claims['jti']) || !is_string($claims['jti'])) {
			throw new Exception('invalid_client: the client assertion needs a jti.');
		}
	}

	/**
	 * Remembers a jti; a second use is a replay.
	 *
	 * @param string $clientId
	 * @param array  $claims
	 * @throws Exception
	 */
	protected static function useJti($clientId, array $claims) {

		$db = KenedoPlatform::getDb();
		$key = hash('sha256', 'client-assertion:'.$clientId.':'.(string) $claims['jti']);

		try {
			$db->setPreparedQuery("INSERT INTO `#__cbx_idempotency_keys` (`scope_key`, `operation`, `result`, `created_at`) VALUES (?, 'oauth_client_assertion', NULL, ?)", array($key, gmdate('Y-m-d H:i:s')));
			$db->query();
		}
		catch (Exception $e) {
			throw new Exception('invalid_client: this client assertion was used already (jti).');
		}
	}

	// ================================================================================================
	// Keys
	// ================================================================================================

	/**
	 * The public key to check a client's assertions with.
	 *
	 * @param object $client
	 * @param string $kid
	 * @return OpenSSLAsymmetricKey|resource
	 * @throws Exception
	 */
	protected static function getKey($client, $kid) {

		if (trim((string) $client->public_key_pem) !== '') {
			$key = openssl_pkey_get_public((string) $client->public_key_pem);
			if ($key === false) {
				throw new Exception('invalid_client: the registered public key cannot be read.');
			}
			return $key;
		}

		if (trim((string) $client->jwks_url) === '') {
			throw new Exception('invalid_client: this client has no registered key.');
		}

		$jwks = self::getJwks($client, false);
		$jwk = self::pickJwk($jwks, $kid);

		if ($jwk === null && $kid !== '') {
			// A key the system rolled in since the last copy.
			$jwk = self::pickJwk(self::getJwks($client, true), $kid);
		}

		if ($jwk === null) {
			throw new Exception('invalid_client: no key '.($kid !== '' ? '"'.$kid.'" ' : '').'in the registered JWKS fits.');
		}

		$key = openssl_pkey_get_public(self::jwkToPem($jwk));

		if ($key === false) {
			throw new Exception('invalid_client: the key in the JWKS cannot be read.');
		}

		return $key;
	}

	/**
	 * @param array  $jwks
	 * @param string $kid
	 * @return array|null
	 */
	protected static function pickJwk(array $jwks, $kid) {

		$keys = isset($jwks['keys']) && is_array($jwks['keys']) ? $jwks['keys'] : array();
		$usable = array();

		foreach ($keys as $jwk) {
			if (!is_array($jwk) || !isset($jwk['kty']) || (isset($jwk['use']) && $jwk['use'] !== 'sig')) {
				continue;
			}
			if ($kid !== '' && isset($jwk['kid']) && (string) $jwk['kid'] === $kid) {
				return $jwk;
			}
			$usable[] = $jwk;
		}

		// Without a kid only a set of exactly one key is unambiguous.
		return ($kid === '' && count($usable) === 1) ? $usable[0] : null;
	}

	/**
	 * The client's JWKS, from the copy unless it is old (or $fresh and the copy is a minute old).
	 *
	 * @param object $client
	 * @param bool   $fresh
	 * @return array
	 * @throws Exception
	 */
	protected static function getJwks($client, $fresh) {

		$age = !empty($client->jwks_cached_at) ? time() - strtotime((string) $client->jwks_cached_at.' UTC') : PHP_INT_MAX;
		$cached = json_decode((string) $client->jwks_cache, true);

		if (is_array($cached) && ($fresh ? $age < 60 : $age < self::JWKS_CACHE_SECONDS)) {
			return $cached;
		}

		$jwks = self::fetchJwks((string) $client->jwks_url);

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__configbox_oauth_clients` SET `jwks_cache` = ?, `jwks_cached_at` = ? WHERE `client_id` = ?", array(json_encode($jwks), gmdate('Y-m-d H:i:s'), (string) $client->client_id));
		$db->query();

		return $jwks;
	}

	/**
	 * @param string $url
	 * @return array
	 * @throws Exception
	 */
	public static function fetchJwks($url) {

		if (!preg_match('#^https://[^\s<>"\']+$#i', $url)) {
			throw new Exception('invalid_client: the JWKS URL must be https.');
		}

		// Somewhere on the public internet only: a company admin types this address, and the store
		// fetching it must not be a way into the store's own network.
		try {
			$target = ConfigboxRemoteFileHelper::checkPublicUrl($url);
		}
		catch (Exception $e) {
			throw new Exception('invalid_client: the JWKS URL is not allowed. '.$e->getMessage());
		}

		$port = !empty($target['port']) ? (int) $target['port'] : 443;

		$handle = curl_init();
		curl_setopt_array($handle, array(
			CURLOPT_URL            => $url,
			CURLOPT_RESOLVE        => array($target['host'].':'.$port.':'.((strpos((string) $target['ip'], ':') !== false) ? '['.$target['ip'].']' : $target['ip'])),
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_FOLLOWLOCATION => false,
			CURLOPT_CONNECTTIMEOUT => 3,
			CURLOPT_TIMEOUT        => 5,
			CURLOPT_PROTOCOLS      => CURLPROTO_HTTPS,
			CURLOPT_HTTPHEADER     => array('Accept: application/json'),
		));
		$body = curl_exec($handle);
		$status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
		curl_close($handle);

		$jwks = ($body !== false && $status === 200 && strlen((string) $body) < 65536) ? json_decode((string) $body, true) : null;

		if (!is_array($jwks) || !isset($jwks['keys']) || !is_array($jwks['keys'])) {
			throw new Exception('invalid_client: the JWKS URL did not answer with a key set.');
		}

		return $jwks;
	}

	/**
	 * Checks what a company registers: a PEM public key (RSA of 2048 bits or more, or EC P-256/P-384),
	 * or an https JWKS URL that answers with at least one usable key.
	 *
	 * @param string $pem
	 * @param string $jwksUrl
	 * @return string '' when fine, else what is wrong
	 */
	public static function checkRegistration($pem, $jwksUrl) {

		$pem = trim((string) $pem);
		$jwksUrl = trim((string) $jwksUrl);

		if ($pem === '' && $jwksUrl === '') {
			return KText::_('MACHINE_ACCESS_KEY_MISSING', 'Paste the system\'s public key, or the address of its key set (JWKS).');
		}

		if ($pem !== '') {
			$key = openssl_pkey_get_public($pem);
			if ($key === false) {
				return KText::_('MACHINE_ACCESS_KEY_UNREADABLE', 'This is not a public key in PEM form (-----BEGIN PUBLIC KEY-----).');
			}
			$details = openssl_pkey_get_details($key);
			if ($details['type'] === OPENSSL_KEYTYPE_RSA && (int) $details['bits'] < 2048) {
				return KText::_('MACHINE_ACCESS_KEY_TOO_SHORT', 'An RSA key needs at least 2048 bits.');
			}
			if (!in_array($details['type'], array(OPENSSL_KEYTYPE_RSA, OPENSSL_KEYTYPE_EC), true)) {
				return KText::_('MACHINE_ACCESS_KEY_TYPE', 'Use an RSA or an EC (P-256, P-384) key.');
			}
			return '';
		}

		try {
			$jwks = self::fetchJwks($jwksUrl);
		}
		catch (Exception $e) {
			return KText::_('MACHINE_ACCESS_JWKS_UNREACHABLE', 'The key set could not be fetched from this https address.');
		}

		foreach ($jwks['keys'] as $jwk) {
			if (is_array($jwk) && in_array(isset($jwk['kty']) ? $jwk['kty'] : '', array('RSA', 'EC'), true) && openssl_pkey_get_public(self::jwkToPem($jwk)) !== false) {
				return '';
			}
		}

		return KText::_('MACHINE_ACCESS_JWKS_EMPTY', 'The key set has no RSA or EC key this store can use.');
	}

	/**
	 * A JWK (RSA, or EC P-256/P-384) as a PEM public key.
	 *
	 * @param array $jwk
	 * @return string '' when it is not a key this store can use
	 */
	public static function jwkToPem(array $jwk) {

		$kty = isset($jwk['kty']) ? (string) $jwk['kty'] : '';

		if ($kty === 'RSA' && isset($jwk['n'], $jwk['e'])) {
			$rsa = self::derSequence(self::derInteger(self::b64($jwk['n'])).self::derInteger(self::b64($jwk['e'])));
			$algorithm = self::derSequence("\x06\x09\x2a\x86\x48\x86\xf7\x0d\x01\x01\x01"."\x05\x00");
			return self::pem(self::derSequence($algorithm.self::derBitString($rsa)));
		}

		if ($kty === 'EC' && isset($jwk['crv'], $jwk['x'], $jwk['y'])) {
			$curves = array(
				'P-256' => "\x06\x08\x2a\x86\x48\xce\x3d\x03\x01\x07",
				'P-384' => "\x06\x05\x2b\x81\x04\x00\x22",
			);
			if (!isset($curves[$jwk['crv']])) {
				return '';
			}
			$algorithm = self::derSequence("\x06\x07\x2a\x86\x48\xce\x3d\x02\x01".$curves[$jwk['crv']]);
			$point = "\x04".self::b64($jwk['x']).self::b64($jwk['y']);
			return self::pem(self::derSequence($algorithm.self::derBitString($point)));
		}

		return '';
	}

	/**
	 * JOSE signs ECDSA as r||s; openssl wants the DER SEQUENCE of two INTEGERs.
	 *
	 * @param string $raw
	 * @param int    $size bytes per number
	 * @return string
	 */
	protected static function ecdsaToDer($raw, $size) {
		if (strlen($raw) !== 2 * $size) {
			return '';
		}
		return self::derSequence(self::derInteger(substr($raw, 0, $size)).self::derInteger(substr($raw, $size)));
	}

	protected static function derLength($length) {
		if ($length < 128) {
			return chr($length);
		}
		$bytes = ltrim(pack('N', $length), "\x00");
		return chr(0x80 | strlen($bytes)).$bytes;
	}

	protected static function derSequence($content) {
		return "\x30".self::derLength(strlen($content)).$content;
	}

	protected static function derInteger($bytes) {
		$bytes = ltrim($bytes, "\x00");
		if ($bytes === '' || ord($bytes[0]) > 0x7f) {
			$bytes = "\x00".$bytes;
		}
		return "\x02".self::derLength(strlen($bytes)).$bytes;
	}

	protected static function derBitString($bytes) {
		return "\x03".self::derLength(strlen($bytes) + 1)."\x00".$bytes;
	}

	protected static function pem($der) {
		return "-----BEGIN PUBLIC KEY-----\n".chunk_split(base64_encode($der), 64, "\n")."-----END PUBLIC KEY-----\n";
	}

	/**
	 * @param string $value base64url
	 * @return string
	 */
	protected static function b64($value) {
		$value = strtr((string) $value, '-_', '+/');
		$decoded = base64_decode($value.str_repeat('=', (4 - strlen($value) % 4) % 4), true);
		return ($decoded === false) ? '' : $decoded;
	}

}
