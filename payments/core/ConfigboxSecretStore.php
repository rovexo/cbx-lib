<?php
defined('CB_VALID_ENTRY') or die();

/**
 * At-rest encryption for stored credentials (payments docs §15b).
 *
 * Sodium secretbox (XSalsa20-Poly1305 — authenticated, nonce-misuse-visible), with a key DERIVED
 * from the host platform's secret: a database dump alone cannot decrypt what it holds; it takes
 * the config file too. Where a platform exposes no secret (a bare standalone install), a
 * generated key is kept in the system-vars store — weaker (same-DB key), still better than
 * plaintext against casual reads, and the limitation is documented rather than hidden.
 *
 * Values are self-describing: `enc:v1:<base64(nonce.box)>`. Anything without the prefix reads as
 * plaintext — that is the migration story (pre-encryption blobs keep working; the next save
 * through the settings builder encrypts) and the test-fixture story (seeds may write plaintext).
 */
class ConfigboxSecretStore {

	const PREFIX = 'enc:v1:';

	protected static $key = null;

	public static function encrypt($plaintext) {

		if ($plaintext === '' || strpos($plaintext, self::PREFIX) === 0) {
			return $plaintext; // empty stays empty; never double-encrypt
		}

		$nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
		$box = sodium_crypto_secretbox($plaintext, $nonce, self::key());

		return self::PREFIX.base64_encode($nonce.$box);

	}

	public static function decrypt($stored) {

		if (self::isEncrypted($stored) == false) {
			return $stored; // plaintext tolerance — the migration and fixture path
		}

		$raw = base64_decode(substr($stored, strlen(self::PREFIX)), true);
		if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
			KLog::log('SecretStore: undecodable ciphertext encountered', 'error', '', 'payments');
			return '';
		}

		$nonce = substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
		$box = substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
		$plain = sodium_crypto_secretbox_open($box, $nonce, self::key());

		if ($plain === false) {
			// Wrong key (site secret changed?) or tampering — either way, say so loudly in the log
			// and answer empty rather than handing ciphertext to a PSP client.
			KLog::log('SecretStore: decryption failed — site secret changed, or the value was tampered with', 'error', '', 'payments');
			return '';
		}

		return $plain;

	}

	public static function isEncrypted($value) {
		return is_string($value) && strpos($value, self::PREFIX) === 0;
	}

	/**
	 * A key of its own for another purpose (hashing backup codes, making passkey user handles), derived
	 * from the same key - so it is as strong as the encryption, and knowing one purpose's key does not
	 * give another's.
	 *
	 * @param string $context What it is for, e.g. 'signin-backup-codes'
	 * @return string 32 bytes
	 */
	public static function deriveKey($context) {
		return sodium_crypto_generichash((string) $context, self::key(), 32);
	}

	/** The derived key, cached per request. */
	protected static function key() {

		if (self::$key !== null) {
			return self::$key;
		}

		self::$key = self::keyFromSecret(self::getCurrentSecret());
		return self::$key;

	}

	/**
	 * The secret the key is derived from: the platform's (Joomla's `$secret` in configuration.php), or the
	 * generated one in the system-vars store where the platform has none.
	 *
	 * @return string
	 */
	public static function getCurrentSecret() {

		$platform = KenedoPlatform::p();
		$secret = method_exists($platform, 'getSecret') ? (string) $platform->getSecret() : '';

		if ($secret === '') {
			// No platform secret: a generated key in the system-vars store (see class docblock).
			$secret = (string) ConfigboxSystemVars::getVar('cbx_secret_store_key');
			if ($secret === '') {
				$secret = bin2hex(random_bytes(32));
				ConfigboxSystemVars::setVar('cbx_secret_store_key', $secret);
			}
		}

		return $secret;
	}

	/**
	 * The encryption key a site secret gives - for re-encrypting after the site secret changed
	 * (configbox:secrets:rotate), where the old key is needed next to the current one.
	 *
	 * @param string $secret
	 * @return string 32 bytes
	 */
	public static function keyFromSecret($secret) {
		return sodium_crypto_generichash((string) $secret, 'cbx-provider-secrets', SODIUM_CRYPTO_SECRETBOX_KEYBYTES);
	}

	/**
	 * Decrypts with a given key. Unlike decrypt(), it logs nothing and answers null on failure - the
	 * rotation tries the old key and the current one in turn.
	 *
	 * @param string $stored `enc:v1:...`
	 * @param string $key
	 * @return string|null
	 */
	public static function decryptWithKey($stored, $key) {

		if (self::isEncrypted($stored) == false) {
			return null;
		}

		$raw = base64_decode(substr($stored, strlen(self::PREFIX)), true);
		if ($raw === false || strlen($raw) <= SODIUM_CRYPTO_SECRETBOX_NONCEBYTES) {
			return null;
		}

		$plain = sodium_crypto_secretbox_open(substr($raw, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), substr($raw, 0, SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $key);

		return ($plain === false) ? null : $plain;
	}

	/**
	 * Encrypts with a given key (a fresh nonce every time).
	 *
	 * @param string $plaintext
	 * @param string $key
	 * @return string `enc:v1:...`
	 */
	public static function encryptWithKey($plaintext, $key) {
		$nonce = random_bytes(SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
		return self::PREFIX.base64_encode($nonce.sodium_crypto_secretbox((string) $plaintext, $nonce, $key));
	}

	/** Forget the cached key (after the site secret changed in the same process, and for tests). */
	public static function flushKey() {
		self::$key = null;
	}

}
