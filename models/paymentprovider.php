<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxModelPaymentProvider — an enabled/configured payment-provider instance for this shop (cbx_payment
 * _provider). Admin CRUD via getPropertyDefinitions(); the storefront reads the published rows to build the
 * checkout's payment options.
 *
 * Replaces the legacy "payment method row + serialized INI params" with a typed model: `provider_key` picks a
 * pluggable provider (folders under payment_providers/, listed by Commerce2PaymentProviderRegistry), and
 * `settings` is that provider's per-shop config as JSON. Country/customer-class filter columns are reserved
 * (nullable) for the eligibility resolver — the same "hook now, enforce later" pattern the spec uses.
 *
 * @see Commerce2PaymentProviderRegistry
 * @see docs/cb4-specs/com_configbox_commerce2_payment_plan.md §2, §5
  * @method ConfigboxRecordPaymentProvider|null getRecord($id, $languageTag = '')
 * @method ConfigboxRecordPaymentProvider[]|int getRecords($filters = array(), $pagination = array(), $sortSpecs = array(), $languageTag = '', $countOnly = false)
 * @method ConfigboxWritePaymentProvider getDataFromRequest()
 */
class ConfigboxModelPaymentProvider extends KenedoModel {

	/**
	 * @return string
	 */
	function getEntityName() {
		return 'payment-provider';
	}

	function getTableName() {
		return '#__cbx_payment_provider';
	}

	function getTableKey() {
		return 'id';
	}

	function getPropertyDefinitions() {

		$propDefs = array();

		$propDefs['id'] = array(
			'name' => 'id', 'type' => 'id', 'default' => 0, 'label' => KText::_('ID'),
			'positionList' => 10, 'canSortBy' => true, 'positionForm' => 10000,
		);

		// The pluggable provider this row configures — a static dropdown of the discovered provider folders.
		$propDefs['provider_key'] = array(
			'name' => 'provider_key', 'dataType' => 'varchar(64)',
			'label' => KText::_('COMMERCE2_PAYMENT_LABEL_PROVIDER'),
			'tooltip' => KText::_('COMMERCE2_PAYMENT_TOOLTIP_PROVIDER'),
			'type' => 'dropdown',
			'choices' => self::getProviderChoices(),
			'required' => 1,
			'makeEditLink' => true, 'component' => 'com_configbox', 'controller' => 'adminpaymentproviders',
			'positionList' => 20, 'positionForm' => 20000,
			'apiTitle'=>'Provider key',
			'apiDescription'=>'Identifier of the connector implementation this record configures. Must match a connector the store ships.',
		);

		$propDefs['title'] = array(
			'name' => 'title',
			'label' => KText::_('COMMERCE2_PAYMENT_LABEL_TITLE'),
			'tooltip' => KText::_('COMMERCE2_PAYMENT_TOOLTIP_TITLE'),
			'type' => 'string', 'required' => 0, 'addSearchBox' => true,
			'positionList' => 30, 'positionForm' => 30000,
			'apiTitle'=>'Name',
			'apiDescription'=>'Identifies the provider in the admin. Not shown to customers.',
		);

		$propDefs['published'] = array(
			'name' => 'published', 'dataType' => 'tinyint(1)', 'label' => KText::_('Published'),
			'type' => 'boolean', 'default' => 0, 'addDropdownFilter' => true,
			'positionList' => 40, 'positionForm' => 40000,
		);

		$propDefs['test_mode'] = array(
			'name' => 'test_mode', 'label' => KText::_('COMMERCE2_PAYMENT_LABEL_TEST_MODE'),
			'type' => 'boolean', 'default' => 1, 'addDropdownFilter' => true,
			'positionList' => 50, 'positionForm' => 50000,
			'apiTitle'=>'Test mode',
			'apiDescription'=>'Whether the provider runs against its sandbox. Payments taken in test mode are not real.',
		);

		$propDefs['ordering'] = array(
			'name' => 'ordering', 'label' => KText::_('Ordering'),
			'type' => 'number', 'numberType' => 'integer', 'default' => 0,
			'canSortBy' => true, 'positionForm' => 60000,
		);

		// Per-provider config (API keys etc.) as JSON. The admin form renders the provider's own settings.php
		// partial (via the commerce2providersettings property type) and harvests only the provider's declared
		// keys on save. Not shown in the list - and apiSensitive, because these ARE the provider credentials:
		// before the flag, a read-scope API token got Stripe secret keys back from GET /payment-provider/{id}.
		$propDefs['settings'] = array(
			'name' => 'settings', 'dataType' => 'longtext', 'label' => KText::_('COMMERCE2_PAYMENT_LABEL_SETTINGS'),
			'type' => 'commerce2providersettings', 'required' => 0, 'default' => null, 'apiSensitive' => true, 'hideAdminLabel' => true,
			'positionForm' => 70000,
			'apiDescription' => 'The provider\'s credentials and options (API keys, webhook secret, test mode), as the provider\'s form sets them.',
		);

		// Reserved eligibility filters (country_codes, customer_class) are engine-owned columns for the future
		// eligibility resolver — deliberately NO property (they stay NULL, and don't clutter the admin form),
		// mirroring how the snapshot/JSON columns are handled elsewhere.

		$propDefs['created_at'] = array(
			'name' => 'created_at', 'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true,
			'canSortBy' => true, 'positionList' => 90, 'positionForm' => 900000,
			'label' => KText::_('COMMERCE2_LABEL_CREATED_AT', 'Created'),
			'tooltip' => KText::_('COMMERCE2_TOOLTIP_CREATED_AT', 'When this record was first written. Set once, on insert, and maintained automatically - never send it.'),
		);
		$propDefs['updated_at'] = array(
			'name' => 'updated_at', 'type' => 'datetime', 'default' => null, 'required' => 0, 'invisible' => true, 'positionForm' => 900100,
			'label' => KText::_('COMMERCE2_LABEL_UPDATED_AT', 'Last changed'),
			'tooltip' => KText::_('COMMERCE2_TOOLTIP_UPDATED_AT', 'When this record was last written. Maintained automatically - never send it.'),
		);

		return $propDefs;
	}

	/**
	 * @param object $data
	 * @return bool
	 */
	function prepareForStorage($data) {
		// A friendly title defaults to the provider's own title if the operator leaves it blank.
		if (empty($data->title) && !empty($data->provider_key)) {
			$provider = Commerce2PaymentProviderRegistry::getProvider($data->provider_key);
			$data->title = $provider ? $provider->getTitle() : $data->provider_key;
		}
		// Secrets: a blank one keeps the stored value, every one is stored encrypted (Commerce2ProviderSecrets).
		if (isset($data->settings) && $data->settings !== null && !empty($data->provider_key)) {
			$data->settings = Commerce2ProviderSecrets::merge($data->provider_key, $data->settings, !empty($data->id) ? (int) $data->id : 0);
		}
		ConfigboxCommerceHelper::stampTimestamps($data);
		return parent::prepareForStorage($data);
	}

	/**
	 * The published provider rows for the storefront checkout (a provider must also be currently installed +
	 * configured to appear). Ordered.
	 *
	 * @param bool $forAgents Include the methods that only take AI agents' delegated payments
	 *
	 * @return object[]
	 */
	function getEnabledProviders($forAgents = false) {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_payment_provider` WHERE `published` = 1 ORDER BY `ordering`, `id`");
		$rows = $db->loadObjectList();
		if (!$rows) {
			return array();
		}

		$out = array();
		foreach ($rows as $row) {
			$provider = Commerce2PaymentProviderRegistry::getProvider($row->provider_key);
			if (!$provider) {
				continue; // folder removed since it was enabled — hide it rather than error the checkout
			}
			$settings = Commerce2PaymentService::settingsOf($row);
			if ($provider->isConfigured($settings) == false) {
				continue; // half-configured — don't offer it
			}
			// A method that only takes AI agents' delegated payments has nothing to show a person.
			if (!$forAgents && method_exists($provider, 'isAgentOnly') && $provider->isAgentOnly()) {
				continue;
			}
			$out[] = $row;
		}
		return $out;
	}

	/**
	 * A single enabled provider row by id (storefront guard: only a published, installed, configured provider
	 * is honoured). Returns null otherwise.
	 *
	 * @param int $id
	 * @return object|null
	 */
	function getEnabledProvider($id) {
		$id = (int) $id;
		if ($id === 0) {
			return null;
		}
		foreach ($this->getEnabledProviders() as $row) {
			if ((int) $row->id === $id) {
				return $row;
			}
		}
		return null;
	}

	/** @return array provider_key => title, for the admin dropdown. */
	protected static function getProviderChoices() {
		$choices = array();
		foreach (Commerce2PaymentProviderRegistry::getProviderKeys() as $key) {
			$provider = Commerce2PaymentProviderRegistry::getProvider($key);
			$choices[$key] = $provider ? $provider->getTitle() : $key;
		}
		return $choices;
	}

}
