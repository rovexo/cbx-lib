<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The secret settings of the Commerce 2 payment providers (API keys, client secrets, webhook secrets).
 *
 * They are write-only, like the classic providers' `secret` fields (ConfigboxProviderSettings):
 *
 * - **Stored encrypted** (ConfigboxSecretStore) in cbx_payment_provider.settings - merge(), called from
 *   ConfigboxModelPaymentProvider::prepareForStorage(), so form saves and entity API writes both pass.
 *   A value without the mark of the encryption is read as it is and encrypted on the next save.
 * - **Decrypted in one place only**, Commerce2PaymentService::settingsOf(), the provider-facing read.
 * - **Never echoed.** The form gets the setting blanked (forForm()) and shows "Stored - ends in ‧‧‧‧1234"
 *   with a Replace button (renderField()); the record API leaves `settings` out (apiSensitive).
 * - **A blank submit keeps the stored value** - so saving the form untouched changes nothing.
 *
 * A provider names its secrets with getSecretSettingKeys() (Commerce2PaymentProviderBase answers none).
 */
class Commerce2ProviderSecrets {

	/**
	 * @param Commerce2PaymentProvider|null $provider
	 * @return string[]
	 */
	public static function getSecretKeys($provider) {
		if ($provider && method_exists($provider, 'getSecretSettingKeys')) {
			return array_values((array) $provider->getSecretSettingKeys());
		}
		return array();
	}

	/**
	 * The settings JSON to store: a blank secret keeps the stored one (only when the record keeps its
	 * provider - another provider's secret is never carried over), every secret encrypted.
	 *
	 * @param string $providerKey
	 * @param string $submittedJson the settings as the form or the API sent them
	 * @param int    $recordId      0 for a new record
	 * @return string
	 */
	public static function merge($providerKey, $submittedJson, $recordId) {

		$provider = Commerce2PaymentProviderRegistry::getProvider($providerKey);
		$secretKeys = self::getSecretKeys($provider);

		$submitted = json_decode((string) $submittedJson, true);
		if (!is_array($submitted) || !$secretKeys) {
			return $submittedJson;
		}

		$stored = array();
		if ($recordId) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `provider_key`, `settings` FROM `#__cbx_payment_provider` WHERE `id` = :id", array('id' => (int) $recordId));
			$row = $db->loadObject();
			if ($row && (string) $row->provider_key === (string) $providerKey) {
				$decoded = json_decode((string) $row->settings, true);
				$stored = is_array($decoded) ? $decoded : array();
			}
		}

		foreach ($secretKeys as $key) {
			$value = isset($submitted[$key]) ? trim((string) $submitted[$key]) : '';
			if ($value === '') {
				$value = isset($stored[$key]) ? (string) $stored[$key] : '';
			}
			$submitted[$key] = ConfigboxSecretStore::encrypt($value);
		}

		return json_encode($submitted, JSON_UNESCAPED_SLASHES);
	}

	/**
	 * Every encrypted value decrypted - for the provider-facing read only.
	 *
	 * @param array $values
	 * @return array
	 */
	public static function decryptAll(array $values) {
		foreach ($values as $key => $value) {
			if (ConfigboxSecretStore::isEncrypted($value)) {
				$values[$key] = ConfigboxSecretStore::decrypt($value);
			}
		}
		return $values;
	}

	/**
	 * The stored settings as the form may see them: every secret blanked, and what the form says about
	 * each stored one.
	 *
	 * @param Commerce2PaymentProvider|null $provider
	 * @param array $stored the decoded settings JSON (secrets encrypted or, from before, plain)
	 * @return array array(array $settingsWithoutSecrets, array $secretState key => null (none stored) | '' (stored) | '1234' (stored, its ending))
	 */
	public static function forForm($provider, array $stored) {
		$state = array();
		foreach (self::getSecretKeys($provider) as $key) {
			$plain = isset($stored[$key]) ? (string) ConfigboxSecretStore::decrypt((string) $stored[$key]) : '';
			$state[$key] = ($plain === '') ? null : self::ending($plain);
			$stored[$key] = '';
		}
		return array($stored, $state);
	}

	/**
	 * @param string $plain
	 * @return string the last four characters, or '' for a short secret
	 */
	public static function ending($plain) {
		return KenedoPropertySecret::getEnding($plain);
	}

	/**
	 * One secret field, built like the form's own fields (.cb-field > .property-label + .property-body),
	 * its input part the secret property type's (KenedoPropertySecret::renderSecretInput()), so it
	 * behaves like every other secret field: "Stored - ends in ‧‧‧‧1234" and Replace.
	 *
	 * @param string      $id
	 * @param string      $name     the setting key (the input's name)
	 * @param string      $label    already translated
	 * @param string|null $state    forForm()'s state for this key
	 * @param bool        $required
	 * @param string      $help     already translated
	 * @return string
	 */
	public static function renderField($id, $name, $label, $state, $required = false, $help = '') {

		$html = '<div class="cb-field property-type-secret property-name-'.hsc($name).'">';
		$html .= '<div class="property-label"><label for="'.hsc($id).'">'.hsc($label).($required ? ' *' : '').'</label></div>';
		$html .= '<div class="property-body">';
		$html .= KenedoPropertySecret::renderSecretInput($id, $name, $state);

		if ($help !== '') {
			$html .= '<div class="form-text">'.hsc($help).'</div>';
		}

		return $html.'</div></div>';
	}

}
