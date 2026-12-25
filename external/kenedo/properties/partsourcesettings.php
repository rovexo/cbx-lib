<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The settings blob of a part source - the ONE writer of the `settings` column, the way
 * KenedoPropertyPaymentmethodparams is the one writer of a payment method's params.
 *
 * The per-field form rows are `providersetting` properties with `settingsRegistry => 'parts'`;
 * they render and never write. This property collects their posted values for the chosen adapter
 * and builds the blob through ConfigboxProviderSettings, where secrets get encrypted at rest and a
 * blank secret keeps its stored value.
 */
class KenedoPropertyPartsourcesettings extends KenedoProperty {

	/**
	 * Which registry's settings this blob holds - see KenedoPropertyProvidersetting::getRegistryDefinitions().
	 * @return string
	 */
	protected function getRegistryName() {
		return (string) $this->getPropertyDefinition('settingsRegistry', 'parts');
	}

	/**
	 * The blob holds credentials; the client-side change tracker has no use for them.
	 */
	public function redactRecordForClient($record) {
		if (isset($record->{$this->propertyName})) {
			$record->{$this->propertyName} = '';
		}
	}

	/**
	 * @param object $data
	 * @return string The record's blob as it is stored, '' for a new record
	 */
	protected function getStoredBlob($data) {

		if (empty($data->id)) {
			return '';
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `".$this->propertyName."` FROM `".$this->model->getTableName()."` WHERE `id` = :id", array('id' => (int) $data->id));
		return (string) $db->loadResult();
	}

	function getDataFromRequest(&$data) {

		$registry = KenedoPropertyProvidersetting::getRegistryDefinition($this->getRegistryName());
		$keyProperty = $registry['keyProperty'];
		$key = !empty($data->{$keyProperty}) ? (string) $data->{$keyProperty} : '';

		if ($key === '' || !call_user_func($registry['hasKey'], $key)) {
			$data->{$this->propertyName} = KRequest::getVar($this->propertyName, '');
			return;
		}

		$fields = call_user_func($registry['getFields'], $key);
		$prefix = $registry['inputPrefix'].$key.'_';

		// Partial-update guard: only rebuild when the request carries the adapter's fields at all.
		// The admin form always posts every one of them; the REST API and MCP post what they mean,
		// and rebuilding from absent keys would wipe the credentials on any write that touched a
		// source.
		$anySettingPresent = false;
		foreach ($fields as $field) {
			if (($field['type'] ?? '') !== 'info' && KRequest::getVar($prefix.$field['name'], null) !== null) {
				$anySettingPresent = true;
				break;
			}
		}

		if (!$anySettingPresent) {
			$data->{$this->propertyName} = KRequest::getVar($this->propertyName, '');
			return;
		}

		$storedBlob = $this->getStoredBlob($data);

		$pairs = array();
		// ABSENT IS NOT EMPTY. The admin form posts every field, so absent never happens there; the
		// entity API posts the fields a caller names. A field the request does not carry keeps what
		// is stored, or takes its declared default on a new record - an empty one was cleared on
		// purpose. Without this a source created over the API with three fields lost the defaults
		// of the other forty (the header name, the page size, the list path).
		$stored = ConfigboxProviderSettings::parseBlob($storedBlob);

		foreach ($fields as $field) {

			if (($field['type'] ?? '') === 'info') {
				continue;
			}

			$name = $field['name'];

			if (KRequest::getVar($prefix.$name, null) === null) {
				$pairs[$name] = array_key_exists($name, $stored) ? (string) $stored[$name] : (string) ($field['default'] ?? '');
			}
			else {
				$pairs[$name] = KRequest::getString($prefix.$name, '');
			}

		}

		// A chosen preset fills every field the operator left EMPTY - a preset is a starting point,
		// never an overwrite of what was typed. The adapter says what its presets hold.
		$adapter = ($this->getRegistryName() === 'parts') ? ConfigboxPartSourceRegistry::getSource($key) : null;

		if ($adapter && method_exists($adapter, 'getPresets') && !empty($pairs['preset'])) {
			$presets = $adapter::getPresets();
			if (isset($presets[$pairs['preset']])) {
				foreach ($presets[$pairs['preset']]['settings'] as $name => $value) {
					if (array_key_exists($name, $pairs) && trim((string) $pairs[$name]) === '') {
						$pairs[$name] = (string) $value;
					}
				}
			}
		}

		$data->{$this->propertyName} = ConfigboxProviderSettings::buildBlobFromFields($fields, $pairs, $storedBlob);

	}

	/**
	 * The blob is what the adapter reads; an admin never types it, and the form's fields are the
	 * providersetting rows - so this property renders nothing of its own.
	 */
	function getBodyAdmin() {
		return '';
	}

	function usesWrapper() {
		return false;
	}

	function check($data) {
		return true;
	}

}
