<?php
defined('CB_VALID_ENTRY') or die();

/**
 * One payment-provider setting as a REAL form property (payments docs §15b).
 *
 * The payment-methods model declares one of these per provider config field, straight from the
 * registry's declarative getConfigFields() — so provider settings get the full framework: the
 * standard row chrome, tooltips, and above all `appliesWhen` on the provider select, which shows
 * and hides each provider's fields LIVE as the admin changes the choice. No save-first, no
 * hand-rendered sub-form.
 *
 * Storage is `layout`: these properties own no column and never appear in SQL, API schemas or
 * generated types. Their submitted values are collected by KenedoPropertyPaymentmethodparams,
 * which builds the method's params blob through ConfigboxProviderSettings (where secrets get
 * encrypted and blank secrets keep their stored value).
 */
class KenedoPropertyProvidersetting extends KenedoProperty {

	/**
	 * The type's template places `helpText` itself.
	 * @return bool
	 */
	protected function rendersHelpTextItself() {
		return true;
	}


	public function getStorageKind() {
		return 'layout';
	}

	/** No column of its own — nothing to SELECT (the childentries pattern). */
	public function getSelectsForGetRecord($selectAliasPrefix = '', $selectAliasOverride = '') {
		return array();
	}

	/** And nothing to write into the base table on store. */
	function getDataKeysForBaseTable($data) {
		return array();
	}

	/** Never a list column, never sortable — a form-only row. */
	function usesWrapper() {
		return true;
	}

	/**
	 * Which registry declares this setting's fields. 'payments' (the default, the payment
	 * providers keyed by `providerKey`) or 'parts' (the part source adapters, keyed the same way).
	 * The blob lives in the record's `params` for a payment method and in `settings` for a part
	 * source; the input names carry a prefix per registry so the two can never post over each other.
	 *
	 * @return string
	 */
	public function getRegistry() {
		return (string) $this->getPropertyDefinition('settingsRegistry', 'payments');
	}

	/**
	 * The registries a settings row can belong to: who declares the fields, which record column
	 * holds the blob, how the inputs are prefixed. One entry per kind of settings-bearing record -
	 * a payment method's provider, a part source's adapter, a materials row's custom kind, a product's
	 * configuration code generator or visualization renderer, the geolocation service of the settings - so another is a line here, not a fifth switch in every method.
	 *
	 * @return array[] registry => {blobProperty, inputPrefix, keyProperty, hasKey, getFields, getTitle, getProblem, getReady}
	 */
	public static function getRegistryDefinitions() {
		return array(
			'payments' => array(
				'blobProperty' => 'params',
				'inputPrefix'  => 'psetting_',
				'keyProperty'  => 'provider_key',
				'hasKey'       => function ($key) { return ConfigboxPaymentRegistry::hasProvider($key); },
				'getFields'    => function ($key) { return ConfigboxPaymentRegistry::getProvider($key)->getConfigFields(); },
				'getTitle'     => function ($key) { return ConfigboxPaymentRegistry::getProvider($key)->getTitle(); },
				'getProblem'   => function ($key, $settings) { return ConfigboxPaymentRegistry::getProvider($key)->getConfigurationProblem($settings); },
				'getReady'     => function ($key, $settings, $recordId) { return KText::sprintf('PAYMENTS_PROVIDER_READY', ConfigboxPaymentRegistry::getProvider($key)->getTitle()); },
			),
			'parts' => array(
				'blobProperty' => 'settings',
				'inputPrefix'  => 'ssetting_',
				'keyProperty'  => 'source_key',
				'hasKey'       => function ($key) { return ConfigboxPartSourceRegistry::hasSource($key); },
				'getFields'    => function ($key) { return ConfigboxPartSourceRegistry::getSource($key)->getConfigFields(); },
				'getTitle'     => function ($key) { return ConfigboxPartSourceRegistry::getSource($key)->getTitle(); },
				'getProblem'   => function ($key, $settings) { return ConfigboxPartSourceRegistry::getSource($key)->getConfigurationProblem($settings); },
				'getReady'     => function ($key, $settings, $recordId) { return ConfigboxPartSourceRegistry::getSource($key)->getReadyText($settings, $recordId); },
			),
			'bomkinds' => array(
				'blobProperty' => 'kind_settings',
				'inputPrefix'  => 'ksetting_',
				'keyProperty'  => 'kind',
				'hasKey'       => function ($key) { return ConfigboxBomRowKindRegistry::hasKind($key); },
				'getFields'    => function ($key) { return ConfigboxBomRowKindRegistry::getKind($key)->getConfigFields(); },
				'getTitle'     => function ($key) { return ConfigboxBomRowKindRegistry::getKind($key)->getLabel(); },
				'getProblem'   => function ($key, $settings) { return ConfigboxBomRowKindRegistry::getKind($key)->getConfigurationProblem($settings); },
				'getReady'     => function ($key, $settings, $recordId) { return KText::sprintf('%s is set up.', ConfigboxBomRowKindRegistry::getKind($key)->getLabel()); },
			),
			'codegenerators' => array(
				'blobProperty' => 'configuration_code_settings',
				'inputPrefix'  => 'csetting_',
				'keyProperty'  => 'configuration_code_generator',
				'hasKey'       => function ($key) { return ConfigboxConfigurationCodeGeneratorRegistry::hasGenerator($key); },
				'getFields'    => function ($key) { return ConfigboxConfigurationCodeGeneratorRegistry::getGenerator($key)->getConfigFields(); },
				'getTitle'     => function ($key) { return ConfigboxConfigurationCodeGeneratorRegistry::getGenerator($key)->getLabel(); },
				// The product form has no status row: the example says what is missing
				'getProblem'   => function ($key, $settings) { return ''; },
				'getReady'     => function ($key, $settings, $recordId) { return ''; },
			),
			// A product's own renderer, and the store's in the Settings: both records have the same two columns
			'visualization' => array(
				'blobProperty' => 'visualization_settings',
				'inputPrefix'  => 'vsetting_',
				'keyProperty'  => 'visualization_renderer',
				'hasKey'       => function ($key) { return ConfigboxVisualizationRendererRegistry::hasRenderer($key); },
				'getFields'    => function ($key) { return ConfigboxVisualizationRendererRegistry::getRenderer($key)->getConfigFields(); },
				'getTitle'     => function ($key) { return ConfigboxVisualizationRendererRegistry::getRenderer($key)->getLabel(); },
				// No status row: the row "Try it" says what is missing (property type visualizationtest)
				'getProblem'   => function ($key, $settings) { return ''; },
				'getReady'     => function ($key, $settings, $recordId) { return ''; },
			),
			'geolocation' => array(
				'blobProperty' => 'geolocation_settings',
				'inputPrefix'  => 'gsetting_',
				'keyProperty'  => 'geolocation_type',
				'getOwnBlob'   => function ($key, $blob) { return ConfigboxGeolocation::getOwnBlob($key, $blob); },
				'hasKey'       => function ($key) { return ConfigboxGeolocationProviderRegistry::hasProvider($key); },
				'getFields'    => function ($key) { return ConfigboxGeolocationProviderRegistry::getProvider($key)->getConfigFields(); },
				'getTitle'     => function ($key) { return ConfigboxGeolocationProviderRegistry::getProvider($key)->getLabel(); },
				// No status row: the row "Try it" says what is missing (property type geolocationtest)
				'getProblem'   => function ($key, $settings) { return ''; },
				'getReady'     => function ($key, $settings, $recordId) { return ''; },
			),
		);
	}

	/**
	 * @param string $registry
	 * @return array
	 */
	public static function getRegistryDefinition($registry) {
		$definitions = self::getRegistryDefinitions();
		return isset($definitions[$registry]) ? $definitions[$registry] : $definitions['payments'];
	}

	/**
	 * @return string The record column holding the blob
	 */
	public function getBlobProperty() {
		return self::getRegistryDefinition($this->getRegistry())['blobProperty'];
	}

	/**
	 * The settings of this row's provider as the record holds them. A record with one provider holds just those; where it
	 * keeps several providers' (registry entry `getOwnBlob`), this row's own are taken out.
	 *
	 * @param object $data A record or form data
	 * @return string
	 */
	protected function getBlobFrom($data) {
		$blob = isset($data->{$this->getBlobProperty()}) ? (string) $data->{$this->getBlobProperty()} : '';
		$registry = self::getRegistryDefinition($this->getRegistry());
		return isset($registry['getOwnBlob']) ? call_user_func($registry['getOwnBlob'], (string) $this->getPropertyDefinition('providerKey'), $blob) : $blob;
	}

	/**
	 * @return string The prefix of this setting's input name
	 */
	public function getInputPrefix() {
		return self::getRegistryDefinition($this->getRegistry())['inputPrefix'];
	}

	/**
	 * The field declarations of the provider or adapter this setting belongs to.
	 *
	 * @return array[]
	 * @throws Exception when the registry does not know the key
	 */
	public function getConfigFields() {

		$key = (string) $this->getPropertyDefinition('providerKey');

		return call_user_func(self::getRegistryDefinition($this->getRegistry())['getFields'], $key);

	}

	/**
	 * The provider's or adapter's own verdict on the decrypted settings, '' when all is well.
	 *
	 * @return string
	 * @throws Exception when the registry does not know the key
	 */
	public function getConfigurationProblem() {

		$key = (string) $this->getPropertyDefinition('providerKey');
		$blob = $this->getBlobFrom($this->data);
		$settings = ConfigboxProviderSettings::readBlob($blob);

		$registry = self::getRegistryDefinition($this->getRegistry());

		return array(
			'title'   => call_user_func($registry['getTitle'], $key),
			'problem' => call_user_func($registry['getProblem'], $key, $settings),
			'ready'   => call_user_func($registry['getReady'], $key, $settings, !empty($this->data->id) ? (int) $this->data->id : 0),
		);

	}

	/**
	 * The record carries each setting under its property name, so a sibling's `appliesWhen` can
	 * read it - the session fields showing only for a session login. Read from the blob, secrets as
	 * presence flags, exactly what the form renders. The property is layout-kind, so none of this
	 * reaches the API.
	 */
	public function appendDataForGetRecord(&$data) {
		// Nothing is put on the record: a setting row is a form row, not a field of the record, and
		// a key here would reach every getRecord() caller - the API's record shape included. The
		// form's initial visibility reads the blob instead (applies() below), and the client's copy
		// of the record gets the value in redactRecordForClient().
		parent::appendDataForGetRecord($data);
	}

	/**
	 * The client's visibility pass reads the form's data-record, so the setting's form value -
	 * secrets as presence flags, a missing one at its default - goes onto THAT copy, and only that.
	 *
	 * @param object $record The client's copy
	 */
	public function redactRecordForClient($record) {
		if (!isset($record->{$this->propertyName}) && isset($record->{$this->getBlobProperty()})) {
			$record->{$this->propertyName} = $this->getFormValueFrom($record);
		}
	}

	/**
	 * A setting row's `appliesWhen` names SIBLING settings (the session fields show for a session
	 * login), which live in the blob, not on the record. The initial visibility is evaluated
	 * against a shadow of the record that carries the siblings' form values - secrets as presence
	 * flags, a missing one at its declared default - so the rows never flash before the client
	 * pass, and the record itself stays as declared.
	 *
	 * @param object $data
	 * @return bool
	 */
	function applies($data) {

		$appliesWhens = $this->getPropertyDefinition('appliesWhen', array());

		if (!is_array($appliesWhens) || !count($appliesWhens)) {
			return true;
		}

		$prefix = $this->getInputPrefix().(string) $this->getPropertyDefinition('providerKey').'_';
		$shadow = clone $data;
		$settings = null;
		$defaults = null;

		foreach (array_keys($appliesWhens) as $name) {

			if (strpos($name, $prefix) !== 0 || isset($shadow->{$name})) {
				continue;
			}

			if ($settings === null) {
				$blob = $this->getBlobFrom($data);
				$defaults = array();
				try {
					$fields = $this->getConfigFields();
					foreach ($fields as $field) {
						$defaults[$field['name']] = isset($field['default']) ? (string) $field['default'] : '';
					}
					$settings = ConfigboxProviderSettings::readBlobForFormFromFields($blob, $fields);
				}
				catch (Exception $e) {
					$settings = new KStorage(ConfigboxProviderSettings::parseBlob($blob));
				}
			}

			$settingName = substr($name, strlen($prefix));
			$shadow->{$name} = (string) $settings->get($settingName, isset($defaults[$settingName]) ? $defaults[$settingName] : '');

		}

		return parent::applies($shadow);

	}

	/** The rendered value comes from the record's blob, secrets reduced to presence flags. */
	public function getFormValue() {
		return $this->getFormValueFrom($this->data);
	}

	/**
	 * For a `secret` setting: what the form may say about it (KenedoPropertySecret::renderSecretInput()) -
	 * null none stored, '' stored, '1234' stored with its last four. Decrypted here, on the server; the
	 * form value itself stays the presence flag.
	 *
	 * @return string|null
	 */
	public function getSecretFormState() {
		$blob = $this->getBlobFrom($this->data);
		$pairs = ConfigboxProviderSettings::parseBlob($blob);
		$name = (string) $this->getPropertyDefinition('settingName');
		$stored = isset($pairs[$name]) ? (string) $pairs[$name] : '';
		return ($stored === '') ? null : KenedoPropertySecret::getEnding((string) ConfigboxSecretStore::decrypt($stored));
	}

	/**
	 * @param object $data A record or form data carrying the blob
	 * @return string
	 */
	protected function getFormValueFrom($data) {

		$blob = $this->getBlobFrom($data);

		try {
			$settings = ConfigboxProviderSettings::readBlobForFormFromFields($blob, $this->getConfigFields());
		}
		catch (Exception $e) {
			$settings = new KStorage(ConfigboxProviderSettings::parseBlob($blob));
		}

		return (string) $settings->get(
			(string) $this->getPropertyDefinition('settingName'),
			(string) $this->getPropertyDefinition('default', '')
		);

	}

	/**
	 * No direct write: the params property is the blob's one writer. Collecting per-field here
	 * would mean several properties mutating one column in declaration order — the bug farm the
	 * one-writer rule exists to prevent.
	 */
	function getDataFromRequest(&$data) {
	}

	/**
	 * Requiredness is ADVISORY on provider settings: the marker renders, but a save never fails on
	 * an empty one — an admin parks a half-configured method deliberately (credentials arrive
	 * later), the status row names what is missing, and the checkout offering fail-closes on
	 * isConfigured(). Enforcing here would also mis-fire on hidden providers' fields, which POST
	 * empty by construction.
	 */
	function check($data) {
		return true;
	}

}
