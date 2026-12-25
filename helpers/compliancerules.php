<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxComplianceRules - the legal and tax features a store switches on and off (Settings › Legal and tax, the
 * setup assistant's "Your country and the law"), and what the country rules recommend for each.
 *
 * THE FEATURES (getFeatures()) are switches over settings of #__configbox_config and its side tables:
 *
 *   legal_checkout   legal_acceptance_required   S1  Checkout with legal texts for consumers
 *   withdrawal       withdrawal_enabled          S1a Withdrawal button - needs legal_checkout
 *   eu_b2b_exemption eu_b2b_exemption            S2  VAT-free sales to businesses in other EU countries, with the VIES
 *                                                    check (EU stores only) - off: every EU business pays VAT
 *   oss              oss_enabled                 S3  EU One-Stop Shop (EU stores only) - oss_mode is kept while off
 *   tax_exemptions   tax_exemptions_enabled      S4  Tax-exempt customers - off: no exemption applies
 *   invoices         commerce_invoices_enabled   S5  Invoices for checkout orders - commerce_invoice_mode is kept
 *   einvoices        einvoices_enabled           S5a E-invoices - needs invoices; einvoice_format is kept
 *   cookie_consent   consent_required            S6  Wait for cookie consent
 *   staff_audit      staff_audit_enabled         S7  Record who opens customer data
 *   ai_chat_consent  ai_ask_consent              S8  Ask before the AI chat (with the AI add-on)
 *   privacy_tools, accessibility, second_tax         built in - listed, no switch
 *
 * Turning a feature off hides its screens and stops what it does; nothing is deleted. A dependent cannot be on while
 * its parent is off - ConfigboxModelConfig::validateData() refuses it on every surface (form, API, CLI).
 *
 * THE RULES (getRules()) come from helpers/data/compliance_rules.php: per country what is required, recommended, the
 * store's choice, not needed or not for its country, with a line why - read with the store's answers to "Who buys
 * from you?" (setting buyer_types) and "Where do you deliver?" (delivery_areas). Our best effort, not legal advice.
 *
 * CUSTOMIZATION
 *   <customization>/compliance/country_rules.php   an array of the data file's shape, merged over it
 *   onConfigboxGetComplianceRules (&$rules)        the merged rules, last word
 *   onConfigboxGetComplianceFeatures (&$features)  the feature list (change a title, add a builtin row)
 *   onConfigboxComplianceFeatureOff ($feature, $countryIso, $required)  a feature was switched off (after the save)
 *
 * THE LOG (#__cbx_compliance_log): the disclaimer ticked (action disclaimer), a feature switched off that the rules
 * call required for the store (required_off), and every switch change (switch). Kept as proof; never pruned.
 *
 * @see docs/technical/com_configbox_compliance_switches.md
 * @see docs/customization/com_configbox_compliance.md
 */
class ConfigboxComplianceRules {

	const LEVEL_REQUIRED = 'required';
	const LEVEL_RECOMMENDED = 'recommended';
	const LEVEL_CHOICE = 'choice';
	const LEVEL_NOT_NEEDED = 'not_needed';
	const LEVEL_NOT_FOR_COUNTRY = 'not_for_country';
	const LEVEL_BUILTIN = 'builtin';

	const BUYERS_CONSUMERS = 'consumers';
	const BUYERS_BUSINESSES = 'businesses';
	const BUYERS_BOTH = 'both';

	const AREA_HOME = 'home';
	const AREA_REGION = 'region';
	const AREA_WORLD = 'world';

	const ACTION_DISCLAIMER = 'disclaimer';
	const ACTION_REQUIRED_OFF = 'required_off';
	const ACTION_SWITCH = 'switch';
	const ACTION_PROFILE = 'profile';

	/** The help article on which features a store needs ("Why we say this") */
	const HELP_ARTICLE = 'legal-and-tax/README.md';

	/** Its section on the disclaimer */
	const HELP_ANCHOR = 'why-we-say-this';

	/** @var array|null */
	protected static $rules = null;

	/** @var array|null */
	protected static $features = null;

	// ================================================================================================
	// Features
	// ================================================================================================

	/**
	 * @return array[] feature key => setting ('' for a built-in row), parent ('' or a feature key), group (a key of
	 *                 getGroups()), title, text (one line: what it does), default (0|1, a new store's value), euOnly,
	 *                 addon ('' or the ConfigboxLicense add-on it needs), offered (null, or a callable returning whether
	 *                 this platform offers the feature at all - one that is not offered is off, no switch and no
	 *                 recommendation)
	 */
	public static function getFeatures() {

		if (self::$features !== null) {
			return self::$features;
		}

		$features = array(
			'legal_checkout' => array(
				'setting' => 'legal_acceptance_required', 'parent' => '', 'group' => 'consumers', 'default' => 1,
				'offered' => array('ConfigboxComplianceRules', 'isOwnCheckout'),
				'title' => KText::_('COMPLIANCE_FEATURE_LEGAL', 'Checkout with legal texts for consumers'),
				'text' => KText::_('COMPLIANCE_FEATURE_LEGAL_TEXT', 'Terms box, proof of what each customer accepted, the legal PDFs in the order e-mail.'),
			),
			'withdrawal' => array(
				'setting' => 'withdrawal_enabled', 'parent' => 'legal_checkout', 'group' => 'consumers', 'default' => 1,
				'offered' => array('ConfigboxComplianceRules', 'isOwnCheckout'),
				'title' => KText::_('COMPLIANCE_FEATURE_WITHDRAWAL', 'Withdrawal button'),
				'text' => KText::_('COMPLIANCE_FEATURE_WITHDRAWAL_TEXT', 'Consumers withdraw from an order online during the withdrawal period.'),
			),
			'eu_b2b_exemption' => array(
				'setting' => 'eu_b2b_exemption', 'parent' => '', 'group' => 'eu_tax', 'default' => 1, 'euOnly' => true,
				'title' => KText::_('COMPLIANCE_FEATURE_EU_B2B', 'VAT-free sales to businesses in other EU countries'),
				'text' => KText::_('COMPLIANCE_FEATURE_EU_B2B_TEXT', 'Reverse charge when VIES confirms the VAT ID; EC Sales List.'),
			),
			'oss' => array(
				'setting' => 'oss_enabled', 'parent' => '', 'group' => 'eu_tax', 'default' => 0, 'euOnly' => true,
				'offered' => array('ConfigboxOss', 'isOffered'),
				'title' => KText::_('COMPLIANCE_FEATURE_OSS', 'EU One-Stop Shop'),
				'text' => KText::_('COMPLIANCE_FEATURE_OSS_TEXT', 'The customer\'s country\'s VAT for consumers in other EU countries; the OSS return and its exports.'),
			),
			'tax_exemptions' => array(
				'setting' => 'tax_exemptions_enabled', 'parent' => '', 'group' => 'other_tax', 'default' => 0,
				// The same condition as the screen (menu, admintaxexemptions): never a switch whose screen does not open
				'offered' => array('ConfigboxTaxReport', 'isOffered'),
				'title' => KText::_('COMPLIANCE_FEATURE_EXEMPTIONS', 'Tax-exempt customers'),
				'text' => KText::_('COMPLIANCE_FEATURE_EXEMPTIONS_TEXT', 'Customers with a certificate buy without tax.'),
			),
			'second_tax' => array(
				'setting' => '', 'parent' => '', 'group' => 'other_tax', 'default' => 1,
				'title' => KText::_('COMPLIANCE_FEATURE_SECOND_TAX', 'Two taxes on one rate'),
				'text' => KText::_('COMPLIANCE_FEATURE_SECOND_TAX_TEXT', 'GST with PST or QST, shown as two lines. Not a switch: turning it off would change prices.'),
			),
			'invoices' => array(
				'setting' => 'commerce_invoices_enabled', 'parent' => '', 'group' => 'invoices', 'default' => 1,
				'title' => KText::_('COMPLIANCE_FEATURE_INVOICES', 'Invoices for checkout orders'),
				'text' => KText::_('COMPLIANCE_FEATURE_INVOICES_TEXT', 'Made when an order is paid, mailed and in the customer\'s account.'),
			),
			'einvoices' => array(
				'setting' => 'einvoices_enabled', 'parent' => 'invoices', 'group' => 'invoices', 'default' => 0,
				'title' => KText::_('COMPLIANCE_FEATURE_EINVOICES', 'E-invoices'),
				'text' => KText::_('COMPLIANCE_FEATURE_EINVOICES_TEXT', 'ZUGFeRD, XRechnung or Peppol file next to each invoice.'),
			),
			'cookie_consent' => array(
				'setting' => 'consent_required', 'parent' => '', 'group' => 'privacy', 'default' => 1,
				'title' => KText::_('COMPLIANCE_FEATURE_COOKIES', 'Wait for cookie consent'),
				'text' => KText::_('COMPLIANCE_FEATURE_COOKIES_TEXT', 'Analytics, maps and videos load after the visitor\'s yes.'),
			),
			'staff_audit' => array(
				'setting' => 'staff_audit_enabled', 'parent' => '', 'group' => 'privacy', 'default' => 1,
				'title' => KText::_('COMPLIANCE_FEATURE_STAFF_AUDIT', 'Record who opens customer data'),
				'text' => KText::_('COMPLIANCE_FEATURE_STAFF_AUDIT_TEXT', 'The Staff activity list.'),
			),
			'ai_chat_consent' => array(
				'setting' => 'ai_ask_consent', 'parent' => '', 'group' => 'privacy', 'default' => 0, 'addon' => ConfigboxLicense::ADDON_AI,
				'title' => KText::_('COMPLIANCE_FEATURE_AI_CONSENT', 'Ask before the AI chat'),
				'text' => KText::_('COMPLIANCE_FEATURE_AI_CONSENT_TEXT', 'An “I agree” click before the first message.'),
			),
			'privacy_tools' => array(
				'setting' => '', 'parent' => '', 'group' => 'privacy', 'default' => 1,
				'title' => KText::_('COMPLIANCE_FEATURE_PRIVACY_TOOLS', 'Data protection tools'),
				'text' => KText::_('COMPLIANCE_FEATURE_PRIVACY_TOOLS_TEXT', 'Answering a customer\'s request to see or delete their data is a duty almost everywhere. They do nothing by themselves.'),
			),
			'accessibility' => array(
				'setting' => '', 'parent' => '', 'group' => 'storefront', 'default' => 1,
				'title' => KText::_('COMPLIANCE_FEATURE_ACCESSIBILITY', 'Accessibility'),
				'text' => KText::_('COMPLIANCE_FEATURE_ACCESSIBILITY_TEXT', 'Skip link, visible focus, error summary. Nothing to turn off.'),
			),
		);

		foreach ($features as $key => &$feature) {
			$feature['key'] = $key;
			$feature += array('euOnly' => false, 'addon' => '', 'offered' => null);
		}
		unset($feature);

		KenedoObserver::triggerEvent('onConfigboxGetComplianceFeatures', array(&$features));

		self::$features = $features;
		return self::$features;
	}

	/**
	 * @return string[] group key => heading, in the order of the list
	 */
	public static function getGroups() {
		return array(
			'consumers' => KText::_('COMPLIANCE_GROUP_CONSUMERS', 'Selling to consumers'),
			'eu_tax' => KText::_('COMPLIANCE_GROUP_EU_TAX', 'Taxes in the EU'),
			'other_tax' => KText::_('COMPLIANCE_GROUP_OTHER_TAX', 'Other taxes'),
			'invoices' => KText::_('COMPLIANCE_GROUP_INVOICES', 'Invoices'),
			'privacy' => KText::_('COMPLIANCE_GROUP_PRIVACY', 'Data protection'),
			'storefront' => KText::_('COMPLIANCE_GROUP_STOREFRONT', 'Storefront'),
		);
	}

	/**
	 * @param string $feature
	 * @return array|null
	 */
	public static function getFeature($feature) {
		$features = self::getFeatures();
		return isset($features[$feature]) ? $features[$feature] : null;
	}

	/**
	 * @param string $feature
	 * @return string The setting that switches it ('' for a built-in row or an unknown key)
	 */
	public static function getSettingOfFeature($feature) {
		$definition = self::getFeature($feature);
		return $definition ? (string) $definition['setting'] : '';
	}

	/**
	 * @param string $setting
	 * @return string The feature the setting switches, '' if none
	 */
	public static function getFeatureOfSetting($setting) {
		foreach (self::getFeatures() as $key => $feature) {
			if ($feature['setting'] !== '' && $feature['setting'] === $setting) {
				return $key;
			}
		}
		return '';
	}

	/**
	 * @param string $feature
	 * @return string[] The features that need it
	 */
	public static function getDependents($feature) {
		$out = array();
		foreach (self::getFeatures() as $key => $definition) {
			if ($definition['parent'] === $feature) {
				$out[] = $key;
			}
		}
		return $out;
	}

	/**
	 * Whether the feature is a switch this store has: its setting is a field of the settings on this platform (the legal
	 * checkout and invoices are not on Magento, where the host checks out), the store is in the EU for an EU-only one,
	 * and its add-on is in the licence.
	 *
	 * @param string        $feature
	 * @param string|null   $countryIso        The store's country (null: as in Store information)
	 * @param string[]|null $availableSettings The settings shown on this platform (null: asks the settings model -
	 *                                         ConfigboxModelConfig passes its own while it builds its definitions)
	 * @return bool
	 */
	public static function isSwitchable($feature, $countryIso = null, $availableSettings = null) {

		$definition = self::getFeature($feature);

		if (!$definition || $definition['setting'] === '') {
			return false;
		}

		if ($definition['addon'] !== '' && !ConfigboxLicense::has($definition['addon'])) {
			return false;
		}

		if (!self::isOffered($feature)) {
			return false;
		}

		if ($definition['euOnly'] && !self::isEuCountry(($countryIso === null) ? self::getStoreCountryIso() : $countryIso)) {
			return false;
		}

		if ($availableSettings === null) {
			$availableSettings = self::getAvailableSettings();
		}

		return in_array($definition['setting'], $availableSettings, true);
	}

	/**
	 * @param string $feature
	 * @return bool Whether this platform offers the feature at all (its `offered` callable; true without one). Not
	 *              offered: off, no switch, no recommendation - e.g. the One-Stop Shop where the host shop taxes its
	 *              own orders (ConfigboxOss::isOffered()).
	 */
	public static function isOffered($feature) {

		$definition = self::getFeature($feature);

		if (!$definition) {
			return false;
		}

		if (empty($definition['offered'])) {
			return true;
		}

		return is_callable($definition['offered']) ? (bool) call_user_func($definition['offered']) : true;
	}

	/**
	 * The `offered` callable of the legal checkout and the withdrawal button: they exist only where ConfigBox runs the
	 * checkout. Where the host shop does (Magento), its checkout and its legal texts are the store's business in the
	 * host - the features are off there, no switch, and nothing in the setup assistant waits for them.
	 *
	 * @return bool
	 */
	public static function isOwnCheckout() {
		return !ConfigboxCommerce2Settings::hostOwnsCheckout();
	}

	/**
	 * @return string[] The settings that show on this platform (a property exists everywhere; 'platforms' says where
	 *                  it shows)
	 */
	public static function getAvailableSettings() {
		$out = array();
		foreach (KenedoModel::getModel('ConfigboxModelConfig')->getProperties() as $name => $property) {
			if ($property->appliesToThisPlatform()) {
				$out[] = (string) $name;
			}
		}
		return $out;
	}

	/** @var string[]|null getSettingsNotOnThisPlatform() */
	protected static $settingsNotOnThisPlatform = null;

	/**
	 * The settings whose property says it is not for this platform (its 'platforms'). A setting the settings do not
	 * know at all - a store's own feature keeping its switch elsewhere - is not among them. Once per request:
	 * isFeatureOn() is asked on every price and invoice.
	 *
	 * @return string[]
	 */
	protected static function getSettingsNotOnThisPlatform() {
		if (self::$settingsNotOnThisPlatform === null) {
			$out = array();
			foreach (KenedoModel::getModel('ConfigboxModelConfig')->getProperties() as $name => $property) {
				if (!$property->appliesToThisPlatform()) {
					$out[] = (string) $name;
				}
			}
			self::$settingsNotOnThisPlatform = $out;
		}
		return self::$settingsNotOnThisPlatform;
	}

	/**
	 * Whether the feature is on: offered on this platform, its add-on licensed, its setting one this platform has, and
	 * the setting on. Not the EU check of isSwitchable(): a store outside the EU keeps the stored answer.
	 *
	 * @param string $feature
	 * @return bool Whether it is switched on now. A built-in row is always on; an unknown key is off.
	 */
	public static function isFeatureOn($feature) {

		$definition = self::getFeature($feature);

		if (!$definition) {
			return false;
		}

		if ($definition['setting'] === '') {
			return true;
		}

		if (!self::isOffered($feature)) {
			return false;
		}

		// Its add-on is not in the licence: the feature is not there to be on.
		if ($definition['addon'] !== '' && !ConfigboxLicense::has($definition['addon'])) {
			return false;
		}

		// A setting that does not apply to this platform (invoices and e-invoices on Magento, where the host shop
		// makes them): ConfigBox does none of it here, whatever the column holds - its default 1 included.
		if (in_array($definition['setting'], self::getSettingsNotOnThisPlatform(), true)) {
			return false;
		}

		$default = (string) (int) $definition['default'];
		$value = (string) CbSettings::getInstance()->get($definition['setting'], $default);

		return ($value === '1');
	}

	// ================================================================================================
	// The store's answers
	// ================================================================================================

	/**
	 * The store's country reads its one column, not the whole store record: the settings' property definitions ask for
	 * it (the withdrawal period's help), and those are read while migrating too (update 3.8.29, KLog's limits) - before
	 * later updates add columns the store record's model names (shopcompanyname, 3.8.521), which failed every fresh
	 * install's log with "Unknown column".
	 *
	 * @return string The store's country as ISO 3166 alpha-2 ('' while Store information has none)
	 */
	public static function getStoreCountryIso() {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `country_id` FROM `#__configbox_shopdata` WHERE `id` = :id", array('id' => (int) ConfigboxStoreHelper::getStoreId()));
		$countryId = (int) $db->loadResult();
		if (!$countryId) {
			return '';
		}
		return strtoupper(trim((string) ConfigboxCountryHelper::getCountry2Code($countryId)));
	}

	/**
	 * @param string $iso
	 * @return string The country's name in the reader's language ('' for none)
	 */
	public static function getCountryName($iso) {
		$iso = strtoupper(trim((string) $iso));
		if ($iso === '') {
			return '';
		}
		$id = (int) ConfigboxCountryHelper::getCountryIdByCountry2Code($iso);
		$name = $id ? (string) ConfigboxCountryHelper::getCountryName($id) : $iso;
		return ConfigboxCountryHelper::getLocalizedName($iso, $name);
	}

	/**
	 * @param string $iso
	 * @return bool
	 */
	public static function isEuCountry($iso) {
		return in_array(strtoupper((string) $iso), ConfigboxTaxTreatment::EU_COUNTRIES, true);
	}

	/**
	 * @return string consumers | businesses | both ("Who buys from you?")
	 */
	public static function getBuyerTypes() {
		$value = (string) CbSettings::getInstance()->get('buyer_types', self::BUYERS_BOTH);
		return in_array($value, array(self::BUYERS_CONSUMERS, self::BUYERS_BUSINESSES, self::BUYERS_BOTH), true) ? $value : self::BUYERS_BOTH;
	}

	/**
	 * @return string[] home, region, world - those ticked ("Where do you deliver?"); [] while never answered
	 */
	public static function getDeliveryAreas() {
		return self::cleanDeliveryAreas((string) CbSettings::getInstance()->get('delivery_areas', ''));
	}

	/**
	 * @param string|string[] $areas
	 * @return string[]
	 */
	public static function cleanDeliveryAreas($areas) {
		if (!is_array($areas)) {
			$areas = explode(',', (string) $areas);
		}
		$areas = array_map('trim', array_map('strval', $areas));
		return array_values(array_intersect(array(self::AREA_HOME, self::AREA_REGION, self::AREA_WORLD), $areas));
	}

	// ================================================================================================
	// Rules
	// ================================================================================================

	/**
	 * @return array lastChecked, profiles - the shipped data with the store's own over it
	 */
	public static function getRules() {

		if (self::$rules !== null) {
			return self::$rules;
		}

		$rules = require(__DIR__.'/data/compliance_rules.php');

		$customFile = KenedoPlatform::p()->getDirCustomization().'/compliance/country_rules.php';
		if (is_file($customFile)) {
			$own = require($customFile);
			if (is_array($own)) {
				$rules = array_replace_recursive($rules, $own);
			}
		}

		KenedoObserver::triggerEvent('onConfigboxGetComplianceRules', array(&$rules));

		self::$rules = is_array($rules) ? $rules : array('lastChecked' => '', 'profiles' => array());
		return self::$rules;
	}

	/**
	 * Forgets what was read (a test, or a customization that changed while the request runs).
	 */
	public static function forget() {
		self::$rules = null;
		self::$features = null;
		self::$settingsNotOnThisPlatform = null;
	}

	/**
	 * @return string Y-m-d, when the rules were last checked
	 */
	public static function getLastChecked() {
		$rules = self::getRules();
		return isset($rules['lastChecked']) ? (string) $rules['lastChecked'] : '';
	}

	/**
	 * @param string $iso
	 * @return string The profile that holds the country's rules: its own, EU for a member state without one, default
	 */
	public static function getProfileKey($iso) {
		$iso = strtoupper(trim((string) $iso));
		$rules = self::getRules();
		if ($iso !== '' && isset($rules['profiles'][$iso])) {
			return $iso;
		}
		if (self::isEuCountry($iso) && isset($rules['profiles']['EU'])) {
			return 'EU';
		}
		return 'default';
	}

	/**
	 * @param string $iso
	 * @return array noRules, delivery (home, region, world labels, %s filled in), rules (the extends chain resolved),
	 *               retention and withdrawal where the chain has them
	 */
	public static function getProfile($iso) {

		$rules = self::getRules();
		$key = self::getProfileKey($iso);
		$chain = array();
		$seen = array();

		while ($key !== '' && isset($rules['profiles'][$key]) && !isset($seen[$key])) {
			$seen[$key] = true;
			array_unshift($chain, $rules['profiles'][$key]);
			$key = isset($rules['profiles'][$key]['extends']) ? (string) $rules['profiles'][$key]['extends'] : '';
		}

		$profile = array('noRules' => false, 'delivery' => array(), 'rules' => array());
		foreach ($chain as $part) {
			if (isset($part['delivery'])) {
				$profile['delivery'] = array_merge($profile['delivery'], (array) $part['delivery']);
			}
			if (isset($part['rules'])) {
				$profile['rules'] = array_merge($profile['rules'], (array) $part['rules']);
			}
			if (isset($part['retention'])) {
				$profile['retention'] = (array) $part['retention'];
			}
			if (isset($part['withdrawal'])) {
				$profile['withdrawal'] = (array) $part['withdrawal'];
			}
			$profile['noRules'] = !empty($part['noRules']);
		}

		$name = self::getCountryName($iso);
		foreach ($profile['delivery'] as $area => $label) {
			$profile['delivery'][$area] = ((string) $label === '') ? '' : sprintf((string) $label, $name);
		}
		$profile['delivery'] += array(self::AREA_HOME => '', self::AREA_REGION => '', self::AREA_WORLD => '');

		return $profile;
	}

	/**
	 * What the rules say for each feature listed for the country, with the store's answers.
	 *
	 * @param string|null   $iso    null: the store's country
	 * @param string|null   $buyers null: the store's answer
	 * @param string[]|null $areas  null: the store's answer
	 * @param string[]|null $availableSettings see isSwitchable()
	 * @return array[] feature key => feature (getFeatures()) + level, badge (the badge's text), why, preset (0|1 for a
	 *                 switch), switchable - whether it is on now: isFeatureOn()
	 */
	public static function getRecommendations($iso = null, $buyers = null, $areas = null, $availableSettings = null) {

		$iso = ($iso === null) ? self::getStoreCountryIso() : strtoupper((string) $iso);
		$buyers = ($buyers === null) ? self::getBuyerTypes() : (string) $buyers;
		$areas = ($areas === null) ? self::getDeliveryAreas() : self::cleanDeliveryAreas($areas);
		$homeOnly = ($areas === array(self::AREA_HOME));

		$profile = self::getProfile($iso);
		$out = array();

		foreach (self::getFeatures() as $key => $feature) {

			if (!isset($profile['rules'][$key]) || !is_array($profile['rules'][$key])) {
				continue;
			}

			$rule = $profile['rules'][$key];

			if ($buyers === self::BUYERS_BUSINESSES && isset($rule['businessesOnly'])) {
				$rule = $rule['businessesOnly'] + array('preset' => null);
			}
			elseif ($buyers === self::BUYERS_CONSUMERS && isset($rule['consumersOnly'])) {
				$rule = $rule['consumersOnly'] + array('preset' => null);
			}

			if ($homeOnly && isset($rule['homeOnly'])) {
				$rule = $rule['homeOnly'] + array('preset' => null);
			}

			$level = isset($rule['level']) ? (string) $rule['level'] : self::LEVEL_CHOICE;
			// Not on this platform at all: no row, whatever the country's rules say
			if (!self::isOffered($key)) {
				continue;
			}

			$switchable = self::isSwitchable($key, $iso, $availableSettings);

			// A built-in row stays built-in; a switch the store does not have here is no row
			if ($feature['setting'] !== '' && !$switchable && !in_array($level, array(self::LEVEL_NOT_FOR_COUNTRY, self::LEVEL_NOT_NEEDED), true)) {
				continue;
			}

			if (isset($rule['preset']) && $rule['preset'] !== null) {
				$preset = (int) $rule['preset'];
			}
			elseif (in_array($level, array(self::LEVEL_REQUIRED, self::LEVEL_RECOMMENDED), true)) {
				$preset = 1;
			}
			elseif (in_array($level, array(self::LEVEL_NOT_NEEDED, self::LEVEL_NOT_FOR_COUNTRY), true)) {
				$preset = 0;
			}
			else {
				$preset = (int) $feature['default'];
			}

			$out[$key] = $feature + array(
				'level' => $level,
				'badge' => (isset($rule['badge']) && (string) $rule['badge'] !== '') ? (string) $rule['badge'] : self::getLevelLabel($level),
				'why' => isset($rule['why']) ? (string) $rule['why'] : '',
				'law' => isset($rule['law']) ? (string) $rule['law'] : '',
				'since' => isset($rule['since']) ? (string) $rule['since'] : '',
				'audience' => isset($rule['audience']) ? (string) $rule['audience'] : '',
				'preset' => $preset,
				'switchable' => $switchable,
			);
		}

		return $out;
	}

	/**
	 * The S-kb agent's question: whether the law requires the feature for a store in that country, with the store's
	 * own answer to "Who buys from you?" and "Where do you deliver?".
	 *
	 * @param string $feature
	 * @param string $countryIso2
	 * @return bool
	 */
	public static function isRequired($feature, $countryIso2) {
		$recommendations = self::getRecommendations((string) $countryIso2);
		return isset($recommendations[$feature]) && $recommendations[$feature]['level'] === self::LEVEL_REQUIRED;
	}

	/**
	 * @param string $level
	 * @return string The badge's text
	 */
	public static function getLevelLabel($level) {
		switch ($level) {
			case self::LEVEL_REQUIRED:        return KText::_('COMPLIANCE_LEVEL_REQUIRED', 'Required by law');
			case self::LEVEL_RECOMMENDED:     return KText::_('COMPLIANCE_LEVEL_RECOMMENDED', 'Recommended');
			case self::LEVEL_NOT_NEEDED:      return KText::_('COMPLIANCE_LEVEL_NOT_NEEDED', 'Not needed');
			case self::LEVEL_NOT_FOR_COUNTRY: return KText::_('COMPLIANCE_LEVEL_NOT_FOR_COUNTRY', 'Not for your country');
			case self::LEVEL_BUILTIN:         return KText::_('COMPLIANCE_LEVEL_BUILTIN', 'Built in');
		}
		return KText::_('COMPLIANCE_LEVEL_CHOICE', 'Your choice');
	}

	/**
	 * @return array[] level => heading of the result list, in the list's order
	 */
	public static function getLevelHeadings() {
		return array(
			self::LEVEL_REQUIRED => KText::_('COMPLIANCE_HEADING_REQUIRED', 'Required by law for your store'),
			self::LEVEL_RECOMMENDED => KText::_('COMPLIANCE_HEADING_RECOMMENDED', 'Recommended'),
			self::LEVEL_CHOICE => KText::_('COMPLIANCE_HEADING_CHOICE', 'Your choice – can stay off'),
			self::LEVEL_NOT_NEEDED => KText::_('COMPLIANCE_HEADING_NOT_NEEDED', 'Not needed'),
			self::LEVEL_BUILTIN => KText::_('COMPLIANCE_HEADING_BUILTIN', 'Built in – always on'),
			self::LEVEL_NOT_FOR_COUNTRY => KText::_('COMPLIANCE_HEADING_NOT_FOR_COUNTRY', 'Not for your country'),
		);
	}

	/**
	 * "Germany · consumers and businesses · delivering in the EU" - the line on top of the switches.
	 *
	 * @return string '' while the store has no country
	 */
	public static function getSummaryLine() {

		$iso = self::getStoreCountryIso();
		if ($iso === '') {
			return '';
		}

		$parts = array(self::getCountryName($iso));

		switch (self::getBuyerTypes()) {
			case self::BUYERS_CONSUMERS:  $parts[] = KText::_('COMPLIANCE_SUMMARY_CONSUMERS', 'consumers'); break;
			case self::BUYERS_BUSINESSES: $parts[] = KText::_('COMPLIANCE_SUMMARY_BUSINESSES', 'businesses only'); break;
			default:                      $parts[] = KText::_('COMPLIANCE_SUMMARY_BOTH', 'consumers and businesses');
		}

		$areas = self::getDeliveryAreas();
		if (in_array(self::AREA_WORLD, $areas, true)) {
			$parts[] = KText::_('COMPLIANCE_SUMMARY_WORLD', 'delivering abroad');
		}
		elseif (in_array(self::AREA_REGION, $areas, true)) {
			$parts[] = self::isEuCountry($iso) ? KText::_('COMPLIANCE_SUMMARY_EU', 'delivering in the EU') : KText::_('COMPLIANCE_SUMMARY_REGION', 'delivering in your country');
		}
		elseif ($areas) {
			$parts[] = KText::_('COMPLIANCE_SUMMARY_HOME', 'delivering at home');
		}

		return implode(' · ', $parts);
	}

	// ================================================================================================
	// The disclaimer
	// ================================================================================================

	/**
	 * One of the disclaimer's texts. A store may reword them in overrides.ini, but not empty them: an empty override
	 * falls back to the shipped wording.
	 *
	 * @param string $kind short | long | tick | ai
	 * @return string
	 */
	public static function getDisclaimer($kind = 'short') {

		$texts = array(
			'short' => array('COMPLIANCE_DISCLAIMER_SHORT', 'Our best effort, based on careful research – not legal or tax advice. CBCRV LLC, the licensor of CBX, accepts no responsibility for decisions based on it. Please check with your own adviser.'),
			'long' => array('COMPLIANCE_DISCLAIMER_LONG', 'We researched these rules carefully and keep them up to date as well as we can. Still, laws differ from country to country, they change, and only you know your business. Nothing in CBX is legal or tax advice, and CBCRV LLC, the licensor of CBX, takes no responsibility for whether your store meets the law. Please have your setup checked by your own lawyer or tax adviser.'),
			'tick' => array('COMPLIANCE_DISCLAIMER_TICK', 'I understand that these recommendations are not legal or tax advice, and that I decide what my store needs – with my own adviser where I am unsure.'),
			'ai' => array('COMPLIANCE_DISCLAIMER_AI', 'Best effort, not legal or tax advice – please check with your adviser.'),
		);

		$text = isset($texts[$kind]) ? $texts[$kind] : $texts['short'];
		$value = trim((string) KText::_($text[0], $text[1]));

		return ($value === '' || $value === $text[0]) ? $text[1] : $value;
	}

	/**
	 * What the dialog for turning off a required feature says first: "For a store in Germany that sells to consumers,
	 * EU law has required this since Jun 19, 2026." - from the rule's law, since and audience. A rule without a law
	 * gives "For a store in Germany, the law requires this." and its why.
	 *
	 * @param array  $recommendation getRecommendations() entry
	 * @param string $countryName
	 * @param string|null $buyers null: the store's answer to "Who buys from you?" - decides the audience when the
	 *                            rule names none (consumers, or businesses for a store that sells to businesses only)
	 * @return string
	 */
	public static function getRequiredText(array $recommendation, $countryName, $buyers = null) {

		$law = isset($recommendation['law']) ? trim((string) $recommendation['law']) : '';
		$why = isset($recommendation['why']) ? trim((string) $recommendation['why']) : '';

		if ($law === '') {
			$text = sprintf(KText::_('COMPLIANCE_REQUIRED_PLAIN', 'For a store in %s, the law requires this.'), $countryName);
			return ($why !== '') ? $text.' '.$why : $text;
		}

		$audience = isset($recommendation['audience']) ? (string) $recommendation['audience'] : '';
		if ($audience === '') {
			$buyers = ($buyers === null) ? self::getBuyerTypes() : (string) $buyers;
			$audience = ($buyers === self::BUYERS_BUSINESSES) ? 'businesses' : 'consumers';
		}

		$since = isset($recommendation['since']) ? trim((string) $recommendation['since']) : '';
		$date = ($since !== '') ? self::formatDay($since) : '';

		$texts = array(
			'consumers' => array(
				KText::_('COMPLIANCE_REQUIRED_CONSUMERS_SINCE', 'For a store in %1$s that sells to consumers, %2$s has required this since %3$s.'),
				KText::_('COMPLIANCE_REQUIRED_CONSUMERS', 'For a store in %1$s that sells to consumers, %2$s requires this.'),
			),
			'businesses' => array(
				KText::_('COMPLIANCE_REQUIRED_BUSINESSES_SINCE', 'For a store in %1$s that sells to businesses, %2$s has required this since %3$s.'),
				KText::_('COMPLIANCE_REQUIRED_BUSINESSES', 'For a store in %1$s that sells to businesses, %2$s requires this.'),
			),
			'all' => array(
				KText::_('COMPLIANCE_REQUIRED_ALL_SINCE', 'For a store in %1$s, %2$s has required this since %3$s.'),
				KText::_('COMPLIANCE_REQUIRED_ALL', 'For a store in %1$s, %2$s requires this.'),
			),
		);
		$pair = isset($texts[$audience]) ? $texts[$audience] : $texts['consumers'];

		return ($date !== '') ? sprintf($pair[0], $countryName, $law, $date) : sprintf($pair[1], $countryName, $law);
	}

	/**
	 * How long orders are kept, by the country's rules: the preset of "Keep orders for ... years" and its note.
	 *
	 * @param string|null $iso null: the store's country
	 * @return array years (int), note (string)
	 */
	public static function getRetention($iso = null) {
		$iso = ($iso === null) ? self::getStoreCountryIso() : strtoupper((string) $iso);
		$profile = self::getProfile($iso);
		if (empty($profile['retention'])) {
			$rules = self::getRules();
			$profile['retention'] = isset($rules['profiles']['default']['retention']) ? (array) $rules['profiles']['default']['retention'] : array();
		}
		return array(
			'years' => isset($profile['retention']['years']) ? (int) $profile['retention']['years'] : 10,
			'note' => isset($profile['retention']['note']) ? (string) $profile['retention']['note'] : '',
		);
	}

	/**
	 * The consumer's right of withdrawal as the law of the country sets it (profile key withdrawal of the country rules):
	 * the figures the withdrawal policy template, the text after a withdrawal and the period's help put in. A figure the
	 * rules do not have is null - the texts then say it without a number.
	 *
	 * @param string|null $iso null: the store's country
	 * @return array periodDays (the least period the law gives), returnDays (the consumer sends the goods back within),
	 *               refundDays (the store refunds within) - each int or null -, source (the law, '' when unknown)
	 */
	public static function getWithdrawalTerms($iso = null) {
		$iso = ($iso === null) ? self::getStoreCountryIso() : strtoupper((string) $iso);
		$profile = self::getProfile($iso);
		$terms = isset($profile['withdrawal']) ? (array) $profile['withdrawal'] : array();
		$out = array('source' => isset($terms['source']) ? (string) $terms['source'] : '', 'goodsStart' => isset($terms['goodsStart']) ? (string) $terms['goodsStart'] : '');
		foreach (array('periodDays', 'returnDays', 'refundDays') as $key) {
			$out[$key] = (isset($terms[$key]) && (int) $terms[$key] > 0) ? (int) $terms[$key] : null;
		}
		return $out;
	}

	/**
	 * The help of the withdrawal period's field (Settings and the setup assistant's legal step): the least period the law
	 * of the store's country gives, or '' where the country rules have no figure.
	 *
	 * @param string|null $iso null: the store's country
	 * @return string
	 */
	public static function getWithdrawalPeriodHelp($iso = null) {
		$iso = ($iso === null) ? self::getStoreCountryIso() : strtoupper((string) $iso);
		$terms = self::getWithdrawalTerms($iso);
		if ($terms['periodDays'] === null || $iso === '') {
			return '';
		}
		return sprintf(KText::_('WITHDRAWAL_PERIOD_LAW_HELP', 'For a store in %1$s, the law gives consumers at least %2$s days.'), self::getCountryName($iso), $terms['periodDays']);
	}

	/**
	 * The help of "The period starts" (Settings and the setup assistant's legal step): when the law of the store's
	 * country starts the period for goods (the profile's withdrawal goodsStart), and what CBX counts from - or only the
	 * latter where the country rules do not say.
	 *
	 * @param string|null $iso null: the store's country
	 * @return string
	 */
	public static function getWithdrawalStartHelp($iso = null) {
		$iso = ($iso === null) ? self::getStoreCountryIso() : strtoupper((string) $iso);
		$terms = self::getWithdrawalTerms($iso);
		$counts = KText::_('WITHDRAWAL_PERIOD_START_COUNTS_DELIVERY', 'CBX counts from the day the order is marked as shipped, plus your days for delivery. Let the period start with the order only for services and digital content.');
		if ($terms['goodsStart'] !== 'receipt' || $iso === '') {
			return $counts;
		}
		return sprintf(KText::_('WITHDRAWAL_PERIOD_START_LAW_HELP', 'For goods, the law in %s starts the period on the day the customer receives them.'), self::getCountryName($iso)).' '.$counts;
	}

	/**
	 * The help of "Days for delivery" (Settings and the setup assistant's legal step, ConfigboxWithdrawal::getDeliveryDays()).
	 * No law of the country rules sets a number of days for the way to the customer - the period runs from the actual
	 * receipt - so the help names none and says whose estimate it is.
	 *
	 * @return string
	 */
	public static function getWithdrawalDeliveryDaysHelp() {
		return KText::_('WITHDRAWAL_DELIVERY_DAYS_HELP', 'Your shop doesn\'t know the day a customer receives the goods. These days are added to the day you mark the order as shipped, and the withdrawal period starts after them. No law sets this number: the period starts when the customer really receives the goods, and if in doubt you must be able to show when that was. Choose enough days for your slowest delivery – with too few, the button closes while the customer can still withdraw.');
	}

	/**
	 * @param string $profileKey a key of the rules' profiles (EU, GB, ...)
	 * @param string $feature
	 * @return string Y-m-d from when the law requires the feature there (the rule's since), '' for none
	 */
	public static function getRuleSince($profileKey, $feature) {
		$rules = self::getRules();
		return isset($rules['profiles'][$profileKey]['rules'][$feature]['since']) ? (string) $rules['profiles'][$profileKey]['rules'][$feature]['since'] : '';
	}

	/**
	 * @param string $ymd Y-m-d, a day of the country rules (since, from)
	 * @return string The day in the reader's date format
	 */
	public static function formatDay($ymd) {
		// Noon, so that no reader's time zone moves the day
		return KenedoTimeHelper::getFormatted(trim((string) $ymd).' 12:00:00', 'date');
	}

	/**
	 * The texts of the switches' dialogs (configbox/adminComplianceSwitches), for data-compliance-texts.
	 *
	 * @return string[]
	 */
	public static function getDialogTexts() {
		return array(
			'parentOffTitle' => KText::_('COMPLIANCE_DIALOG_PARENT_OFF_TITLE', 'Turn off “%s”?'),
			'parentOffWith' => KText::_('COMPLIANCE_DIALOG_PARENT_OFF_WITH', '%s goes off with it.'),
			'keepOn' => KText::_('COMPLIANCE_DIALOG_KEEP_ON', 'Keep on'),
			'turnBothOff' => KText::_('COMPLIANCE_DIALOG_TURN_BOTH_OFF', 'Turn both off'),
			'turnOff' => KText::_('COMPLIANCE_DIALOG_TURN_OFF', 'Turn off'),
			'childOnTitle' => KText::_('COMPLIANCE_DIALOG_CHILD_ON_TITLE', '“%1$s” needs “%2$s”'),
			'childOnText' => KText::_('COMPLIANCE_DIALOG_CHILD_ON_TEXT', '“%1$s” works only together with “%2$s”. Turn on “%2$s” as well?'),
			'cancel' => KText::_('COMPLIANCE_DIALOG_CANCEL', 'Cancel'),
			'turnBothOn' => KText::_('COMPLIANCE_DIALOG_TURN_BOTH_ON', 'Turn both on'),
			'requiredTitle' => KText::_('COMPLIANCE_DIALOG_REQUIRED_TITLE', 'Turn off “%s”?'),
			'turnOffAnyway' => KText::_('COMPLIANCE_DIALOG_TURN_OFF_ANYWAY', 'Turn off anyway'),
			'and' => KText::_('COMPLIANCE_DIALOG_AND', 'and'),
		);
	}

	/**
	 * @return string HTML: the "Why we say this" link (the help article, in the help drawer)
	 */
	public static function getWhyLinkHtml() {
		return ConfigboxHelpHelper::getArticleLinkHtml(self::HELP_ARTICLE, KText::_('COMPLIANCE_WHY_WE_SAY_THIS', 'Why we say this'), self::HELP_ANCHOR);
	}

	/**
	 * @return object|null The confirmation of the disclaimer: user_name, created_at (UTC) - null while nobody ticked it
	 */
	public static function getDisclaimerConfirmation() {
		if (!ConfigboxUpdateHelper::tableExists('#__cbx_compliance_log')) {
			return null;
		}
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_compliance_log` WHERE `action` = :action ORDER BY `id` DESC LIMIT 1", array('action' => self::ACTION_DISCLAIMER));
		$row = $db->loadObject();
		return $row ? $row : null;
	}

	/**
	 * @return string "Confirmed by T. Huber on Dec 21, 2026" - '' while nobody ticked it
	 */
	public static function getDisclaimerConfirmationText() {
		$row = self::getDisclaimerConfirmation();
		if (!$row) {
			return '';
		}
		$date = KenedoTimeHelper::getFormatted((string) $row->created_at, 'date');
		return sprintf(KText::_('COMPLIANCE_DISCLAIMER_CONFIRMED', 'Confirmed by %1$s on %2$s'), ((string) $row->user_name !== '') ? (string) $row->user_name : '#'.(int) $row->user_id, $date);
	}

	// ================================================================================================
	// The log
	// ================================================================================================

	/**
	 * @param string $action  ACTION_ constant
	 * @param string $feature
	 * @param string $note
	 */
	public static function log($action, $feature = '', $note = '') {

		if (!ConfigboxUpdateHelper::tableExists('#__cbx_compliance_log')) {
			return;
		}

		$userId = (int) ConfigboxBackOfficeAccounts::getCurrentUserId();
		$account = $userId ? ConfigboxBackOfficeAccounts::getAccount($userId) : null;

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("INSERT INTO `#__cbx_compliance_log` (`created_at`, `action`, `feature`, `country`, `user_id`, `user_name`, `note`) VALUES (:created, :action, :feature, :country, :userId, :userName, :note)", array(
			'created' => gmdate('Y-m-d H:i:s'),
			'action' => (string) $action,
			'feature' => ($feature !== '') ? (string) $feature : null,
			'country' => self::getStoreCountryIso() ?: null,
			'userId' => $userId ?: null,
			'userName' => ($account && isset($account->name)) ? (string) $account->name : null,
			'note' => ($note !== '') ? (string) $note : null,
		));
		$db->query();
	}

	/**
	 * Whether the store has run with its switches already - then the setup assistant shows the switches as they are
	 * (marking where they differ from the recommendation) instead of applying the presets: a switch was changed, the
	 * country step was saved before, or orders were placed.
	 *
	 * @return bool
	 */
	public static function isRunningStore() {

		$db = KenedoPlatform::getDb();

		if (ConfigboxUpdateHelper::tableExists('#__cbx_compliance_log')) {
			$db->setPreparedQuery("SELECT COUNT(*) FROM `#__cbx_compliance_log` WHERE `action` IN (:switch, :profile)", array('switch' => self::ACTION_SWITCH, 'profile' => self::ACTION_PROFILE));
			if ((int) $db->loadResult() > 0) {
				return true;
			}
		}

		foreach (array('#__cbx_order', '#__cbcheckout_order_records') as $table) {
			if (ConfigboxUpdateHelper::tableExists($table)) {
				$db->setQuery("SELECT 1 FROM `".$table."` LIMIT 1");
				if ($db->loadResult()) {
					return true;
				}
			}
		}

		return false;
	}

	/**
	 * @return int How many customers and customer groups hold an exemption that is valid today (the dialog of S4 off)
	 */
	public static function countValidExemptions() {
		if (!ConfigboxUpdateHelper::tableExists('#__cbx_tax_exemption')) {
			return 0;
		}
		$today = gmdate('Y-m-d');
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT COUNT(*) FROM `#__cbx_tax_exemption` WHERE `published` = 1
			AND (`valid_from` IS NULL OR `valid_from` <= :fromDate) AND (`expires_on` IS NULL OR `expires_on` >= :untilDate)",
			array('fromDate' => $today, 'untilDate' => $today));
		return (int) $db->loadResult();
	}

	/**
	 * @return int How many invoices exist (the dialog of S5 off says they stay)
	 */
	public static function countInvoices() {
		if (!ConfigboxUpdateHelper::tableExists('#__cbx_invoice')) {
			return 0;
		}
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT COUNT(*) FROM `#__cbx_invoice`");
		return (int) $db->loadResult();
	}

	/**
	 * Records the switches that changed in a settings save, and a required one turned off (with the confirmation the
	 * dialog asked for, if any). Called by ConfigboxModelConfig after it stored.
	 *
	 * @param array  $before         setting => value before the save
	 * @param object $data           what was stored
	 * @param string[] $acknowledged features whose "I have checked with my adviser" was ticked in the dialog; what
	 *                               goes off with one of them (the dialog names it) counts as confirmed too
	 */
	public static function recordChanges(array $before, $data, array $acknowledged = array()) {

		$iso = self::getStoreCountryIso();

		foreach (ConfigboxComplianceGate::getDependents() as $dependent => $parent) {
			if (in_array($parent, $acknowledged, true)) {
				$acknowledged[] = $dependent;
			}
		}

		foreach (self::getFeatures() as $key => $feature) {

			$setting = $feature['setting'];

			if ($setting === '' || !isset($data->$setting) || !array_key_exists($setting, $before)) {
				continue;
			}

			$old = ((string) $before[$setting] === '1');
			$new = ((string) $data->$setting === '1');

			if ($old === $new) {
				continue;
			}

			self::log(self::ACTION_SWITCH, $key, $new ? 'on' : 'off');

			if (!$new) {
				$required = self::isRequired($key, $iso);
				if ($required) {
					self::log(self::ACTION_REQUIRED_OFF, $key, in_array($key, $acknowledged, true) ? 'adviser-confirmed' : 'not-confirmed');
				}
				KenedoObserver::triggerEvent('onConfigboxComplianceFeatureOff', array($key, $iso, $required));
			}
		}
	}

}
