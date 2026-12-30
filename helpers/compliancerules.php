<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Store\Compliance\ComplianceFeatures;
use Rovexo\CbxCore\Store\Compliance\ComplianceLevels;
use Rovexo\CbxCore\Store\Compliance\ComplianceLog;
use Rovexo\CbxCore\Store\Compliance\ComplianceMemory;
use Rovexo\CbxCore\Store\Compliance\ComplianceTexts;
use Rovexo\CbxCore\Store\Compliance\CountryRules;
use Rovexo\CbxCore\Store\Compliance\FeatureRecommendations;
use Rovexo\CbxCore\Store\Compliance\FeatureSwitches;
use Rovexo\CbxCore\Store\Compliance\SettingsFields;
use Rovexo\CbxCore\Store\Compliance\StoreAnswers;
use Rovexo\CbxCore\Store\Compliance\StoreUsage;
use Rovexo\CbxCore\Store\Compliance\SwitchAvailability;
use Rovexo\CbxCore\Store\Compliance\SwitchChanges;
use Rovexo\CbxCore\Store\Compliance\WithdrawalHelpTexts;

/**
 * ConfigboxComplianceRules - the name from before the namespaces: the legal and tax features a store switches on and
 * off (Settings › Legal and tax, the setup assistant's "Your country and the law"), and what the country rules
 * recommend for each. Every method forwards to a service; new code asks for that.
 *
 * Rovexo\CbxCore\Store\Compliance:
 *   ComplianceFeatures      the feature list (getFeatures() and the lookups in it), with its event
 *   FeatureSwitches         whether a feature is on, whether this platform offers it
 *   SwitchAvailability      whether a feature is a switch this store has
 *   SettingsFields          which settings this platform has
 *   StoreAnswers            the store's country, "Who buys from you?" and "Where do you deliver?", the summary line
 *   CountryRules            the rules of helpers/data/compliance_rules.php with the store's own over them, the
 *                           profile of a country, retention and the withdrawal terms
 *   FeatureRecommendations  what the rules say for each feature, and whether one is required by law
 *   ComplianceLevels        required, recommended ... and their words
 *   ComplianceTexts         the disclaimer, the text of a required feature, the dialogs' texts, "Why we say this"
 *   WithdrawalHelpTexts     the help of the withdrawal fields
 *   ComplianceLog           #__cbx_compliance_log: writing a line, who ticked the disclaimer
 *   StoreUsage              whether the store has run already, how many exemptions and invoices there are
 *   SwitchChanges           what follows a settings save that changed a switch
 *   ComplianceMemory        forgets what the request read (forget())
 *
 * THE FEATURES (getFeatures()) are switches over settings of #__cbx_config and its side tables:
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
 *   <customization>/src/Store/Compliance/<Service>.php   a class `CbxCustom\Store\Compliance\<Service>` that extends
 *                                                  the service stands in for it
 *
 * THE LOG (#__cbx_compliance_log): the disclaimer ticked (action disclaimer), a feature switched off that the rules
 * call required for the store (required_off), and every switch change (switch). Kept as proof; never pruned.
 *
 * Arguments are taken as callers always passed them (NULL for a text, a text for a list of areas).
 *
 * @see docs/technical/com_configbox_compliance_switches.md
 * @see docs/customization/com_configbox_compliance.md
 * @see docs/internal/modernization/old-and-new-names.md
 */
class ConfigboxComplianceRules {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	const LEVEL_REQUIRED = ComplianceLevels::REQUIRED;
	const LEVEL_RECOMMENDED = ComplianceLevels::RECOMMENDED;
	const LEVEL_CHOICE = ComplianceLevels::CHOICE;
	const LEVEL_NOT_NEEDED = ComplianceLevels::NOT_NEEDED;
	const LEVEL_NOT_FOR_COUNTRY = ComplianceLevels::NOT_FOR_COUNTRY;
	const LEVEL_BUILTIN = ComplianceLevels::BUILTIN;

	const BUYERS_CONSUMERS = StoreAnswers::BUYERS_CONSUMERS;
	const BUYERS_BUSINESSES = StoreAnswers::BUYERS_BUSINESSES;
	const BUYERS_BOTH = StoreAnswers::BUYERS_BOTH;

	const AREA_HOME = StoreAnswers::AREA_HOME;
	const AREA_REGION = StoreAnswers::AREA_REGION;
	const AREA_WORLD = StoreAnswers::AREA_WORLD;

	const ACTION_DISCLAIMER = ComplianceLog::ACTION_DISCLAIMER;
	const ACTION_REQUIRED_OFF = ComplianceLog::ACTION_REQUIRED_OFF;
	const ACTION_SWITCH = ComplianceLog::ACTION_SWITCH;
	const ACTION_PROFILE = ComplianceLog::ACTION_PROFILE;

	/** The help article on which features a store needs ("Why we say this") */
	const HELP_ARTICLE = ComplianceTexts::HELP_ARTICLE;

	/** Its section on the disclaimer */
	const HELP_ANCHOR = ComplianceTexts::HELP_ANCHOR;

	// ================================================================================================
	// Features
	// ================================================================================================

	/**
	 * @return array[] feature key => setting ('' for a built-in row), parent ('' or a feature key), group (a key of
	 *                 getGroups()), title, text (one line: what it does), default (0|1, a new store's value), euOnly,
	 *                 addon ('' or the ConfigboxLicense add-on it needs), offered (null, or a callable returning whether
	 *                 this platform offers the feature at all - one that is not offered is off, no switch and no
	 *                 recommendation)
	 * @see ComplianceFeatures::getAll()
	 */
	public static function getFeatures() {
		return Cbx::get(ComplianceFeatures::class)->getAll();
	}

	/**
	 * @return string[] group key => heading, in the order of the list
	 * @see ComplianceFeatures::getGroups()
	 */
	public static function getGroups() {
		return Cbx::get(ComplianceFeatures::class)->getGroups();
	}

	/**
	 * @param string $feature
	 * @return array|null
	 * @see ComplianceFeatures::get()
	 */
	public static function getFeature($feature) {
		return Cbx::get(ComplianceFeatures::class)->get((string) $feature);
	}

	/**
	 * @param string $feature
	 * @return string The setting that switches it ('' for a built-in row or an unknown key)
	 * @see ComplianceFeatures::getSettingOf()
	 */
	public static function getSettingOfFeature($feature) {
		return Cbx::get(ComplianceFeatures::class)->getSettingOf((string) $feature);
	}

	/**
	 * @param string $setting
	 * @return string The feature the setting switches, '' if none
	 * @see ComplianceFeatures::getFeatureOfSetting()
	 */
	public static function getFeatureOfSetting($setting) {
		// What is no text is no setting: the old comparison was a strict one
		return is_string($setting) ? Cbx::get(ComplianceFeatures::class)->getFeatureOfSetting($setting) : '';
	}

	/**
	 * @param string $feature
	 * @return string[] The features that need it
	 * @see ComplianceFeatures::getDependents()
	 */
	public static function getDependents($feature) {
		// What is no text is no feature: the old comparison was a strict one
		return is_string($feature) ? Cbx::get(ComplianceFeatures::class)->getDependents($feature) : array();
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
	 * @see SwitchAvailability::isSwitchable()
	 */
	public static function isSwitchable($feature, $countryIso = null, $availableSettings = null) {
		return Cbx::get(SwitchAvailability::class)->isSwitchable(
			(string) $feature,
			($countryIso === null) ? null : (string) $countryIso,
			$availableSettings
		);
	}

	/**
	 * @param string $feature
	 * @return bool Whether this platform offers the feature at all (its `offered` callable; true without one). Not
	 *              offered: off, no switch, no recommendation - e.g. the One-Stop Shop where the host shop taxes its
	 *              own orders (ConfigboxOss::isOffered()).
	 * @see FeatureSwitches::isOffered()
	 */
	public static function isOffered($feature) {
		return Cbx::get(FeatureSwitches::class)->isOffered((string) $feature);
	}

	/**
	 * The `offered` callable of the legal checkout and the withdrawal button: they exist only where ConfigBox runs the
	 * checkout. Where the host shop does (Magento), its checkout and its legal texts are the store's business in the
	 * host - the features are off there, no switch, and nothing in the setup assistant waits for them.
	 *
	 * @return bool
	 * @see FeatureSwitches::isOwnCheckout()
	 */
	public static function isOwnCheckout() {
		return Cbx::get(FeatureSwitches::class)->isOwnCheckout();
	}

	/**
	 * @return string[] The settings that show on this platform (a property exists everywhere; 'platforms' says where
	 *                  it shows)
	 * @see SettingsFields::getOnThisPlatform()
	 */
	public static function getAvailableSettings() {
		return Cbx::get(SettingsFields::class)->getOnThisPlatform();
	}

	/**
	 * Whether the feature is on: offered on this platform, its add-on licensed, its setting one this platform has, and
	 * the setting on. Not the EU check of isSwitchable(): a store outside the EU keeps the stored answer.
	 *
	 * @param string $feature
	 * @return bool Whether it is switched on now. A built-in row is always on; an unknown key is off.
	 * @see FeatureSwitches::isFeatureOn()
	 */
	public static function isFeatureOn($feature) {
		return Cbx::get(FeatureSwitches::class)->isFeatureOn((string) $feature);
	}

	// ================================================================================================
	// The store's answers
	// ================================================================================================

	/**
	 * @return string The store's country as ISO 3166 alpha-2 ('' while Store information has none)
	 * @see StoreAnswers::getCountryCode()
	 */
	public static function getStoreCountryIso() {
		return Cbx::get(StoreAnswers::class)->getCountryCode();
	}

	/**
	 * @param string $iso
	 * @return string The country's name in the reader's language ('' for none)
	 * @see StoreAnswers::getCountryName()
	 */
	public static function getCountryName($iso) {
		return Cbx::get(StoreAnswers::class)->getCountryName((string) $iso);
	}

	/**
	 * @param string $iso
	 * @return bool
	 * @see StoreAnswers::isEuCountry()
	 */
	public static function isEuCountry($iso) {
		return Cbx::get(StoreAnswers::class)->isEuCountry((string) $iso);
	}

	/**
	 * @return string consumers | businesses | both ("Who buys from you?")
	 * @see StoreAnswers::getBuyerTypes()
	 */
	public static function getBuyerTypes() {
		return Cbx::get(StoreAnswers::class)->getBuyerTypes();
	}

	/**
	 * @return string[] home, region, world - those ticked ("Where do you deliver?"); [] while never answered
	 * @see StoreAnswers::getDeliveryAreas()
	 */
	public static function getDeliveryAreas() {
		return Cbx::get(StoreAnswers::class)->getDeliveryAreas();
	}

	/**
	 * @param string|string[] $areas
	 * @return string[]
	 * @see StoreAnswers::cleanDeliveryAreas()
	 */
	public static function cleanDeliveryAreas($areas) {
		return Cbx::get(StoreAnswers::class)->cleanDeliveryAreas(is_array($areas) ? $areas : (string) $areas);
	}

	// ================================================================================================
	// Rules
	// ================================================================================================

	/**
	 * @return array lastChecked, profiles - the shipped data with the store's own over it
	 * @see CountryRules::getAll()
	 */
	public static function getRules() {
		return Cbx::get(CountryRules::class)->getAll();
	}

	/**
	 * Forgets what was read (a test, or a customization that changed while the request runs).
	 *
	 * @see ComplianceMemory::forget()
	 */
	public static function forget() {
		Cbx::get(ComplianceMemory::class)->forget();
	}

	/**
	 * @return string Y-m-d, when the rules were last checked
	 * @see CountryRules::getLastChecked()
	 */
	public static function getLastChecked() {
		return Cbx::get(CountryRules::class)->getLastChecked();
	}

	/**
	 * @param string $iso
	 * @return string The profile that holds the country's rules: its own, EU for a member state without one, default
	 * @see CountryRules::getProfileKey()
	 */
	public static function getProfileKey($iso) {
		return Cbx::get(CountryRules::class)->getProfileKey((string) $iso);
	}

	/**
	 * @param string $iso
	 * @return array noRules, delivery (home, region, world labels, %s filled in), rules (the extends chain resolved),
	 *               retention and withdrawal where the chain has them
	 * @see CountryRules::getProfile()
	 */
	public static function getProfile($iso) {
		return Cbx::get(CountryRules::class)->getProfile((string) $iso);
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
	 * @see FeatureRecommendations::getFor()
	 */
	public static function getRecommendations($iso = null, $buyers = null, $areas = null, $availableSettings = null) {
		return Cbx::get(FeatureRecommendations::class)->getFor(
			($iso === null) ? null : (string) $iso,
			($buyers === null) ? null : (string) $buyers,
			($areas === null || is_array($areas)) ? $areas : (string) $areas,
			$availableSettings
		);
	}

	/**
	 * The S-kb agent's question: whether the law requires the feature for a store in that country, with the store's
	 * own answer to "Who buys from you?" and "Where do you deliver?".
	 *
	 * @param string $feature
	 * @param string $countryIso2
	 * @return bool
	 * @see FeatureRecommendations::isRequired()
	 */
	public static function isRequired($feature, $countryIso2) {
		return Cbx::get(FeatureRecommendations::class)->isRequired((string) $feature, (string) $countryIso2);
	}

	/**
	 * @param string $level
	 * @return string The badge's text
	 * @see ComplianceLevels::getLabel()
	 */
	public static function getLevelLabel($level) {
		// The old switch compared loosely: TRUE was the first level, and what else is no text is no level
		return Cbx::get(ComplianceLevels::class)->getLabel(($level === true) ? ComplianceLevels::REQUIRED : (is_string($level) ? $level : ''));
	}

	/**
	 * @return array[] level => heading of the result list, in the list's order
	 * @see ComplianceLevels::getHeadings()
	 */
	public static function getLevelHeadings() {
		return Cbx::get(ComplianceLevels::class)->getHeadings();
	}

	/**
	 * "Germany · consumers and businesses · delivering in the EU" - the line on top of the switches.
	 *
	 * @return string '' while the store has no country
	 * @see StoreAnswers::getSummaryLine()
	 */
	public static function getSummaryLine() {
		return Cbx::get(StoreAnswers::class)->getSummaryLine();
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
	 * @see ComplianceTexts::getDisclaimer()
	 */
	public static function getDisclaimer($kind = 'short') {
		return Cbx::get(ComplianceTexts::class)->getDisclaimer((string) $kind);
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
	 * @see ComplianceTexts::getRequiredText()
	 */
	public static function getRequiredText(array $recommendation, $countryName, $buyers = null) {
		return Cbx::get(ComplianceTexts::class)->getRequiredText($recommendation, (string) $countryName, ($buyers === null) ? null : (string) $buyers);
	}

	/**
	 * How long orders are kept, by the country's rules: the preset of "Keep orders for ... years" and its note.
	 *
	 * @param string|null $iso null: the store's country
	 * @return array years (int), note (string)
	 * @see CountryRules::getRetention()
	 */
	public static function getRetention($iso = null) {
		return Cbx::get(CountryRules::class)->getRetention(($iso === null) ? null : (string) $iso);
	}

	/**
	 * The consumer's right of withdrawal as the law of the country sets it (profile key withdrawal of the country rules):
	 * the figures the withdrawal policy template, the text after a withdrawal and the period's help put in. A figure the
	 * rules do not have is null - the texts then say it without a number.
	 *
	 * @param string|null $iso null: the store's country
	 * @return array periodDays (the least period the law gives), returnDays (the consumer sends the goods back within),
	 *               refundDays (the store refunds within) - each int or null -, source (the law, '' when unknown)
	 * @see CountryRules::getWithdrawalTerms()
	 */
	public static function getWithdrawalTerms($iso = null) {
		return Cbx::get(CountryRules::class)->getWithdrawalTerms(($iso === null) ? null : (string) $iso);
	}

	/**
	 * The help of the withdrawal period's field (Settings and the setup assistant's legal step): the least period the law
	 * of the store's country gives, or '' where the country rules have no figure.
	 *
	 * @param string|null $iso null: the store's country
	 * @return string
	 * @see WithdrawalHelpTexts::getPeriodHelp()
	 */
	public static function getWithdrawalPeriodHelp($iso = null) {
		return Cbx::get(WithdrawalHelpTexts::class)->getPeriodHelp(($iso === null) ? null : (string) $iso);
	}

	/**
	 * The help of "The period starts" (Settings and the setup assistant's legal step): when the law of the store's
	 * country starts the period for goods (the profile's withdrawal goodsStart), and what CBX counts from - or only the
	 * latter where the country rules do not say.
	 *
	 * @param string|null $iso null: the store's country
	 * @return string
	 * @see WithdrawalHelpTexts::getStartHelp()
	 */
	public static function getWithdrawalStartHelp($iso = null) {
		return Cbx::get(WithdrawalHelpTexts::class)->getStartHelp(($iso === null) ? null : (string) $iso);
	}

	/**
	 * The help of "Days for delivery" (Settings and the setup assistant's legal step, ConfigboxWithdrawal::getDeliveryDays()).
	 * No law of the country rules sets a number of days for the way to the customer - the period runs from the actual
	 * receipt - so the help names none and says whose estimate it is.
	 *
	 * @return string
	 * @see WithdrawalHelpTexts::getDeliveryDaysHelp()
	 */
	public static function getWithdrawalDeliveryDaysHelp() {
		return Cbx::get(WithdrawalHelpTexts::class)->getDeliveryDaysHelp();
	}

	/**
	 * @param string $profileKey a key of the rules' profiles (EU, GB, ...)
	 * @param string $feature
	 * @return string Y-m-d from when the law requires the feature there (the rule's since), '' for none
	 * @see CountryRules::getRuleSince()
	 */
	public static function getRuleSince($profileKey, $feature) {
		return Cbx::get(CountryRules::class)->getRuleSince((string) $profileKey, (string) $feature);
	}

	/**
	 * @param string $ymd Y-m-d, a day of the country rules (since, from)
	 * @return string The day in the reader's date format
	 * @see ComplianceTexts::formatDay()
	 */
	public static function formatDay($ymd) {
		return Cbx::get(ComplianceTexts::class)->formatDay((string) $ymd);
	}

	/**
	 * The texts of the switches' dialogs (configbox/adminComplianceSwitches), for data-compliance-texts.
	 *
	 * @return string[]
	 * @see ComplianceTexts::getDialogTexts()
	 */
	public static function getDialogTexts() {
		return Cbx::get(ComplianceTexts::class)->getDialogTexts();
	}

	/**
	 * @return string HTML: the "Why we say this" link (the help article, in the help drawer)
	 * @see ComplianceTexts::getWhyLinkHtml()
	 */
	public static function getWhyLinkHtml() {
		return Cbx::get(ComplianceTexts::class)->getWhyLinkHtml();
	}

	/**
	 * @return object|null The confirmation of the disclaimer: user_name, created_at (UTC) - null while nobody ticked it
	 * @see ComplianceLog::getDisclaimerConfirmation()
	 */
	public static function getDisclaimerConfirmation() {
		return Cbx::get(ComplianceLog::class)->getDisclaimerConfirmation();
	}

	/**
	 * @return string "Confirmed by T. Huber on Dec 21, 2026" - '' while nobody ticked it
	 * @see ComplianceLog::getDisclaimerConfirmationText()
	 */
	public static function getDisclaimerConfirmationText() {
		return Cbx::get(ComplianceLog::class)->getDisclaimerConfirmationText();
	}

	// ================================================================================================
	// The log
	// ================================================================================================

	/**
	 * @param string $action  ACTION_ constant
	 * @param string $feature
	 * @param string $note
	 * @see ComplianceLog::log()
	 */
	public static function log($action, $feature = '', $note = '') {
		Cbx::get(ComplianceLog::class)->log((string) $action, (string) $feature, (string) $note);
	}

	/**
	 * Whether the store has run with its switches already - then the setup assistant shows the switches as they are
	 * (marking where they differ from the recommendation) instead of applying the presets: the country step was saved
	 * before, a switch was changed, or the store was there before the setup assistant
	 * (ConfigboxSetupAssistant::isNewStore()).
	 *
	 * @return bool
	 * @see StoreUsage::isRunning()
	 */
	public static function isRunningStore() {
		return Cbx::get(StoreUsage::class)->isRunning();
	}

	/**
	 * @return int How many customers and customer groups hold an exemption that is valid today (the dialog of S4 off)
	 * @see StoreUsage::countValidExemptions()
	 */
	public static function countValidExemptions() {
		return Cbx::get(StoreUsage::class)->countValidExemptions();
	}

	/**
	 * @return int How many invoices exist (the dialog of S5 off says they stay)
	 * @see StoreUsage::countInvoices()
	 */
	public static function countInvoices() {
		return Cbx::get(StoreUsage::class)->countInvoices();
	}

	/**
	 * Records the switches that changed in a settings save, and a required one turned off (with the confirmation the
	 * dialog asked for, if any). Called by ConfigboxModelConfig after it stored.
	 *
	 * @param array  $before         setting => value before the save
	 * @param object $data           what was stored
	 * @param string[] $acknowledged features whose "I have checked with my adviser" was ticked in the dialog
	 * @see SwitchChanges::record()
	 */
	public static function recordChanges(array $before, $data, array $acknowledged = array()) {
		// What is no record holds no setting: nothing changed
		Cbx::get(SwitchChanges::class)->record($before, is_object($data) ? $data : new stdClass(), $acknowledged);
	}

}
