<?php
defined('CB_VALID_ENTRY') or die();

/**
 * THE one reader and one writer of a payment method's provider-settings blob.
 *
 * Everything that touches provider settings goes through here — the admin form's save, the
 * registry's read for providers, the test seeding task — so the rules cannot drift apart:
 *
 * - The blob is ini lines `key="value"` in the method row's `params` column (unchanged format,
 *   so pre-existing blobs and the legacy connector path stay compatible).
 * - Fields the provider declares as `secret` are ENCRYPTED at rest (ConfigboxSecretStore) and
 *   decrypted only on the provider-facing read. A value without the mark of the encryption is read
 *   as it is and encrypted on the next write.
 * - A blank submitted secret means UNCHANGED (the form never echoes stored secrets), any other
 *   submitted value replaces.
 *
 * @see docs/technical/com_configbox_payments.md §15b
 */
class ConfigboxProviderSettings {

	/**
	 * Builds the blob to store from submitted pairs.
	 *
	 * @param string $providerKey which provider's field declarations govern types
	 * @param array  $pairs       submitted setting => value ('' for an untouched secret)
	 * @param string $storedBlob  the record's current blob (source of kept secrets)
	 * @return string the ini blob to store, secrets encrypted
	 */
	public static function buildBlob($providerKey, $pairs, $storedBlob = '') {
		return self::buildBlobFromFields(ConfigboxPaymentRegistry::getProvider($providerKey)->getConfigFields(), $pairs, $storedBlob);
	}

	/**
	 * The same, from field declarations rather than a payment provider key - so any registry that
	 * declares its settings the same way (the part sources) stores them the same way: one blob
	 * format, one place where secrets get encrypted and blank secrets keep their stored value.
	 *
	 * @param array[] $fields     the declarations, each with name and type
	 * @param array   $pairs      submitted setting => value ('' for an untouched secret)
	 * @param string  $storedBlob the record's current blob (source of kept secrets)
	 * @return string the ini blob to store, secrets encrypted
	 */
	/** What a double quote inside a value is written as - an ini string ends at a bare one. */
	const QUOTE_SENTINEL = '{dq}';

	/**
	 * The blob's pairs, quotes restored.
	 *
	 * @param string $blob
	 * @return string[]
	 */
	public static function parseBlob($blob) {

		// PHP warns about a text that is no ini text, and a host may make an error page of a warning. An own handler
		// rather than @: CBX's log notes silenced messages of its own files too. The log says it below, without the
		// text: there are secrets in it.
		set_error_handler(static function () { return true; });

		try {
			$pairs = parse_ini_string((string) $blob, false, INI_SCANNER_RAW);
		}
		finally {
			restore_error_handler();
		}

		if ($pairs === false) {
			KLog::log('Stored connection settings could not be read: they are no ini text. They count as empty; saving them again repairs it.', 'warning');
			$pairs = array();
		}

		foreach ($pairs as $key => $value) {
			if (is_string($value) && strpos($value, self::QUOTE_SENTINEL) !== false) {
				$pairs[$key] = str_replace(self::QUOTE_SENTINEL, '"', $value);
			}
		}

		return $pairs;

	}

	public static function buildBlobFromFields(array $fields, $pairs, $storedBlob = '') {

		$stored = new KStorage(self::parseBlob($storedBlob));

		$lines = array();
		foreach ($fields as $field) {
			if (($field['type'] ?? '') === 'info') {
				continue;
			}
			$name = $field['name'];
			$value = isset($pairs[$name]) ? (string) $pairs[$name] : '';

			// The blob is LINE-oriented ini: a newline inside a value starts what parses as another
			// key - as in a pasted API key with a trailing newline. No provider setting legitimately
			// contains control characters, so they are stripped rather than escaped; the trim eats
			// the copy-paste whitespace that otherwise breaks credentials invisibly.
			$value = trim(preg_replace('/[\x00-\x1F\x7F]/', '', $value));

			// Closed choice sets stay closed: a select/toggle value outside the declared choices
			// (a tampered POST - the form cannot produce one) falls back to the stored value when
			// that is still a member, else to the declared default. Never stored, always logged.
			$type = $field['type'] ?? 'text';
			if (($type === 'select' && isset($field['choices'])) || $type === 'toggle') {
				$allowed = ($type === 'toggle') ? array('0', '1') : array_map('strval', array_keys((array) $field['choices']));
				if (!in_array($value, $allowed, true)) {
					$storedValue = (string) $stored->get($name, '');
					$fallback = in_array($storedValue, $allowed, true) ? $storedValue : (string) ($field['default'] ?? '');
					KLog::log('Provider settings: value "'.$value.'" for '.$name
						.' is not among the declared choices - stored "'.$fallback.'" instead', 'warning', '', 'payments');
					$value = $fallback;
				}
			}

			if ($type === 'secret') {
				// The form never posts a stored secret, only '' for "unchanged" - but a record read
				// back carries the PRESENCE FLAG '1' in the secret's place (readBlobForFormFields),
				// and the entity API seeds a partial update with the record it read. Without this,
				// an API update that touched any other setting turned every stored token into "1".
				if ($value === '' || ($value === '1' && (string) $stored->get($name, '') !== '')) {
					// Unchanged: carry the stored value forward AS STORED (already-encrypted stays
					// encrypted; anything else gets encrypted right here).
					$value = (string) $stored->get($name, '');
				}
				$value = ConfigboxSecretStore::encrypt($value);
			}

			// A double quote inside a value would end the ini string early. It used to be dropped,
			// which silently broke any value that IS JSON - a REST source's body template. Now it
			// travels as a sentinel and comes back on read.
			$lines[] = $name.'="'.str_replace('"', self::QUOTE_SENTINEL, $value).'"';
		}

		return implode("\n", $lines);

	}

	/**
	 * The blob as providers consume it: parsed, secrets DECRYPTED.
	 *
	 * @param string $blob
	 * @return KStorage
	 */
	public static function readBlob($blob) {

		$pairs = self::parseBlob($blob);

		foreach ($pairs as $key => $value) {
			if (ConfigboxSecretStore::isEncrypted($value)) {
				$pairs[$key] = ConfigboxSecretStore::decrypt($value);
			}
		}

		return new KStorage($pairs);

	}

	/**
	 * The blob for FORM rendering: parsed, with each secret field reduced to a presence flag
	 * ('1' stored, '' empty) — the form learns THAT a secret exists, never WHAT it is.
	 *
	 * @param string $blob
	 * @param string $providerKey whose field declarations decide which keys are secrets
	 * @return KStorage
	 */
	public static function readBlobForForm($blob, $providerKey) {

		try {
			$fields = ConfigboxPaymentRegistry::getProvider($providerKey)->getConfigFields();
		}
		catch (Exception $e) {
			return new KStorage(self::parseBlob($blob));
		}

		return self::readBlobForFormFromFields($blob, $fields);

	}

	/**
	 * The same, from field declarations.
	 *
	 * @param string $blob
	 * @param array[] $fields
	 * @return KStorage
	 */
	public static function readBlobForFormFromFields($blob, array $fields) {

		$pairs = self::parseBlob($blob);

		foreach ($fields as $field) {
			if (($field['type'] ?? '') === 'secret') {
				$name = $field['name'];
				// The form learns THAT a secret is stored, never WHAT it is.
				$pairs[$name] = (isset($pairs[$name]) && (string) $pairs[$name] !== '') ? '1' : '';
			}
		}

		return new KStorage($pairs);

	}

}
