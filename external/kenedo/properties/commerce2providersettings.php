<?php
defined('CB_VALID_ENTRY') or die();

/**
 * KenedoPropertyCommerce2providersettings — the admin form field for a payment provider's per-shop config.
 *
 * Modern equivalent of the legacy `paymentmethodparams` property, for the Commerce 2 pluggable providers:
 * on save it harvests the chosen provider's getSettingKeys() from POST into a JSON blob (stored in
 * cbx_payment_provider.settings); on render (tmpl/commerce2providersettings.php) it loads the provider's own
 * settings.php partial so each provider shows its own fields (Stripe keys, bank details, …).
 *
 * A provider must be saved first (so provider_key is set) before its specific settings appear — same UX as
 * the legacy connector params.
 */
class KenedoPropertyCommerce2providersettings extends KenedoProperty {

	/** @var KStorage decoded settings, set by the template for the provider's settings.php to read. */
	public $settings;

	/** The settings are the provider's credentials: never in the form's data-record attribute. */
	public function redactRecordForClient($record) {
		if (isset($record->{$this->propertyName})) {
			$record->{$this->propertyName} = '';
		}
	}

	/**
	 * Harvest the selected provider's setting keys from the request into a JSON blob. Only keys the provider
	 * declares are stored (so a crafted POST can't inject arbitrary settings).
	 *
	 * Only what the request CARRIES changes anything: the stored settings (same provider only) are the
	 * base, a `settings` object (an API write, or the current record the entity API seeds the request
	 * with) is laid over them, then every declared key the request carries (the form's inputs). A
	 * request that carries none of them - an API update of the title - leaves the settings as they are;
	 * until 2026-12-13 it wrote every key as '' and wiped the provider's credentials. Secrets: a blank
	 * one keeps the stored value (Commerce2ProviderSecrets::merge(), in the model's prepareForStorage()).
	 *
	 * @param object $data
	 */
	function getDataFromRequest(&$data) {

		if (empty($data->provider_key)) {
			return;
		}

		$provider = Commerce2PaymentProviderRegistry::getProvider($data->provider_key);
		if (!$provider) {
			return;
		}

		$keys = $provider->getSettingKeys();
		$carried = false;
		$values = array();

		$recordId = !empty($data->id) ? (int) $data->id : KRequest::getInt('id', 0);
		if ($recordId) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `provider_key`, `settings` FROM `#__cbx_payment_provider` WHERE `id` = :id", array('id' => $recordId));
			$row = $db->loadObject();
			if ($row && (string) $row->provider_key === (string) $data->provider_key) {
				$stored = json_decode((string) $row->settings, true);
				$values = is_array($stored) ? $stored : array();
			}
		}

		$sent = KRequest::getVar($this->propertyName, null, 'METHOD', 'raw');
		if (is_string($sent) && $sent !== '') {
			$sent = json_decode($sent, true);
		}
		if (is_array($sent)) {
			$carried = true;
			foreach ($sent as $key => $value) {
				if (is_scalar($value) || $value === null) {
					$values[$key] = (string) $value;
				}
			}
		}

		foreach ($keys as $key) {
			if (KRequest::getVar($key, null, 'METHOD', 'raw') !== null) {
				$carried = true;
				$values[$key] = KRequest::getString($key, '');
			}
		}

		if ($carried == false) {
			return;
		}

		$data->{$this->propertyName} = json_encode(array_intersect_key($values, array_flip($keys)), JSON_UNESCAPED_SLASHES);
	}

}
