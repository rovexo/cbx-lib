<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Store\SetupAssistant\AssistantModels;
use Rovexo\CbxCore\Store\SetupAssistant\CheckoutPayments;
use Rovexo\CbxCore\Store\SetupAssistant\ComplianceStep;
use Rovexo\CbxCore\Store\SetupAssistant\FeatureChoice;
use Rovexo\CbxCore\Store\SetupAssistant\PartnerPricingFix;
use Rovexo\CbxCore\Store\SetupAssistant\RoleCandidates;
use Rovexo\CbxCore\Store\SetupAssistant\RoleChoices;
use Rovexo\CbxCore\Store\SetupAssistant\RoleViews;
use Rovexo\CbxCore\Store\SetupAssistant\SetupDisplay;
use Rovexo\CbxCore\Store\SetupAssistant\SetupFeatures;
use Rovexo\CbxCore\Store\SetupAssistant\SetupJobs;
use Rovexo\CbxCore\Store\SetupAssistant\SetupMemory;
use Rovexo\CbxCore\Store\SetupAssistant\SetupProgress;
use Rovexo\CbxCore\Store\SetupAssistant\SetupRoles;
use Rovexo\CbxCore\Store\SetupAssistant\SetupTerms;
use Rovexo\CbxCore\Store\SetupAssistant\ShippedSteps;
use Rovexo\CbxCore\Store\SetupAssistant\StepCompletion;
use Rovexo\CbxCore\Store\SetupAssistant\StepFieldStore;
use Rovexo\CbxCore\Store\SetupAssistant\StepGuides;
use Rovexo\CbxCore\Store\SetupAssistant\StepKeys;
use Rovexo\CbxCore\Store\SetupAssistant\StepList;
use Rovexo\CbxCore\Store\SetupAssistant\StepStates;
use Rovexo\CbxCore\Store\SetupAssistant\StepSummaries;
use Rovexo\CbxCore\Store\SetupAssistant\StepValues;
use Rovexo\CbxCore\Store\SetupAssistant\StoreSteps;
use Rovexo\CbxCore\Store\SetupAssistant\UnplacedAccounts;
use Rovexo\CbxCore\Store\SetupAssistant\UpgradeCatchUp;

/**
 * ConfigboxSetupAssistant - the name from before the namespaces: the step-by-step setup after the first steps (licence, languages, tax,
 * store, currencies - the adminpostinstall wizard). The owner says what the store will use, and gets
 * the steps those features need; finishing them leaves every Important and Recommended item of the
 * setup checklist (ConfigboxSetupChecks) for those features in order.
 *
 * ONE SOURCE OF TRUTH. The assistant keeps no settings of its own and checks nothing itself:
 *
 *  - a step's fields are the Settings screen's own properties (ConfigboxModelConfig, or the store
 *    information's ConfigboxModelShopData), rendered by their property types and stored through the
 *    same pipeline a Settings save runs (KenedoModel::getDataFromRequest() over a request seeded from
 *    the stored record, ConfigboxEntityApiHelper::runStorePipeline());
 *  - a step's state is the state of the checklist items that name it (ConfigboxSetupChecks::CHECKS,
 *    `step`), made one by one; the scheduled jobs step reads ConfigboxScheduledJobsHelper;
 *  - an action step runs the dashboard card's own task (createPlatformGroups, createMenuItems).
 *
 * WHAT IT REMEMBERS (system variable setup_assistant, JSON): the features chosen, the steps saved
 * or confirmed (`done`), the steps skipped, and when the owner last reached the end. Skipping does
 * not ignore the checklist item - it stays on the dashboard's card, marked "Skipped in the setup
 * assistant".
 *
 * Every method forwards to a service; new code asks for that. Rovexo\CbxCore\Store\SetupAssistant:
 *   SetupFeatures      what a store can say it will use, what it uses today, a feature's missing add-on
 *   FeatureChoice      the owner chooses: switches on what the features need, remembers the choice
 *   SetupMemory        what the assistant remembers (the system variable), finished, welcomed, remind later
 *   StepKeys           the keys steps had before => the step that asks it now
 *   StepList           every step in order and the phases (the shipped definitions - ShippedSteps with
 *                      LegalStepDefinitions, SellingStepDefinitions, PeopleStepDefinitions, AiStepDefinitions -,
 *                      the step classes, onConfigboxGetSetupSteps); SetupPhases, StepGuides, SetupTerms
 *   StoreSteps         the steps this store goes through
 *   StepStates         where one step stands, its badge
 *   SetupProgress      where the whole setup stands, what keeps the store from selling
 *   StepCompletion     a step was saved or set aside (the events, the first-run flag, "ready to sell")
 *   UpgradeCatchUp     the welcome: first, upgrade or overview; what is new to the store
 *   StepSummaries      what a done step has set, in a few words
 *   CheckoutPayments   whether the checkout pays through Commerce's providers, the ways to pay and to ship
 *   SetupJobs          the jobs step: the needed jobs and their scheduler lines
 *   SetupRoles, RoleCandidates, RoleViews, RoleChoices   who handles what
 *   PartnerPricingFix, UnplacedAccounts                  the one-click fixes of the partners and the groups step
 *   StepFieldStore     stores a step's fields through the Settings screen's pipeline
 *   ComplianceStep     the country step
 *   AssistantModels    the AI assistant step's keys and the model that evaluates the conversations
 *   SetupDisplay       a title inside a sentence, the progress ring
 *
 * THE STEPS THAT ARE CLASSES stay what they were: ConfigboxSetupStep (the base class), ConfigboxSetupStepRegistry
 * (finds classes/setup_steps/<key>.php and <customization>/setup_steps/<key>.php) and the four shipped classes.
 *
 * What callers pass is taken as it always was: a key, a role or a model name as any text, an id as a number or a
 * text, a count as PHP reads a whole number from it.
 *
 * @see docs/technical/com_configbox_setup_assistant.md
 * @see docs/internal/modernization/old-and-new-names.md
 */
class ConfigboxSetupAssistant {

	const CBX_FACADE = true;

	const STATE_VAR = SetupMemory::VARIABLE;

	const FEATURE_SHOP = SetupFeatures::SHOP;
	const FEATURE_QUOTES = SetupFeatures::QUOTES;
	const FEATURE_PARTNERS = SetupFeatures::PARTNERS;
	const FEATURE_COMPANIES = SetupFeatures::COMPANIES;
	const FEATURE_ASSISTANT = SetupFeatures::ASSISTANT;
	const FEATURE_AGENTS = SetupFeatures::AGENTS;
	const FEATURE_PROCUREMENT = SetupFeatures::PROCUREMENT;
	const FEATURE_BOM = SetupFeatures::BOM;

	/** The add-on a feature belongs to; a feature not listed is base */
	const FEATURE_ADDONS = SetupFeatures::ADDONS;

	/** A step every store goes through, whatever it chose */
	const EVERY_STORE = SetupFeatures::EVERY_STORE;

	/** The features that work through Commerce */
	const COMMERCE_FEATURES = SetupFeatures::COMMERCE_FEATURES;

	const STEP_DONE = StepStates::DONE;
	const STEP_TODO = StepStates::TODO;
	const STEP_REVIEW = StepStates::REVIEW;
	const STEP_SKIPPED = StepStates::SKIPPED;

	const ROLE_APPROVALS = SetupRoles::ROLE_APPROVALS;
	const ROLE_PRICERS = SetupRoles::ROLE_PRICERS;
	const ROLE_RECOMMENDATIONS = SetupRoles::ROLE_RECOMMENDATIONS;

	const CHOICE_LATER = RoleViews::CHOICE_LATER;
	const CHOICE_KEEP = RoleViews::CHOICE_KEEP;
	const CHOICE_SAME = RoleViews::CHOICE_SAME;
	const CHOICE_NONE = RoleViews::CHOICE_NONE;
	const CHOICE_NOBODY = RoleViews::CHOICE_NOBODY;

	/** The assistant's own help article */
	const HELP_ARTICLE = StepGuides::HELP_ARTICLE;

	/** The steps' old keys => the step that asks it now */
	const KEY_ALIASES = StepKeys::ALIASES;

	/** The version of the shipped step set */
	const STEPS_VERSION = ShippedSteps::VERSION;

	/**
	 * @param string $feature
	 * @return string The feature's add-on whose licence is missing, or ''
	 */
	public static function getUnlicensedAddon($feature) {
		return Cbx::get(SetupFeatures::class)->getUnlicensedAddon(StepValues::text($feature));
	}

	/**
	 * What a store can say it will use, in the owner's words.
	 * 
	 * @return array[] feature key => title, text
	 */
	public static function getFeatures() {
		return Cbx::get(SetupFeatures::class)->getAll();
	}

	/**
	 * @return string[] What the store uses today, read from its switches
	 */
	public static function getFeaturesInUse() {
		return Cbx::get(SetupFeatures::class)->getInUse();
	}

	/**
	 * @return string[] What the owner chose in the assistant; none while they have not chosen yet
	 */
	public static function getChosenFeatures() {
		return Cbx::get(SetupMemory::class)->getChosenFeatures();
	}

	/**
	 * @return bool Whether the owner has chosen yet
	 */
	public static function hasChosen() {
		return Cbx::get(SetupMemory::class)->hasChosen();
	}

	/**
	 * Turns on what the chosen features need and remembers the choice. Nothing is switched off.
	 * 
	 * @param string[] $features
	 * @return string[] The features remembered (unknown keys dropped)
	 * @throws KenedoValidationException|KenedoSystemException
	 */
	public static function chooseFeatures(array $features) {
		return Cbx::get(FeatureChoice::class)->choose($features);
	}

	/**
	 * Every step the assistant knows, in order - whatever the store chose.
	 * 
	 * @return array[] step key => definition
	 */
	public static function getSteps() {
		return Cbx::get(StepList::class)->getAll();
	}

	/**
	 * Forgets the steps worked out for this request (a test that adds a customization step while it runs).
	 */
	public static function forgetSteps() {
		Cbx::get(StepList::class)->forget();
	}

	/**
	 * @return array[] The phases the steps are grouped in, in order: key => title, icon, position
	 */
	public static function getPhases() {
		return Cbx::get(StepList::class)->getPhases();
	}

	/**
	 * @param string $title
	 * @return string The title as it reads inside a sentence
	 */
	public static function inSentence($title) {
		return Cbx::get(SetupDisplay::class)->inSentence(StepValues::text($title));
	}

	/**
	 * @param int    $done
	 * @param int    $total
	 * @param bool   $readyToSell
	 * @param string $label What a screen reader says ('' = "N of M done")
	 * @return string HTML: the progress ring
	 */
	public static function getRingHtml($done, $total, $readyToSell, $label = '') {
		return Cbx::get(SetupDisplay::class)->getRingHtml(is_numeric($done) ? $done + 0 : 0, is_numeric($total) ? $total + 0 : 0, (bool) $readyToSell, StepValues::text($label));
	}

	/**
	 * @return bool Whether the store's checkout takes its payments through Commerce's payment providers
	 */
	public static function checkoutPaysThroughProviders() {
		return Cbx::get(CheckoutPayments::class)->areThroughProviders();
	}

	/**
	 * @return string adminpaymentproviders while Commerce is on, adminpaymentmethods otherwise
	 */
	public static function getCheckoutPaymentController() {
		return Cbx::get(CheckoutPayments::class)->getController();
	}

	/**
	 * @return int How many ways to pay the checkout offers people now
	 */
	public static function countCheckoutPaymentMethods() {
		return Cbx::get(CheckoutPayments::class)->count();
	}

	/**
	 * @return array{checkout: string, payment: string[], shipping: string[]} checkout: commerce | classic | platform
	 */
	public static function getCheckoutMethodNames() {
		return Cbx::get(CheckoutPayments::class)->getMethodNames();
	}

	/**
	 * @param string $key
	 * @return string What a done step has set, in a few words
	 */
	public static function getStepSummary($key) {
		// TRUE always read as the first step: the old switch compared loosely
		return Cbx::get(StepSummaries::class)->getOf(($key === true) ? 'features' : StepValues::text($key));
	}

	/**
	 * @return string[] step key => what a new step sets up, in a few words
	 */
	public static function getNewsLines() {
		return Cbx::get(StepGuides::class)->getNewsLines();
	}

	/**
	 * @param string $key
	 * @return string The key a step has now, for one it had before
	 */
	public static function resolveKey($key) {
		return Cbx::get(StepKeys::class)->resolve(StepValues::text($key));
	}

	/**
	 * @return array[] step key => about, skip, terms, help
	 */
	public static function getStepGuides() {
		return Cbx::get(StepGuides::class)->getAll();
	}

	/**
	 * @return array[] key => term, text
	 */
	public static function getTerms() {
		return Cbx::get(SetupTerms::class)->getAll();
	}

	/**
	 * @param string $key
	 * @return array|null
	 */
	public static function getStep($key) {
		return Cbx::get(StepList::class)->get(StepValues::text($key));
	}

	/**
	 * @return array[] The steps this store goes through: step key => definition
	 */
	public static function getStepsForStore() {
		return Cbx::get(StoreSteps::class)->getAll();
	}

	/**
	 * @param string $key
	 * @return array|null The step as this store goes through it, or the plain definition
	 */
	public static function getStoreStep($key) {
		return Cbx::get(StoreSteps::class)->get(StepValues::text($key));
	}

	/**
	 * The country step.
	 * 
	 * @param int      $countryId
	 * @param string   $buyers   consumers | businesses | both
	 * @param string[] $areas    home, region, world
	 * @param array    $switches setting => 0|1
	 * @param bool     $ticked   the disclaimer's tick
	 * @throws KenedoValidationException|KenedoSystemException
	 */
	public static function storeCompliance($countryId, $buyers, array $areas, array $switches, $ticked) {
		Cbx::get(ComplianceStep::class)->store(StepValues::wholeNumber($countryId), $buyers, $areas, $switches, (bool) $ticked);
	}

	/**
	 * @param string $key
	 * @return array state, items, jobs, fromShop, isNew, required, badgeType, badge
	 */
	public static function getStepState($key) {
		return Cbx::get(StepStates::class)->getOf(StepValues::text($key));
	}

	/**
	 * @param string $state One of the STEP_ constants
	 * @return string
	 */
	public static function getStateLabel($state) {
		return Cbx::get(StepStates::class)->getLabel(StepValues::text($state));
	}

	/**
	 * @return array total, done, requiredLeft, open, readyToSell, phases, states
	 */
	public static function getProgress() {
		return Cbx::get(SetupProgress::class)->get();
	}

	/**
	 * @param array[] $items A step's missing things
	 * @return array[] The items among them that block selling
	 */
	public static function getSellingItems(array $items) {
		return Cbx::get(SetupProgress::class)->getSellingItems($items);
	}

	/**
	 * @return array[] key, name, state, warning, text, line
	 */
	public static function getJobs() {
		return Cbx::get(SetupJobs::class)->getAll();
	}

	/**
	 * @param string $jobKey
	 * @return string The line for the server's scheduler
	 */
	public static function getCronLine($jobKey) {
		return Cbx::get(SetupJobs::class)->getCronLine(StepValues::text($jobKey));
	}

	/**
	 * @param string $jobKey
	 * @return array{when: string, command: string} Both '' for an unknown job
	 */
	public static function getCronLineForReading($jobKey) {
		return Cbx::get(SetupJobs::class)->getCronLineForReading(StepValues::text($jobKey));
	}

	/**
	 * @return array[] role => title, rowTitle, description, question, groupRole, rows
	 */
	public static function getRoles() {
		return Cbx::get(SetupRoles::class)->getAll();
	}

	/**
	 * @param string     $role
	 * @param int|string $platformUserId
	 * @return bool Whether the account holds the role's permission
	 */
	public static function holdsRole($role, $platformUserId) {
		return Cbx::get(SetupRoles::class)->holdsRole(StepValues::text($role), ($platformUserId === null) ? null : StepValues::id($platformUserId));
	}

	/**
	 * @param string $role
	 * @return string Why the assistant cannot give the role to an account - '' when it can
	 */
	public static function whyRoleCannotBeGiven($role) {
		return Cbx::get(SetupRoles::class)->whyCannotBeGiven(StepValues::text($role));
	}

	/**
	 * @param string $role
	 * @return object[] id => id, name, email, isYou, holdsRole, noBackOffice
	 */
	public static function getRoleCandidates($role) {
		return Cbx::get(RoleCandidates::class)->getOf(StepValues::text($role));
	}

	/**
	 * @param string $role
	 * @param string $row
	 * @return array users (ids), others
	 */
	public static function getRoleRowValue($role, $row) {
		return Cbx::get(SetupRoles::class)->getRowValue(StepValues::text($role), StepValues::text($row));
	}

	/**
	 * @param string $role
	 * @param array  $row The row's definition
	 * @return bool
	 */
	public static function rowTakesSeveral($role, array $row) {
		return Cbx::get(SetupRoles::class)->rowTakesSeveral(StepValues::text($role), $row);
	}

	/**
	 * @param string $role
	 * @return array role, title, rowTitle, description, question, groupTitle, cannotGive, candidates, rows
	 */
	public static function getRoleView($role) {
		return Cbx::get(RoleViews::class)->getOf(StepValues::text($role));
	}

	/**
	 * @param string[] $roleKeys The step's roles
	 * @param array    $posted   "<role>__<row>" => choice
	 * @return array later, granted
	 * @throws KenedoValidationException
	 */
	public static function storeRoles(array $roleKeys, array $posted) {
		return Cbx::get(RoleChoices::class)->store($roleKeys, $posted);
	}

	/**
	 * @return array[] each: id, name, fixable, from, to, reason
	 */
	public static function getPartnerPricingFixPlan() {
		return Cbx::get(PartnerPricingFix::class)->getPlan();
	}

	/**
	 * @param int[] $ids The partners the confirm listed
	 * @return array changed (names), skipped (each: name, reason)
	 */
	public static function fixPartnerPricing(array $ids) {
		return Cbx::get(PartnerPricingFix::class)->fix($ids);
	}

	/**
	 * @param string[] $ids             Platform user ids
	 * @param string   $websiteGroupId  The website group to put them in
	 * @param int      $customerGroupId 0 to leave customer groups as they are
	 * @return array|null success, message, skipped, notes, placed, remaining - or null when none of the ids is listed
	 */
	public static function assignUnplacedAccounts(array $ids, $websiteGroupId, $customerGroupId = 0) {
		return Cbx::get(UnplacedAccounts::class)->assign($ids, StepValues::id($websiteGroupId), StepValues::wholeNumber($customerGroupId));
	}

	/**
	 * @param string   $modelName
	 * @param int      $recordId
	 * @param string[] $fields
	 * @param string[] $drawnHere
	 * @throws KenedoValidationException|KenedoSystemException
	 */
	public static function storeFields($modelName, $recordId, array $fields, array $drawnHere = array()) {
		Cbx::get(StepFieldStore::class)->store(StepValues::text($modelName), StepValues::wholeNumber($recordId), $fields, $drawnHere);
	}

	/**
	 * @param string $storedChoice The stored ai_model
	 * @return array[] key setting => model choices
	 */
	public static function getAiKeyChoices($storedChoice = '') {
		return Cbx::get(AssistantModels::class)->getKeyChoices(StepValues::text($storedChoice));
	}

	/**
	 * @return string '' when it moves with the chat's model, otherwise its model choice
	 */
	public static function getSeparateAnalysisModel() {
		return Cbx::get(AssistantModels::class)->getSeparateAnalysisModel();
	}

	/**
	 * @throws KenedoValidationException|KenedoSystemException
	 */
	public static function moveAnalysisToChatModel() {
		Cbx::get(AssistantModels::class)->moveAnalysisToChatModel();
	}

	/**
	 * @return array features, done, skipped, chosenAt, finishedAt, welcomedAt, remindAfter, readyAt, seenVersion, newStore
	 */
	public static function getState() {
		return Cbx::get(SetupMemory::class)->get();
	}

	/**
	 * @return bool Whether the store was new when the setup assistant first ran (decided once and remembered)
	 */
	public static function isNewStore() {
		return Cbx::get(SetupMemory::class)->isNewStore();
	}

	/**
	 * @return string[]
	 */
	public static function getSkippedSteps() {
		return Cbx::get(SetupMemory::class)->getSkippedSteps();
	}

	/**
	 * @param string $key
	 * @return bool Whether the owner saved or confirmed the step
	 */
	public static function isDone($key) {
		return Cbx::get(SetupMemory::class)->isDone(StepValues::text($key));
	}

	/**
	 * @param string $key
	 */
	public static function markDone($key) {
		Cbx::get(StepCompletion::class)->markDone(StepValues::text($key));
	}

	/**
	 * @param string $key
	 */
	public static function markSkipped($key) {
		Cbx::get(StepCompletion::class)->markSkipped(StepValues::text($key));
	}

	/**
	 * The owner reached the end.
	 */
	public static function markFinished() {
		Cbx::get(SetupMemory::class)->markFinished();
	}

	/**
	 * The welcome was shown.
	 */
	public static function markWelcomed() {
		Cbx::get(SetupMemory::class)->markWelcomed();
	}

	/**
	 * @param int $days
	 */
	public static function remindLater($days = 3) {
		Cbx::get(SetupMemory::class)->remindLater(StepValues::wholeNumber($days));
	}

	/**
	 * @return string first | upgrade | overview
	 */
	public static function getWelcomeKind() {
		return Cbx::get(UpgradeCatchUp::class)->getWelcomeKind();
	}

	/**
	 * @return array new, newOpen, newSet, waiting (step keys)
	 */
	public static function getUpgradeProgress() {
		return Cbx::get(UpgradeCatchUp::class)->getProgress();
	}

	/**
	 * @return string[] The steps that are new to the store, and the required ones that are not done
	 */
	public static function getNewSteps() {
		return Cbx::get(UpgradeCatchUp::class)->getNewSteps();
	}

	/**
	 * @return bool Whether the dashboard sends the owner to the assistant's welcome
	 */
	public static function wantsWelcome() {
		return Cbx::get(UpgradeCatchUp::class)->wantsWelcome();
	}

	/**
	 * Forgets everything.
	 */
	public static function reset() {
		Cbx::get(SetupMemory::class)->clear();
	}

}
