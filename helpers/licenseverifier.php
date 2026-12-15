<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Layer 1 of the licence (spec §4.1): checks a signed entitlement or nudge (a compact JWS, EdDSA)
 * and nothing else. Everything around it - storage, refresh, notices - is ConfigboxLicense.
 *
 * PLAINTEXT UNTIL PHASE 5 of the spec moves this into the encoded ConfigboxAddonHelper; from then on
 * this class only delegates. Any gate in plaintext PHP is a fence, not a lock (decision D1): the
 * signature stops forged entitlements, the contract stops a determined edit.
 *
 * Only signed tokens change state. A token that fails here is discarded and logged by the caller;
 * the stored one stays.
 */
class ConfigboxLicenseVerifier {

	/** The header `typ` of an entitlement. */
	const TYP_ENTITLEMENT = 'cbx-entitlement+jwt';

	/** The header `typ` of a nudge. */
	const TYP_NUDGE = 'cbx-nudge+jwt';

	/** Clock skew allowed on `nbf` and `iat`, seconds. */
	const CLOCK_SKEW = 300;

	/** The test key pair's id, as the development mock signs with it. */
	const TEST_KID = 'test-2026-12';

	/** @var string|null Why the last verify() refused, for the log and the licence screen. */
	protected static $lastError = null;

	/**
	 * Checks the signature, the header and the claims of a compact JWS.
	 *
	 * @param string $jws
	 * @param array $expect Optional: typ (default entitlement), aud, host, nonce, minIat
	 * @return array|null The payload, or null (see getLastError())
	 */
	public static function verify($jws, array $expect = array()) {

		self::$lastError = null;

		// Phase 5 (decision D1): the encoded engine verifies. An engine from before it has no
		// verifyJws(), and this plaintext copy stands in.
		if (self::engineVerifies()) {
			$payload = ConfigboxAddonHelper::verifyJws($jws, $expect);
			if ($payload === null) {
				self::$lastError = (string) ConfigboxAddonHelper::getLastError();
			}
			return $payload;
		}

		$parts = explode('.', trim((string) $jws));

		if (count($parts) !== 3) {
			return self::fail('MALFORMED', 'The token does not have three parts.');
		}

		$header = json_decode((string) self::base64UrlDecode($parts[0]), true);
		$payload = json_decode((string) self::base64UrlDecode($parts[1]), true);
		$signature = self::base64UrlDecode($parts[2]);

		if (!is_array($header) || !is_array($payload) || $signature === false) {
			return self::fail('MALFORMED', 'The token cannot be decoded.');
		}

		if (!isset($header['alg']) || $header['alg'] !== 'EdDSA') {
			return self::fail('BAD_ALG', 'The token is not signed with EdDSA.');
		}

		$typ = isset($expect['typ']) ? $expect['typ'] : self::TYP_ENTITLEMENT;

		if (!isset($header['typ']) || $header['typ'] !== $typ) {
			return self::fail('BAD_TYP', 'The token is not a '.$typ.'.');
		}

		$kid = isset($header['kid']) ? (string) $header['kid'] : '';
		$key = self::getPublicKey($kid);

		if ($key === null) {
			return self::fail('UNKNOWN_KID', 'The token is signed with a key this version does not know ("'.$kid.'").');
		}

		if (!ConfigboxAgentSignature::verifyEd25519($parts[0].'.'.$parts[1], $signature, $key)) {
			return self::fail('BAD_SIGNATURE', 'The signature of the token is not valid.');
		}

		// A token of the TEST key is development data: it must say so itself, so a test token can
		// never pass for a real one even where the test key is accepted.
		if ($kid === self::TEST_KID && (!isset($payload['env']) || $payload['env'] !== 'test')) {
			return self::fail('TEST_KEY_WITHOUT_ENV', 'A token signed with the test key must carry "env": "test".');
		}

		$now = time();

		if (isset($payload['nbf']) && (int) $payload['nbf'] > $now + self::CLOCK_SKEW) {
			return self::fail('NOT_YET_VALID', 'The token is not valid yet (nbf in the future).');
		}

		if (isset($expect['aud']) && (!isset($payload['aud']) || (string) $payload['aud'] !== (string) $expect['aud'])) {
			return self::fail('BAD_AUD', 'The token was issued for another installation.');
		}

		if (isset($expect['host'])) {
			$host = isset($payload['domain']['host']) ? strtolower((string) $payload['domain']['host']) : '';
			if ($host !== strtolower((string) $expect['host'])) {
				return self::fail('BAD_HOST', 'The token was issued for another address ("'.$host.'").');
			}
		}

		if (isset($expect['nonce']) && (!isset($payload['nonce']) || !hash_equals((string) $expect['nonce'], (string) $payload['nonce']))) {
			return self::fail('BAD_NONCE', 'The token does not answer this request (nonce).');
		}

		if (isset($expect['minIat']) && (!isset($payload['iat']) || (int) $payload['iat'] < (int) $expect['minIat'])) {
			return self::fail('OLDER_THAN_STORED', 'The token is older than the one already stored.');
		}

		return $payload;
	}

	/**
	 * @return bool Whether the encoded engine carries the trusted check (ConfigboxAddonHelper::verifyJws)
	 */
	public static function engineVerifies() {
		return class_exists('ConfigboxAddonHelper') && method_exists('ConfigboxAddonHelper', 'verifyJws');
	}

	/**
	 * @return string|null CODE: message of the last refusal
	 */
	public static function getLastError() {
		return self::$lastError;
	}

	/**
	 * @param string $kid
	 * @return string|null raw 32-byte key
	 */
	protected static function getPublicKey($kid) {

		$keys = ConfigboxLicenceKeys::KEYS;

		if ($kid !== '' && isset($keys[$kid])) {
			$key = self::base64UrlDecode($keys[$kid]);
			return (is_string($key) && strlen($key) === 32) ? $key : null;
		}

		if ($kid === self::TEST_KID) {
			return self::getTestKey();
		}

		return null;
	}

	/**
	 * The development mock's public key - only on a development host, only with the development
	 * mode switched on (`configbox:licence:dev-install`), and only where the mock's files exist:
	 * build/ is removed from every release package, so a shipped install never has it.
	 *
	 * @return string|null raw 32-byte key
	 */
	public static function getTestKey() {

		if (!ConfigboxLicense::isDevModeOn()) {
			return null;
		}

		$file = KenedoPlatform::p()->getComponentDir('com_configbox').'/build/licence-mock/keys.php';

		if (!is_file($file)) {
			return null;
		}

		$keys = include $file;

		if (!is_array($keys) || empty($keys['public'])) {
			return null;
		}

		$key = self::base64UrlDecode($keys['public']);

		return (is_string($key) && strlen($key) === 32) ? $key : null;
	}

	/**
	 * The payload of a JWS WITHOUT checking anything - for showing what a refused token said.
	 *
	 * @param string $jws
	 * @return array|null
	 */
	public static function peek($jws) {
		$parts = explode('.', trim((string) $jws));
		if (count($parts) !== 3) {
			return null;
		}
		$payload = json_decode((string) self::base64UrlDecode($parts[1]), true);
		return is_array($payload) ? $payload : null;
	}

	/**
	 * @param string $data
	 * @return string|false
	 */
	public static function base64UrlDecode($data) {
		$data = strtr((string) $data, '-_', '+/');
		$pad = strlen($data) % 4;
		if ($pad) {
			$data .= str_repeat('=', 4 - $pad);
		}
		return base64_decode($data, true);
	}

	/**
	 * @param string $data
	 * @return string
	 */
	public static function base64UrlEncode($data) {
		return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
	}

	/**
	 * @param string $code
	 * @param string $message
	 * @return null
	 */
	protected static function fail($code, $message) {
		self::$lastError = $code.': '.$message;
		return null;
	}

}
