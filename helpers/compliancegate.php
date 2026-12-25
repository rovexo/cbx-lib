<?php
defined('CB_VALID_ENTRY') or die();

/**
 * What an AI may do with the legal and tax switches (Settings › Legal and tax).
 *
 * THE RULE (Martin, package S, 2026-12-21). An assistant - the back-office panel or any MCP client with a store key -
 * may switch a legal or tax feature on or off only after the administrator's explicit yes in the conversation, and
 * never turns off a feature the country rules mark as required by law for this store: for those it links to the
 * switch, so the warning dialog and its "I have checked with my adviser" tick stay with a person.
 *
 * WHY THIS IS CODE AND NOT ONLY A LINE IN THE BRIEFING. The briefing says the same (ConfigboxAdminAssistant,
 * "LAW AND TAX"), but a prompt is advice a model may skip, and an MCP client from outside never reads our briefing at
 * all. So the entity tool refuses here: cbx_update_entity on "settings" calls checkSettingsChange() before anything is
 * stored. The admin screen does not come through here - it has its own dialog.
 *
 * "EXPLICIT YES" is the tool argument confirm_compliance_change: true, the same pattern as acknowledge_warnings on
 * imports - the caller asserting that a human agreed. Without it a change of a switch is refused with a message that
 * tells the model to ask first.
 *
 * THE COUNTRY RULES are package S's ConfigboxComplianceRules (helpers/compliancerules.php): isRequired($feature,
 * $countryIso2) and getSettingOfFeature($feature). Read only when that class exists, so this gate works on its own
 * too (then nothing counts as required, and every switch still needs the yes).
 *
 * CUSTOMIZATION. The event onConfigboxBeforeAgentComplianceChange lets a store decide differently - mark a feature
 * required that our rules do not (or not), or refuse a change outright:
 *
 *     public function onConfigboxBeforeAgentComplianceChange(array &$decision) {
 *         // $decision: feature, setting, value, turnsOff (bool), required (bool), requiredDependent (feature key
 *         //            or ''), confirmed (bool), country, refusal (string|null - set it to refuse in your own words)
 *     }
 *
 * Documented in docs/customization/com_configbox_legal_and_tax_assistant.md.
 */
class ConfigboxComplianceGate {

	/** The event a store's observer can use to step in. */
	const EVENT = 'onConfigboxBeforeAgentComplianceChange';

	/** The tool argument that says a human agreed. */
	const CONFIRM_ARGUMENT = 'confirm_compliance_change';

	/**
	 * The settings that switch a legal or tax feature, with the feature they switch and the values meaning "off".
	 *
	 * Some features have a switch column of their own AND an older mode column (OSS, invoices, e-invoices): either at
	 * its off value turns the feature off, so both are watched. Package S's getSettingOfFeature() adds its switch
	 * column on top when it names another one.
	 *
	 * @return array<string, array{feature: string, off: array}>
	 */
	protected static function getSwitchSettings() {

		$map = array(
			'legal_acceptance_required' => array('feature' => 'legal_checkout',   'off' => array('0', '')),
			'withdrawal_enabled'        => array('feature' => 'withdrawal',       'off' => array('0', '')),
			'eu_b2b_exemption'          => array('feature' => 'eu_b2b_exemption', 'off' => array('0', '')),
			'oss_enabled'               => array('feature' => 'oss',              'off' => array('0', '')),
			'oss_mode'                  => array('feature' => 'oss',              'off' => array('off', '')),
			'tax_exemptions_enabled'    => array('feature' => 'tax_exemptions',   'off' => array('0', '')),
			'commerce_invoices_enabled' => array('feature' => 'invoices',         'off' => array('0', '')),
			'commerce_invoice_mode'     => array('feature' => 'invoices',         'off' => array('off', '')),
			'einvoices_enabled'         => array('feature' => 'einvoices',        'off' => array('0', '')),
			'einvoice_format'           => array('feature' => 'einvoices',        'off' => array('', 'none')),
			'consent_required'          => array('feature' => 'cookie_consent',   'off' => array('0', '')),
			'staff_audit_enabled'       => array('feature' => 'staff_audit',      'off' => array('0', '')),
			'ai_ask_consent'            => array('feature' => 'ai_chat_consent',  'off' => array('0', '')),
		);

		if (class_exists('ConfigboxComplianceRules') && method_exists('ConfigboxComplianceRules', 'getSettingOfFeature')) {
			foreach (self::getFeatureLabels() as $feature => $label) {
				$setting = (string) ConfigboxComplianceRules::getSettingOfFeature($feature);
				if ($setting !== '' && !isset($map[$setting])) {
					$map[$setting] = array('feature' => $feature, 'off' => array('0', ''));
				}
			}
		}

		return $map;

	}

	/**
	 * The features, with the switch's label on Settings › Legal and tax - what the refusal names.
	 *
	 * @return array<string, string>
	 */
	public static function getFeatureLabels() {
		return array(
			'legal_checkout'   => 'Checkout with legal texts for consumers',
			'withdrawal'       => 'Withdrawal button',
			'eu_b2b_exemption' => 'VAT-free sales to businesses in other EU countries',
			'oss'              => 'EU One-Stop Shop',
			'tax_exemptions'   => 'Tax-exempt customers',
			'invoices'         => 'Invoices for checkout orders',
			'einvoices'        => 'E-invoices',
			'cookie_consent'   => 'Wait for cookie consent',
			'staff_audit'      => 'Record who opens customer data',
			'ai_chat_consent'  => 'Ask before the AI chat',
		);
	}

	/**
	 * Features that cannot be on while their parent is off - turning the parent off takes them along.
	 *
	 * @return array<string, string> child => parent
	 */
	public static function getDependents() {
		return array(
			'withdrawal' => 'legal_checkout',
			'einvoices'  => 'invoices',
		);
	}

	/**
	 * The feature a setting switches, or '' when it is no switch.
	 *
	 * @param string $setting
	 * @return string
	 */
	public static function getFeatureOfSetting($setting) {
		$map = self::getSwitchSettings();
		return isset($map[$setting]) ? $map[$setting]['feature'] : '';
	}

	/**
	 * Checks every field of an AI's settings change; refuses the whole change at the first field it may not make.
	 *
	 * @param array $fields    field => new value, as the entity tool got them
	 * @param bool  $confirmed confirm_compliance_change
	 * @throws Exception The refusal, written for the model to pass on
	 */
	public static function checkSettingsChange(array $fields, $confirmed) {
		foreach ($fields as $setting => $value) {
			if (self::getFeatureOfSetting((string) $setting) !== '') {
				static::assertAgentMayChange((string) $setting, $value, $confirmed);
			}
		}
	}

	/**
	 * May an AI set this setting to this value? Silent when yes, or when nothing is switched (same value, a mode
	 * changed between two "on" values, no switch at all).
	 *
	 * @param string $setting
	 * @param mixed  $value
	 * @param bool   $confirmed A human said yes to exactly this in the conversation
	 * @throws Exception
	 */
	public static function assertAgentMayChange($setting, $value, $confirmed) {

		$map = self::getSwitchSettings();

		if (!isset($map[$setting])) {
			return;
		}

		$feature = $map[$setting]['feature'];
		$newOff = self::isOffValue($value, $map[$setting]['off']);
		$nowOff = self::isOffValue(static::getCurrentValue($setting), $map[$setting]['off']);

		if ($newOff === $nowOff) {
			return;
		}

		$country = static::getStoreCountry();

		$decision = array(
			'feature'   => $feature,
			'setting'   => $setting,
			'value'     => $value,
			'turnsOff'  => $newOff,
			'required'  => $newOff ? static::isRequired($feature, $country) : false,
			// A dependent that is on, required, and would go off with this one (e-invoices with invoices)
			'requiredDependent' => $newOff ? static::getRequiredDependent($feature, $country) : '',
			'confirmed' => (bool) $confirmed,
			'country'   => $country,
			'refusal'   => null,
		);

		KenedoObserver::triggerEvent(self::EVENT, array(&$decision));

		if (!empty($decision['refusal'])) {
			throw new Exception((string) $decision['refusal']);
		}

		$labels = self::getFeatureLabels();
		$label = isset($labels[$feature]) ? $labels[$feature] : $feature;
		$link = 'cbx_backoffice_link with screen "settings" and focus "'.$setting.'"';

		if ($decision['turnsOff'] && !$decision['required'] && $decision['requiredDependent'] !== '') {
			$childLabel = isset($labels[$decision['requiredDependent']]) ? $labels[$decision['requiredDependent']] : $decision['requiredDependent'];
			throw new Exception('Refused: turning off "'.$label.'" would turn off "'.$childLabel.'" with it, which is marked as required by law for a store in '.($country !== '' ? $country : 'this country').' (CBX\'s country rules, Settings › Legal and tax). An AI may not do that - not even with the administrator\'s yes. Explain it and give them the link to the switch ('.$link.'). End your answer with the disclaimer line.');
		}

		if ($decision['turnsOff'] && $decision['required']) {
			throw new Exception('Refused: "'.$label.'" is marked as required by law for a store in '.($country !== '' ? $country : 'this country').' (CBX\'s country rules, Settings › Legal and tax), so an AI may not turn it off - not even with the administrator\'s yes. Do not look for another way. Tell the administrator why it is required (cbx_search_docs "Which legal and tax features your store needs"), and give them the link to the switch ('.$link.'): turning it off there asks them to confirm that they checked with their adviser, and records who did. End your answer with the disclaimer line.');
		}

		if (!$decision['confirmed']) {
			throw new Exception('Not changed: "'.$label.'" is a legal and tax switch, and an AI may '.($decision['turnsOff'] ? 'turn it off' : 'turn it on').' only after the administrator\'s explicit yes. Tell them in one or two sentences what it does and what changes ('.($decision['turnsOff'] ? 'what goes off - nothing is deleted' : 'what comes on').'), recommend one choice with the guide page, and ask. Only when they say yes in so many words, call again with '.self::CONFIRM_ARGUMENT.': true.');
		}

	}

	/**
	 * The switches as an AI sees them: for each feature its label, the setting that switches it, whether it is on, and
	 * whether the country rules mark it required by law for this store (null when no rules are installed) - so an
	 * assistant knows before it asks which ones it may offer to turn off.
	 *
	 * @return array{country: string, rulesLastChecked: string, features: array[]}
	 */
	public static function getSwitchesForAgent() {

		$country = static::getStoreCountry();
		$hasRules = class_exists('ConfigboxComplianceRules') && method_exists('ConfigboxComplianceRules', 'isRequired');
		$settings = array();

		foreach (self::getSwitchSettings() as $setting => $switch) {
			// The switch column first (package S), the older mode column only where there is no switch column
			if (!isset($settings[$switch['feature']]) || substr($setting, -8) === '_enabled' || $setting === 'eu_b2b_exemption') {
				$settings[$switch['feature']] = $setting;
			}
		}

		$features = array();

		foreach (self::getFeatureLabels() as $feature => $label) {
			$features[] = array(
				'feature'  => $feature,
				'label'    => $label,
				'setting'  => isset($settings[$feature]) ? $settings[$feature] : '',
				'on'       => static::isFeatureOn($feature),
				'requiredByLaw' => $hasRules ? static::isRequired($feature, $country) : null,
				'needs'    => isset(self::getDependents()[$feature]) ? self::getDependents()[$feature] : '',
			);
		}

		return array(
			'country'          => $country,
			'rulesLastChecked' => ($hasRules && method_exists('ConfigboxComplianceRules', 'getLastChecked')) ? (string) ConfigboxComplianceRules::getLastChecked() : '',
			'features'         => $features,
		);

	}

	/**
	 * A dependent of this feature that is on, is required by law, and would go off with it.
	 *
	 * @param string $feature
	 * @param string $country
	 * @return string The dependent's feature key, '' when none
	 */
	protected static function getRequiredDependent($feature, $country) {

		foreach (self::getDependents() as $child => $parent) {
			if ($parent === $feature && static::isFeatureOn($child) && static::isRequired($child, $country)) {
				return $child;
			}
		}

		return '';

	}

	/**
	 * @param string $feature
	 * @param string $country ISO 3166-1 alpha-2, '' when the store has none
	 * @return bool
	 */
	protected static function isRequired($feature, $country) {
		if (class_exists('ConfigboxComplianceRules') && method_exists('ConfigboxComplianceRules', 'isRequired')) {
			return (bool) ConfigboxComplianceRules::isRequired($feature, $country);
		}
		return false;
	}

	/**
	 * @param string $feature
	 * @return bool
	 */
	protected static function isFeatureOn($feature) {

		if (class_exists('ConfigboxComplianceRules') && method_exists('ConfigboxComplianceRules', 'isFeatureOn')) {
			return (bool) ConfigboxComplianceRules::isFeatureOn($feature);
		}

		foreach (self::getSwitchSettings() as $setting => $switch) {
			if ($switch['feature'] === $feature && self::isOffValue(static::getCurrentValue($setting), $switch['off'])) {
				return false;
			}
		}

		return true;

	}

	/**
	 * @param string $setting
	 * @return mixed null when the setting does not exist on this install
	 */
	protected static function getCurrentValue($setting) {
		return CbSettings::getInstance()->get($setting);
	}

	/**
	 * @param mixed $value
	 * @param array $offValues
	 * @return bool
	 */
	protected static function isOffValue($value, array $offValues) {
		if ($value === null) {
			// A setting this install does not have yet cannot be off: it is treated as the feature being on.
			return false;
		}
		if (is_bool($value)) {
			$value = $value ? '1' : '0';
		}
		return in_array(strtolower(trim((string) $value)), $offValues, true);
	}

	/**
	 * The store's country, as Store information has it.
	 *
	 * @return string ISO 3166-1 alpha-2, '' when not set
	 */
	protected static function getStoreCountry() {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT c.`country_2_code` FROM `#__configbox_shopdata` AS s INNER JOIN `#__configbox_countries` AS c ON c.`id` = s.`country_id` ORDER BY s.`id` LIMIT 1");
		return strtoupper((string) $db->loadResult());
	}

}
