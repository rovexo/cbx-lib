<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Time-based one-time passwords (RFC 6238 on RFC 4226): HMAC-SHA1, 6 digits, 30-second steps - what
 * Google Authenticator, Microsoft Authenticator, 1Password and the others use by default.
 *
 * Used by ConfigBox's own factor store (ConfigboxSignInFactorStore) on the platforms that have no
 * factor store of their own. Joomla checks codes with its own Totp class instead.
 *
 * @see docs/technical/com_configbox_account_security.md
 */
class ConfigboxTotp {

	const DIGITS = 6;
	const PERIOD = 30;

	/** Steps before and after the current one that still count (clocks of phones drift) */
	const WINDOW = 1;

	const BASE32_ALPHABET = 'ABCDEFGHIJKLMNOPQRSTUVWXYZ234567';

	/**
	 * @return string A new secret, base32 (32 characters = 160 bits, the size RFC 4226 recommends)
	 */
	public static function generateSecret() {
		return self::base32Encode(random_bytes(20));
	}

	/**
	 * @param string $secret base32
	 * @param int    $step   The time step (unix time / 30)
	 * @return string The code of that step, zero-padded
	 */
	public static function getCode($secret, $step) {

		$key = self::base32Decode($secret);
		$counter = pack('N2', ($step >> 32) & 0xFFFFFFFF, $step & 0xFFFFFFFF);
		$hash = hash_hmac('sha1', $counter, $key, true);
		$offset = ord($hash[19]) & 0x0F;
		$value = ((ord($hash[$offset]) & 0x7F) << 24) | (ord($hash[$offset + 1]) << 16) | (ord($hash[$offset + 2]) << 8) | ord($hash[$offset + 3]);

		return str_pad((string) ($value % (10 ** self::DIGITS)), self::DIGITS, '0', STR_PAD_LEFT);
	}

	/**
	 * @param int|null $time unix time, null = now
	 * @return int
	 */
	public static function getStep($time = null) {
		return (int) floor((($time === null) ? time() : $time) / self::PERIOD);
	}

	/**
	 * Checks a code against the steps around now.
	 *
	 * @param string   $secret   base32
	 * @param string   $code     What the user typed (spaces and the like are ignored)
	 * @param int      $lastStep The step of the last code accepted for this secret: that code and
	 *                           older ones are refused, so an overheard code cannot be used again
	 * @param int|null $time     unix time, null = now
	 * @return int The step the code belongs to, 0 when it is wrong
	 */
	public static function verify($secret, $code, $lastStep = 0, $time = null) {

		$code = preg_replace('/\D/', '', (string) $code);

		if (strlen($code) !== self::DIGITS || $secret === '') {
			return 0;
		}

		$now = self::getStep($time);

		for ($step = $now - self::WINDOW; $step <= $now + self::WINDOW; $step++) {
			if ($step > (int) $lastStep && hash_equals(self::getCode($secret, $step), $code)) {
				return $step;
			}
		}

		return 0;
	}

	/**
	 * @param string $accountLabel What the app shows (the e-mail address)
	 * @param string $issuer       The store's name
	 * @param string $secret       base32
	 * @return string otpauth:// URI for the QR code
	 */
	public static function getUri($accountLabel, $issuer, $secret) {

		$issuer = trim(str_replace(':', ' ', (string) $issuer));
		$label = trim(str_replace(':', ' ', (string) $accountLabel));
		$path = ($issuer !== '') ? rawurlencode($issuer).':'.rawurlencode($label) : rawurlencode($label);

		return 'otpauth://totp/'.$path.'?secret='.rawurlencode($secret).(($issuer !== '') ? '&issuer='.rawurlencode($issuer) : '');
	}

	/**
	 * @param string $bytes
	 * @return string base32 without padding
	 */
	public static function base32Encode($bytes) {

		$bits = '';
		foreach (str_split($bytes) as $char) {
			$bits .= str_pad(decbin(ord($char)), 8, '0', STR_PAD_LEFT);
		}

		$out = '';
		foreach (str_split($bits, 5) as $chunk) {
			$out .= self::BASE32_ALPHABET[bindec(str_pad($chunk, 5, '0'))];
		}

		return $out;
	}

	/**
	 * @param string $text base32, case and spaces and padding ignored
	 * @return string bytes ('' for text that is not base32)
	 */
	public static function base32Decode($text) {

		$text = strtoupper(preg_replace('/[\s=]/', '', (string) $text));
		$bits = '';

		if ($text === '') {
			return '';
		}

		foreach (str_split($text) as $char) {
			$value = strpos(self::BASE32_ALPHABET, $char);
			if ($value === false) {
				return '';
			}
			$bits .= str_pad(decbin($value), 5, '0', STR_PAD_LEFT);
		}

		$out = '';
		foreach (str_split($bits, 8) as $byte) {
			if (strlen($byte) === 8) {
				$out .= chr(bindec($byte));
			}
		}

		return $out;
	}

}
