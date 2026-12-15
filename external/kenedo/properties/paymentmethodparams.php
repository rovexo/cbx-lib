<?php
defined('CB_VALID_ENTRY') or die();

class KenedoPropertyPaymentmethodparams extends KenedoProperty {

	/**
	 * @var KStorage data containing payment method parameters
	 */
	public $settings;

	/**
	 * The params blob holds PSP credentials — new-style provider secrets AND legacy connector
	 * settings alike. The client-side change tracker has no use for the values, so the serialized
	 * record carries none of them.
	 */
	public function redactRecordForClient($record) {
		if (isset($record->{$this->propertyName})) {
			$record->{$this->propertyName} = '';
		}
	}

	/**
	 * The record's stored blob as it is in the database (secrets encrypted) - for
	 * ConfigboxPaymentSecrets::renderConnectorSecretInput(), which shows a stored secret's ending only.
	 *
	 * @return string
	 */
	public function getStoredBlob() {
		return (is_object($this->data) && isset($this->data->{$this->propertyName})) ? (string) $this->data->{$this->propertyName} : '';
	}

	/**
	 * Gets the request data coming from the selected PSP provider
	 * @param $data
	 */
	function getDataFromRequest( &$data ) {

		// New-style provider: the blob builds through ConfigboxProviderSettings — the ONE place
		// that knows the rules (secrets encrypted at rest, blank secret keeps the stored value).
		// The per-field form rows are providersetting properties; this property stays the writer.
		if (!empty($data->provider)) {

			$fields = array();
			try {
				$fields = ConfigboxPaymentRegistry::getProvider($data->provider)->getConfigFields();
			}
			catch (Exception $e) {
				KLog::log('Payment method form: unknown provider "'.$data->provider.'"', 'error', '', 'payments');
				return;
			}

			// Partial-update guard, same as the legacy path: only rebuild when the request
			// actually carries the provider's fields.
			$anySettingPresent = false;
			foreach ($fields as $field) {
				if (($field['type'] ?? '') !== 'info' && KRequest::getVar('psetting_'.$data->provider.'_'.$field['name'], null) !== null) {
					$anySettingPresent = true;
					break;
				}
			}
			if (!$anySettingPresent) {
				// A raw blob (the partial-update seed, or a REST / MCP write that sends params itself): its
				// declared secrets are encrypted all the same - already encrypted values stay as they are.
				$data->{$this->propertyName} = ConfigboxPaymentSecrets::encryptBlobSecrets((string) KRequest::getVar($this->propertyName, ''), (array) ConfigboxPaymentSecrets::getSecretKeys('', $data->provider));
				return;
			}

			// The stored blob (for kept secrets) — from the record, never the request.
			$storedBlob = '';
			if (!empty($data->id)) {
				$db = KenedoPlatform::getDb();
				$db->setPreparedQuery(
					"SELECT `".$this->propertyName."` FROM `".$this->model->getTableName()."` WHERE `id` = :id",
					array('id' => (int) $data->id));
				$storedBlob = (string) $db->loadResult();
			}

			$pairs = array();
			foreach ($fields as $field) {
				if (($field['type'] ?? '') !== 'info') {
					// Provider-namespaced input names (see the providersetting template).
					$pairs[$field['name']] = KRequest::getString('psetting_'.$data->provider.'_'.$field['name'], '');
				}
			}

			$data->{$this->propertyName} = ConfigboxProviderSettings::buildBlob($data->provider, $pairs, $storedBlob);
			return;
		}

		if (empty($data->connector_name)) {
			return;
		}

		$settingKeys = ConfigboxPspHelper::getPspConnectorSettingKeys($data->connector_name);

		// Only rebuild the blob when the request actually carries the connector's setting fields -
		// the admin form always posts every one of them. A caller that does not (the REST API, MCP,
		// any partial update) keeps the stored blob instead: rebuilding from absent keys wrote
		// key="" for every setting, silently wiping the PSP credentials on any API write that
		// touched a payment method.
		// A stored secret renders as "Stored - ends in ..." with its input disabled, so it is not posted;
		// its Remove button posts <key>__secret_clear instead - that counts as the fields being present.
		$anySettingPresent = false;
		$submitted = array();
		$cleared = array();

		foreach ($settingKeys as $settingKey) {
			if (KRequest::getVar($settingKey, null) !== null) {
				$anySettingPresent = true;
				$submitted[$settingKey] = KRequest::getString($settingKey, '');
			}
			if (KRequest::getString($settingKey.KenedoPropertySecret::CLEAR_SUFFIX, '') === '1') {
				$anySettingPresent = true;
				$cleared[] = $settingKey;
			}
		}

		if (!$anySettingPresent) {
			// What the partial-update seed carried: the stored record's params (empty on a create) - or a raw
			// blob a REST / MCP write sent. Its declared secrets are encrypted either way; values that already
			// are stay as they are, so the seed comes back unchanged.
			$data->{$this->propertyName} = ConfigboxPaymentSecrets::encryptBlobSecrets((string) KRequest::getVar($this->propertyName, ''), (array) ConfigboxPaymentSecrets::getSecretKeys($data->connector_name));
			return;
		}

		// Same writer as the provider path: the connector's declared secrets are encrypted, a blank secret
		// keeps the stored one (from the record, never the request). Stored secrets are only kept for the
		// connector they were entered for - switching a method to another connector starts it without keys.
		$storedBlob = '';
		if (!empty($data->id)) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery(
				"SELECT `connector_name`, `".$this->propertyName."` AS `blob` FROM `".$this->model->getTableName()."` WHERE `id` = :id",
				array('id' => (int) $data->id));
			$stored = $db->loadObject();
			if ($stored && (string) $stored->connector_name === (string) $data->connector_name) {
				$storedBlob = (string) $stored->blob;
			}
		}

		$data->{$this->propertyName} = ConfigboxPaymentSecrets::buildConnectorBlob($data->connector_name, $submitted, $cleared, $storedBlob);
		ConfigboxPaymentSecrets::flushCache();

	}

}
