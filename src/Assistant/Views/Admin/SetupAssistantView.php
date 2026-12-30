<?php

namespace Rovexo\CbxCore\Assistant\Views\Admin;

use CbSettings;
use Commerce2PaymentProviderRegistry;
use ConfigboxAdminAssistantHelper;
use ConfigboxAiModels;
use ConfigboxBackOfficeAccounts;
use ConfigboxBackOfficePermissions;
use ConfigboxCommerce2Settings;
use ConfigboxComplianceRules;
use ConfigboxCountryHelper;
use ConfigboxEInvoice;
use ConfigboxFormTokenHelper;
use ConfigboxGroupAssignment;
use ConfigboxGroupBackfill;
use ConfigboxHelpHelper;
use ConfigboxInvitationHelper;
use ConfigboxLicense;
use ConfigboxOauthHelper;
use ConfigboxOss;
use ConfigboxPrivacyLinks;
use ConfigboxPrivateFolders;
use ConfigboxPunchoutHelper;
use ConfigboxSetupAssistant;
use ConfigboxSetupGroups;
use ConfigboxSetupLegalTexts;
use ConfigboxSetupStep;
use ConfigboxSetupStepRegistry;
use ConfigboxStoreHelper;
use ConfigboxVatIdValidation;
use ConfigboxWithdrawal;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Assistant\Controllers\Admin\SetupAssistantController as ConfigboxControllerAdminsetupassistant;
use Rovexo\CbxCore\Assistant\Views\Admin\SetupAssistantView as ConfigboxViewAdminsetupassistant;
use Rovexo\CbxCore\Access\AccessCheck;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Platform\StaffRights;
use Rovexo\CbxCore\Framework\Properties\Property as KenedoProperty;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;
use Rovexo\CbxCore\Store\SetupAssistant\StaffStep;

use function array_filter;
use function array_keys;
use function array_map;
use function array_merge;
use function array_search;
use function array_unique;
use function array_values;
use function base64_encode;
use function count;
use function end;
use function implode;
use function in_array;
use function max;
use function method_exists;
use function min;
use function parse_url;
use function random_bytes;
use function reset;
use function round;
use function rtrim;
use function sprintf;
use function strip_tags;
use function strpos;
use function strtolower;
use function strtoupper;
use function strtr;
use function trim;
use function urlencode;
use function version_compare;

/**
 * The setup assistant's page: the progress list of this store's steps with where each stands, and the
 * current step (request parameter `step`; the first step when none is given - which is also what the
 * dashboard's "Run the setup assistant again" opens).
 *
 * @see ConfigboxSetupAssistant
 * @see ConfigboxControllerAdminsetupassistant
 */
#[LegacyName('ConfigboxViewAdminsetupassistant')]
class SetupAssistantView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminsetupassistant';

	public $component = 'com_configbox';
	public $controllerName = 'adminsetupassistant';

	/** @var array[] This store's steps, step key => definition plus `state` (ConfigboxSetupAssistant::getStepState) and `url` */
	public $steps = array();

	/** @var string */
	public $currentKey = 'features';

	/** @var array The current step (with state, url) */
	public $step;

	/** @var int 1-based position of the current step */
	public $position = 1;

	/** @var string '' on the first step */
	public $urlBack = '';

	/** @var string */
	public $urlDashboard = '';

	/** @var string */
	public $formToken = '';

	/** @var bool Whether the user may change the settings (and so use the assistant at all) */
	public $mayAct = false;

	/** @var bool Whether the user may create user groups (a Super User) */
	public $mayCreateGroups = false;

	/** @var array[] features step: key => title, text, chosen */
	public $features = array();

	/** @var bool features step: Commerce is off, so ticking a Commerce feature switches it on */
	public $commerceOff = false;

	/**
	 * @var array country step (type compliance): countryId, iso, countryName, buyers, areas (chosen), deliveryLabels
	 *            (area => label, '' = not asked), noRules, levels (level => heading + rows), confirmation (the
	 *            disclaimer's "Confirmed by ..." or ''), runningStore (the list shows the current values, not presets),
	 *            switchedOff (titles of the features that are on but not for this country - saving switches them off)
	 */
	public $compliance = array();

	/** @var array EU tax step (parts eutax_threshold, eutax_vatid): threshold (ConfigboxOss::thresholdStatus() or null),
	 *            current, limit (formatted), percent (0-100), vatId, vatState (valid | invalid | unchecked | none),
	 *            vatCheckedAt, storeLink */
	public $euTax = array();

	/** @var array invoices step (part invoices_notes): missing (bool: street address or VAT ID missing in Store
	 *            information), storeLink, formats (format key => description, shown while that format is chosen) */
	public $invoiceNotes = array();

	/** @var array privacy step (part privacy_folders): state (protected | reachable | unknown), helpUrl */
	public $privateFolders = array();

	/** @var string[] fields whose step help (fieldHelps) replaces the Settings screen's tooltip */
	public $replacedTooltips = array();

	/** @var array country step: the row the part country_row draws (set before each renderView('country_row')) */
	public $complianceRow = array();

	/** @var bool country step: whether that row is drawn indented under its parent (the parent is above it, same heading) */
	public $complianceRowIndented = false;

	/** @var array[] legal step: the store's legal texts - key, label, state (written | missing | statutory | site), link */
	public $legalTexts = array();

	/** @var bool Whether the shell draws the legal editor dialog (part legaltext_dialog): a missing thing of the step is fixed by writing a legal text */
	public $legalDialogNeeded = false;

	/** @var object|null fields step: the record the fields show */
	public $record;

	/** @var array[] fields step: fields shown only while another field has one of some values: field => array(other field, values) */
	public $shownFor = array();

	/** @var string[] fields step: field => the line under it here, instead of the Settings screen's `helpText` */
	public $fieldHelps = array();

	/** @var array[] fields step: the roles it asks for (ConfigboxSetupAssistant::getRoleView()) */
	public $roleViews = array();

	/** @var array The role the template 'role' renders (one of $roleViews) */
	public $roleView = array();

	/**
	 * @var bool True while part role draws a part inside a role's row (role_pricers_mode)
	 */
	public $inRoleRow = false;

	/** @var int|string The signed-in person's account - marked "you" in the role pickers */
	public $youId = 0;

	/** @var string[] features step: label => URL of the lists the install filled with starting data ([] where the host owns them) */
	public $startingDataLinks = array();

	/** @var array The first steps (adminpostinstall): ok, text */
	public $firstSteps = array();

	/** @var string */
	public $urlFirstSteps = '';

	/** @var array[] groups step: the accounts still in no group of the store, with details (ConfigboxGroupBackfill::getUnplacedAccounts()) */
	public $unplaced = array();

	/** @var bool groups step: whether the user may put accounts into website groups here */
	public $mayAssign = false;

	/** @var array[] groups step: the website groups an account can be put into (setup groups first; no back-office groups) */
	public $websiteGroupChoices = array();

	/** @var string[] groups step: customer group id => title */
	public $customerGroupChoices = array();

	/** @var string groups step: the website's user list ('' where there is none) */
	public $urlUserList = '';

	/** @var array[] partners step: the one-click fix's plan (ConfigboxSetupAssistant::getPartnerPricingFixPlan()) */
	public $partnerFixPlan = array();

	/** @var array The texts the page's script shows (data-texts) */
	public $jsTexts = array();

	/** @var array The legal step's template parts (legaltemplate_<key>): storeName, address, email, phone, website, deliveryCountries */
	public $legalTemplate = array();

	/** @var string The step's "Read more" link: the guide opened in the help drawer at the step's section ('' without one) */
	public $helpLinkHtml = '';

	/** @var array[] The words the step explains (ConfigboxSetupAssistant::getTerms()): term, text */
	public $stepTerms = array();

	/** @var string[] Checklist items the step lets the owner settle on the page itself - their links to other screens are left out */
	public $inlineItems = array();

	/** @var object[] shop step: what the checkout offers to pay with (title, published, state: offered | off | incomplete | agents) */
	public $paymentMethods = array();

	/** @var string shop step: the list its dialog opens - adminpaymentproviders while Commerce is on, else adminpaymentmethods */
	public $paymentController = 'adminpaymentmethods';

	/** @var object[] shop step: the shipping methods (title, published) */
	public $shippingMethods = array();

	/** @var array procurement step: endpoints (label => address), accounts (count), list (listAccounts(), the ones on), takesOrders, secret (offered by the dialog), searchUrl (the customers) */
	public $punchout = array();

	/** @var array summary step: what a new store does next - urlProducts, productsHelpHtml */
	public $nextSteps = array();

	/** @var string step | first | upgrade | overview - what the page shows */
	public $mode = 'step';

	/** @var array ConfigboxSetupAssistant::getProgress() */
	public $progress = array();

	/** @var array[] The phases with steps for this store: key => title, icon, position, steps (keys), total, done, endStep (the
	 *              key of the end "Ready to sell" where the phase holds it - counted in total, done while the store can sell) */
	public $phases = array();

	/** @var string The store's name, for the header */
	public $storeName = '';

	/** @var string */
	public $urlWelcome = '';

	/** @var string The step after this one (the dashboard after the last) */
	public $urlNext = '';

	/** @var int The current step's number within its phase */
	public $phaseStepNumber = 1;

	/** @var int How many steps the current step's phase has */
	public $phaseStepCount = 1;

	/** @var ConfigboxSetupStep|null The current step's class, where it has one */
	public $stepObject = null;

	/** @var array What the current step's class prepared for its part (ConfigboxSetupStep::prepare()) */
	public $stepData = array();

	/** @var string[] The current step's summary lines (ConfigboxSetupStep::getSummary()) */
	public $stepSummary = array();

	/** @var bool[] fields step: the parts drawn next to a field already (partsBefore, partsAfter) */
	public $partsDrawn = array();

	/** @var array[] fields step: the closed sections under the fields - key => title, hint, properties */
	public $fieldSections = array();

	/** @var KenedoProperty[] fields step: the properties the part fields draws (set before each renderView('fields')) */
	public $fieldProperties = array();

	/** @var KenedoProperty[] fields step: the properties shown */
	public $properties = array();

	/** @var bool accounts step: whether the platform has website groups the assistant can make */
	public $groupsAvailable = false;

	/** @var array[] AI assistant step: the providers' keys drawn by part field_key - key setting => provider, providerName, consoleUrl, note */
	public $keyFields = array();

	/** @var array the key part field_key draws now: name, label, state (null none, '' or the ending), errorId, provider, providerName, consoleUrl, note */
	public $keyField = array();

	/** @var array[] accounts step: the groups still to make, role => kind (what it is for), title (the name suggested) */
	public $missingGroups = array();

	/** @var bool staff step: whether the user sees people and roles */
	public $staffVisible = false;

	/** @var bool staff step: whether the user may invite somebody */
	public $staffMayInvite = false;

	/** @var array[] staff step: the people with access and those invited (StaffStep::getPeople()) */
	public $staffPeople = array();

	/** @var bool staff step: whether the store has one full administrator only */
	public $staffOneAdministrator = false;

	/** @var array[] staff step: the groups an update gave permissions to (StaffStep::getGroupsToCheck()), until the step is done */
	public $staffGroups = array();

	/** @var string[] staff step: the areas and rights none of these groups has */
	public $staffOnlyAdministrators = array();

	/** @var array[] staff step: the roles to invite somebody with (StaffStep::getRolesToGive()) */
	public $staffRoles = array();

	/** @var bool staff step: whether a person has one role on this website */
	public $staffOneRole = false;

	/** @var bool staff step: whether the website asks for the user's password when roles change */
	public $staffAsksForPassword = false;

	/** @var string[] staff step: the languages an invitation can be in, tag => name */
	public $staffLanguages = array();

	/** @var int staff step: for how many days an invitation works */
	public $staffValidDays = 0;

	/** @var string welcome: the first step that is not done */
	public $firstOpenUrl = '';

	/** @var string[] welcome: the steps new to the store, or required and open */
	public $newSteps = array();

	/** @var string[] upgrade welcome: the steps neither new nor done nor set up later - listed after the new ones */
	public $stillOpen = array();

	/** @var string[] upgrade welcome: the steps already set that are new in this version - they carry the New tag */
	public $fromShopNew = array();

	/** @var string[] upgrade welcome: step key => the line under a new or open step */
	public $newLines = array();

	/** @var string[] upgrade welcome: the titles of steps set up later, which it does not ask again */
	public $welcomeLater = array();

	/** @var string[] fields step: the step's own labels, field => label (step fieldLabels) */
	public $fieldLabels = array();

	/** @var string[] fields step: field => wide | newrow, in a step of columns (step fieldWidths) */
	public $fieldWidths = array();

	/**
	 * @var array[] fields step: field => value => array(label, hint) - a choice field drawn as radio buttons, one per
	 *              line with its hint under it, instead of a dropdown (step fieldChoices, part field_choices)
	 */
	public $fieldChoices = array();

	/**
	 * @var array[] fields step: boolean field => array(hint, badge) - drawn as a switch with its label beside it and the
	 *              hint under it (step fieldSwitches, part field_switch); badge e.g. "Required by law", offWarning: said
 *              while the switch is off
	 */
	public $fieldSwitches = array();

	/** @var array The field the part field_switch draws: name, value, label, hint, badge, offWarning, errorId */
	public $switchField = array();

	/** @var array The field the part field_choices draws: name, value, choices (value => label, hint), label */
	public $choiceField = array();

	/** @var int fields step: the columns the fields are laid out in (step columns; a section has its own) */
	public $fieldColumns = 1;

	/** @var array[] end screen: the steps new to an upgrader (dated after the version it had seen), key => step */
	public $upgradeSteps = array();

	/** @var array upgrade welcome and end screen: ConfigboxSetupAssistant::getUpgradeProgress() - the one count source */
	public $upgradeProgress = array('new' => array(), 'newOpen' => array(), 'newSet' => array(), 'waiting' => array());

	/** @var array|null end screen, not ready: the first required step that is open */
	public $firstMissingStep = null;

	/** @var string end screen, not ready: what that step misses first, in one line */
	public $firstMissingText = '';

	/** @var string[] end screen, not ready: step key => what each open required step misses first (its title where it names nothing) */
	public $missingTexts = array();

	/** @var int end screen: steps done, steps in all */
	public $doneCount = 0;

	/** @var int */
	public $totalCount = 0;

	/** @var array[] first welcome: every phase (key => title, icon, svg), for the path */
	public $welcomePhases = array();

	/** @var int|null welcome: the days a demo licence has left */
	public $demoDaysLeft = null;

	/** @var string[] welcome: the steps done from the shop's data - key => what they have set, in a few words */
	public $fromShop = array();

	/** @var int welcome: how many steps are required */
	public $requiredCount = 0;

	/** @var string[] welcome: the titles of the required steps still open */
	public $requiredOpenTitles = array();

	/** @var string[] welcome: the titles of the required steps done already (the shop's data, an earlier visit) */
	public $requiredDoneTitles = array();

	/** @var string[] first welcome: what to have at hand, one sentence each (getHaveAtHand()) */
	public $haveAtHand = array();

	/** @var int welcome: about how many minutes the setup takes */
	public $minutes = 15;
	/** @var string The installed CBX version (the upgrade welcome) */
	public $cbxVersion = '';

	/** @var bool welcome: whether the licence is a demo */
	public $licenceIsDemo = false;

	/** @var array[] end screen: the steps needed for selling */
	public $neededSteps = array();

	/** @var array[] end screen: the optional steps still open */
	public $laterSteps = array();

	/** @var bool end screen: whether the catalogue has no product yet */
	public $catalogEmpty = false;

	/** @var array The step list entry the part step_list_item draws (set before each renderView) */
	public $listStep = array();

	/** @var array The phase the parts phase_card / step_list_phase draw (set before each renderView) */
	public $listPhase = array();

	/** @var bool Whether the back office shows the Assistant tab (the authoring assistant) - the page names it only then */
	public $hasAssistantTab = false;

	/**
	 * @param string $stepKey
	 * @return string
	 */
	public static function getStepUrl($stepKey) {
		return KLink::getRoute('index.php?option=com_configbox&controller=adminsetupassistant&step='.urlencode((string) $stepKey), false);
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/setupassistant.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/compliance.css';
		return $urls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/setupAssistant::initEach';
		$calls[] = 'configbox/adminComplianceSwitches::initEach';
		return $calls;
	}

	function prepareTemplateVars() {

		$this->mayAct = ConfigboxBackOfficePermissions::canEditSettings();
		$this->mayCreateGroups = $this->mayAct && (KenedoPlatform::p()->getBackOfficeAccessLevel(KenedoPlatform::p()->getBackOfficeUserId()) === 'full');
		$this->formToken = ConfigboxFormTokenHelper::getToken();
		$this->urlDashboard = KLink::getRoute('index.php?option=com_configbox&controller=admindashboard', false);
		$this->urlFirstSteps = KLink::getRoute('index.php?option=com_configbox&controller=adminshopdata', false);
		$this->urlWelcome = KLink::getRoute('index.php?option=com_configbox&controller=adminsetupassistant', false);
		$this->hasAssistantTab = ConfigboxAdminAssistantHelper::isConfigured();

		$store = ConfigboxStoreHelper::getStoreRecord();
		$this->storeName = ($store && trim((string) $store->shopname) !== '') ? trim((string) $store->shopname) : KText::_('SETUP_YOUR_STORE', 'your store');

		$this->steps = ConfigboxSetupAssistant::getStepsForStore();
		$this->progress = ConfigboxSetupAssistant::getProgress();

		foreach ($this->steps as $key => &$step) {
			$step['state'] = isset($this->progress['states'][$key]) ? $this->progress['states'][$key] : ConfigboxSetupAssistant::getStepState($key);
			$step['url'] = self::getStepUrl($key);
			// The end counts as done once gone through (finishedAt) - but not while a required step is open: "Ready to
			// sell · Done" above "2 required left" said the opposite of the header
			if ($step['type'] === 'summary' && $step['state']['state'] === ConfigboxSetupAssistant::STEP_DONE && empty($this->progress['readyToSell'])) {
				$step['state']['state'] = ConfigboxSetupAssistant::STEP_REVIEW;
				$step['state']['badgeType'] = 'open';
				$step['state']['badge'] = KText::_('SETUP_STATE_OPEN', 'Open');
			}
		}
		unset($step);

		// The phases with their steps, for the strip on top and the list on the left. A phase without a step for this
		// store is left out.
		$this->phases = array();
		foreach (ConfigboxSetupAssistant::getPhases() as $phaseKey => $phase) {
			$phaseSteps = array_filter($this->steps, function ($step) use ($phaseKey) {
				return $step['phase'] === $phaseKey && $step['type'] !== 'summary';
			});
			if (!$phaseSteps) {
				continue;
			}
			$this->phases[$phaseKey] = $phase + array(
				'steps' => array_keys($phaseSteps),
				'total' => count($phaseSteps),
				'done' => count(array_filter($phaseSteps, function ($step) { return $step['state']['state'] === ConfigboxSetupAssistant::STEP_DONE; })),
				'endStep' => '',
			);
		}

		// The phase with the end ("Ready to sell", type summary) counts it too, done only once the store can sell: "Go
		// live 2 of 2 done" with a tick read as finished while selling still waited for a required step.
		foreach ($this->steps as $key => $step) {
			if ($step['type'] === 'summary' && isset($this->phases[$step['phase']])) {
				$this->phases[$step['phase']]['endStep'] = $key;
				$this->phases[$step['phase']]['total']++;
				if (!empty($this->progress['readyToSell'])) {
					$this->phases[$step['phase']]['done']++;
				}
			}
		}

		// No step asked for: the welcome (first visit, an upgrade with new steps) or the overview.
		$requested = ConfigboxSetupAssistant::resolveKey(KRequest::getKeyword('step', ''));

		if ($requested === '' || !isset($this->steps[$requested])) {
			$this->mode = ConfigboxSetupAssistant::getWelcomeKind();
			$this->prepareWelcome();
			if ($this->mode !== 'overview' && $this->mayAct) {
				ConfigboxSetupAssistant::markWelcomed();
			}
			$this->prepareJsTexts();
			return;
		}

		$this->mode = 'step';
		$this->currentKey = $requested;
		$this->step = $this->steps[$this->currentKey];

		// A missing thing that a legal text fixes (item legalText) opens that text in the legal editor dialog - drawn
		// by the shell on such a step; the legal step draws it with its table (part legaltexts).
		$this->legalDialogNeeded = false;
		if ($this->mayAct && $this->currentKey !== 'legal') {
			foreach ($this->step['state']['items'] as $item) {
				if (!empty($item['legalText'])) {
					$this->legalDialogNeeded = true;
				}
			}
		}

		$keys = array_keys($this->steps);
		$index = array_search($this->currentKey, $keys, true);
		$this->position = $index + 1;
		$this->urlBack = ($index > 0) ? $this->steps[$keys[$index - 1]]['url'] : $this->urlWelcome;
		$this->urlNext = isset($keys[$index + 1]) ? $this->steps[$keys[$index + 1]]['url'] : $this->urlDashboard;

		// A phase with no other step yet (the end screen before "What will you use?"): its name alone, no count
		$phaseKeys = isset($this->phases[$this->step['phase']]) ? $this->phases[$this->step['phase']]['steps'] : array();
		$this->phaseStepCount = count($phaseKeys);
		$found = array_search($this->currentKey, $phaseKeys, true);
		// 0: a step the phase does not count (the completion)
		$this->phaseStepNumber = ($found === false) ? 0 : $found + 1;

		// A step of its own class prepares what its part draws ($this->stepData).
		$this->stepObject = ($this->step['class'] !== '') ? ConfigboxSetupStepRegistry::getStep($this->currentKey) : null;
		if ($this->stepObject) {
			$this->stepObject->prepare($this);
			$this->stepSummary = $this->stepObject->getSummary();
		}

		// The first steps: what the wizard before this one set up.
		$dashboardModel = KenedoModel::getModel('ConfigboxModelDashboard');
		$this->firstSteps = array(
			'ok' => ($dashboardModel->isLicenseKeyEntered() && !$dashboardModel->shopCountryIsMissing()),
			'text' => KText::_('SETUP_ASSISTANT_FIRST_STEPS', 'Licence, languages, tax, store and currencies'),
		);

		if ($this->step['type'] === 'features') {

			$chosen = ConfigboxSetupAssistant::hasChosen() ? ConfigboxSetupAssistant::getChosenFeatures() : ConfigboxSetupAssistant::getFeaturesInUse();

			foreach (ConfigboxSetupAssistant::getFeatures() as $featureKey => $feature) {
				$this->features[$featureKey] = $feature + array('chosen' => in_array($featureKey, $chosen, true), 'brings' => $this->getStepsOfFeature($featureKey));
			}

			$this->commerceOff = (ConfigboxCommerce2Settings::isEnabled() == false);
		}

		if ($this->currentKey === 'accounts') {

			$this->unplaced = ConfigboxGroupBackfill::getUnplacedAccounts(true);
			$this->mayAssign = $this->mayAct && ConfigboxGroupAssignment::websiteGroupsAvailable();

			// Groups for customers only: a back-office group is no choice for a website's customers.
			foreach (ConfigboxGroupAssignment::getWebsiteGroupChoices() as $choice) {
				if ($choice['available'] && !$choice['backOffice']) {
					$this->websiteGroupChoices[] = $choice;
				}
			}

			$this->customerGroupChoices = ConfigboxGroupAssignment::getCustomerGroupChoices();
			$this->groupsAvailable = ConfigboxSetupGroups::isAvailable();
			foreach (ConfigboxSetupGroups::getMissingRoles() as $role) {
				$this->missingGroups[$role] = array('kind' => ConfigboxSetupGroups::getKindLabel($role), 'title' => ConfigboxSetupGroups::getTitle($role));
			}

			$platform = KenedoPlatform::p();
			$this->urlUserList = method_exists($platform, 'getUserListUrl') ? (string) $platform->getUserListUrl() : '';
		}

		if ($this->currentKey === 'staff') {
			$this->prepareStaff();
		}

		if ($this->currentKey === 'partners') {
			$this->partnerFixPlan = ConfigboxSetupAssistant::getPartnerPricingFixPlan();
		}

		// What every step explains: the guide's section for it, and the words it uses.
		if ($this->step['help'] !== '') {
			$this->helpLinkHtml = ConfigboxHelpHelper::getArticleLinkHtml(ConfigboxSetupAssistant::HELP_ARTICLE, KText::_('SETUP_ASSISTANT_READ_MORE', 'Read more: your options, with examples'), $this->step['help']);
		}

		$terms = ConfigboxSetupAssistant::getTerms();
		foreach ($this->step['terms'] as $termKey) {
			if (isset($terms[$termKey])) {
				$this->stepTerms[$termKey] = $terms[$termKey];
			}
		}

		// The groups step lists the accounts in no group below, the shop step its payment methods, the AI
		// assistant step asks for the key.
		$this->inlineItems = array('groups-backfill', 'payment-methods', 'ai-assistant-key');

		if ($this->currentKey === 'shop') {
			// What the active checkout offers: Commerce's payment providers while Commerce is on, the classic methods otherwise
			$this->paymentController = ConfigboxSetupAssistant::getCheckoutPaymentController();
			$this->paymentMethods = ConfigboxSetupAssistant::checkoutPaysThroughProviders() ? $this->getPaymentProviders() : $this->getMethods('ConfigboxModelPaymentMethods');
			$this->shippingMethods = $this->getMethods('ConfigboxModelShippingMethods');
		}

		if ($this->currentKey === 'procurement') {
			$issuer = rtrim(ConfigboxOauthHelper::getIssuer(), '/');
			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT COUNT(*) FROM `#__cbx_punchout_account`");
			$this->punchout = array(
				'accounts' => (int) $db->loadResult(),
				'mayConnect' => Cbx::get(AccessCheck::class)->may('connections:manage'),
				'list' => ConfigboxPunchoutHelper::listAccounts(true),
				'takesOrders' => ConfigboxPunchoutHelper::takesPurchaseOrders(),
				'endpoints' => array(
					'cxml' => array('label' => KText::_('SETUP_PUNCHOUT_ENDPOINT_CXML', 'cXML (SAP Ariba, Coupa)'), 'url' => $issuer.'/cbx-api/punchout/cxml'),
					'oci' => array('label' => KText::_('SETUP_PUNCHOUT_ENDPOINT_OCI', 'OCI (SAP SRM)'), 'url' => $issuer.'/cbx-api/punchout/oci'),
				),
				// The secret the dialog "Connect a purchasing system" offers: made now, shown once, posted with it
				'secret' => rtrim(strtr(base64_encode(random_bytes(18)), '+/', '-_'), '='),
				'searchUrl' => KLink::getRoute('index.php?option=com_configbox&controller=punchoutadmin&task=searchCustomers&output_mode=view_only', false),
			);
		}

		if ($this->step['type'] === 'compliance') {
			$this->prepareCompliance();
		}

		if ($this->currentKey === 'legal') {
			$this->prepareLegalTexts();
		}

		if ($this->step['type'] === 'summary') {
			$this->prepareCompletion();
			$this->nextSteps = array(
				'urlProducts' => KLink::getRoute('index.php?option=com_configbox&controller=adminproducts', false),
				'productsHelpHtml' => ConfigboxHelpHelper::getArticleLinkHtml('products/how-a-product-fits-together.md', KText::_('SETUP_ASSISTANT_NEXT_PRODUCT_HELP', 'How a product fits together')),
				'addProductHelpHtml' => ConfigboxHelpHelper::getArticleLinkHtml('products/add-a-product.md', KText::_('SETUP_ASSISTANT_NEXT_PRODUCT_ADD_HELP', 'Add a product, step by step')),
			);
		}

		$this->prepareJsTexts();

		if ($this->step['type'] === 'fields') {

			$model = KenedoModel::getModel($this->step['model']);
			$this->record = $model->getRecord($this->step['recordId']);
			$this->properties = array();

			// getProperties(): a store's own properties of the record count too (added to a step's fields through
			// onConfigboxGetSetupSteps).
			$properties = $model->getProperties();
			foreach ($this->step['fields'] as $fieldName) {
				if (isset($properties[$fieldName])) {
					$this->properties[$fieldName] = $properties[$fieldName];
				}
			}

			// Closed sections under the fields (Your business: the address and the VAT ID).
			$this->fieldSections = array();
			foreach ($this->step['sections'] as $sectionKey => $section) {
				$sectionProperties = array();
				foreach ((array) $section['fields'] as $fieldName) {
					if (isset($properties[$fieldName])) {
						$sectionProperties[$fieldName] = $properties[$fieldName];
					}
				}
				if ($sectionProperties) {
					$this->fieldSections[$sectionKey] = array(
						'title' => (string) $section['title'],
						'hint' => isset($section['hint']) ? (string) $section['hint'] : '',
						// box: a framed part with its title; link: one line that opens it ("Send the copies to another address")
						'style' => isset($section['style']) ? (string) $section['style'] : 'box',
						'columns' => isset($section['columns']) ? (int) $section['columns'] : 1,
						// Open while one of its fields has a value (or the step says so)
						'open' => !empty($section['open']) || $this->sectionHasValues($sectionProperties),
						'properties' => $sectionProperties,
					);
				}
			}

			// The step's own words for a field: its label (fieldLabels) and the line under it (fieldHelps, in place of
			// the Settings screen's tooltip); how wide a field is in a step of columns (fieldWidths: wide, newrow).
			foreach ($this->step['fieldHelps'] as $fieldName => $help) {
				if (!isset($this->fieldHelps[$fieldName])) {
					$this->fieldHelps[$fieldName] = (string) $help;
				}
				$this->replacedTooltips[] = $fieldName;
			}
			$this->fieldLabels = $this->step['fieldLabels'];
			$this->fieldWidths = $this->step['fieldWidths'];
			$this->fieldChoices = $this->step['fieldChoices'];
			$this->fieldSwitches = $this->step['fieldSwitches'];
			$this->fieldColumns = max(1, (int) $this->step['columns']);

			// A step of its own class may propose values and prepare its parts (ConfigboxSetupStep::prepareFields()).
			if ($this->stepObject) {
				$this->stepObject->prepareFields($this);
			}

			if ($this->currentKey === 'assistant') {
				$this->prepareAiFields();
			}

			if ($this->currentKey === 'eutax') {
				$this->prepareEuTax();
			}

			if ($this->currentKey === 'invoices') {
				$this->prepareInvoiceNotes();
			}

			if ($this->currentKey === 'privacy') {
				$this->preparePrivacy();
			}

			$this->youId = ConfigboxBackOfficeAccounts::getCurrentUserId();

			foreach ($this->step['roles'] as $role) {
				$this->roleViews[$role] = ConfigboxSetupAssistant::getRoleView($role);
			}
		}

	}

	/**
	 * The step Your staff: people, the groups of an updated store, and what the invitation's dialog offers.
	 */
	protected function prepareStaff() {

		$staff = Cbx::get(StaffStep::class);
		$this->staffVisible = $staff->maySee();

		if ($this->staffVisible == false) {
			return;
		}

		$this->youId = ConfigboxBackOfficeAccounts::getCurrentUserId();
		$this->staffPeople = $staff->getPeople();
		$this->staffOneAdministrator = $staff->hasOneAdministrator();
		$this->staffMayInvite = $staff->mayInvite();

		if ($this->step['state']['state'] !== ConfigboxSetupAssistant::STEP_DONE) {
			$this->staffGroups = $staff->getGroupsToCheck();
		}

		if ($this->staffGroups) {
			$this->staffOnlyAdministrators = $staff->getOnlyForAdministrators($this->staffGroups);
			$this->step['nextLabel'] = KText::_('SETUP_STAFF_IS_RIGHT', 'This is right – continue');
		}

		if ($this->staffMayInvite) {
			$rights = Cbx::get(StaffRights::class);
			$this->staffRoles = $staff->getRolesToGive();
			$this->staffOneRole = $rights->hasOneRolePerPerson();
			$this->staffAsksForPassword = $rights->asksForPassword();
			$this->staffLanguages = ConfigboxInvitationHelper::getLanguages();
			$this->staffValidDays = (int) ConfigboxInvitationHelper::getValidityDays();
		}
	}

	/**
	 * @param string $screen One of the screens of Permissions
	 * @param string $more More of the address: '&role=5'
	 * @return string The address of the screen
	 */
	public function getPermissionsUrl($screen = 'roles', $more = '') {
		return (string) KLink::getRoute('index.php?option=com_configbox&controller=adminpermissions&screen='.$screen.$more, false);
	}

	/**
	 * The texts the page's script shows (data-texts).
	 */
	protected function prepareJsTexts() {
		$this->jsTexts = array(
			'saved' => KText::_('SETUP_SAVED', 'Saved'),
			'savedToast' => KText::_('SETUP_SAVED_TOAST', '%s is saved'),
			'saving' => KText::_('SETUP_ASSISTANT_SAVING', 'Saving…'),
			'fixOne' => KText::_('SETUP_FIX_ONE', '1 thing to fix before saving'),
			'fixMany' => KText::_('SETUP_FIX_MANY', '%d things to fix before saving'),
			'savedMissing' => KText::_('SETUP_SAVED_STILL_MISSING', 'Saved. Something is still missing.'),
			// %s: the open checklist items' own sentences (the legal step: "Not written yet: Terms and conditions.")
			'savedNeeds' => KText::_('SETUP_SAVED_STILL_NEEDED', 'Saved. Still needed before you go on – %s'),
			'checking' => KText::_('SETUP_ASSISTANT_CHECKING', 'Checking…'),
			'keyWorks' => KText::_('SETUP_KEY_WORKS', 'The key works.'),
			'askAbout' => KText::_('SETUP_ASK_ABOUT', 'Help me with the setup step %s.'),
			'copied' => KText::_('SETUP_ASSISTANT_COPIED', 'Copied'),
			'fillIn' => KText::_('SETUP_FILL_IN', 'Fill it in'),
			'writeIt' => KText::_('SETUP_ASSISTANT_LEGAL_WRITE', 'Write it'),
			'newTab' => KText::_('SETUP_ASSISTANT_NEW_TAB', '(opens in a new tab)'),
			'close' => KText::_('SETUP_ASSISTANT_CLOSE', 'Close'),
			'cancel' => KText::_('SETUP_ASSISTANT_CANCEL', 'Cancel'),
			'working' => KText::_('SETUP_CHECK_WORKING', 'Working…'),
			'assignOne' => KText::_('SETUP_ASSIGN_BUTTON_ONE', 'Put 1 account into the group'),
			'assignMany' => KText::_('SETUP_ASSIGN_BUTTON_MANY', 'Put %d accounts into the group'),
			'assignNone' => KText::_('SETUP_ASSIGN_BUTTON_NONE', 'Put into the group'),
			'chooseGroup' => KText::_('SETUP_ASSIGN_CHOOSE_GROUP', 'Choose the group to put them in.'),
			'noneSelected' => KText::_('SETUP_ASSIGN_NONE_SELECTED', 'Tick at least one account.'),
			'allPlaced' => KText::_('SETUP_ASSIGN_ALL_PLACED', 'Every account is in a group now.'),
			'keepCustomerGroup' => KText::_('SETUP_ASSIGN_KEEP_CUSTOMER_GROUP', 'Keep as it is'),
			'customerGroupsTitle' => KText::_('SETUP_CUSTOMER_GROUPS_TITLE', 'Customer groups'),
			'customerGroupsIntro' => KText::_('SETUP_CUSTOMER_GROUPS_INTRO', 'Add, change or remove customer groups. The list to choose from is updated when you close this window.'),
			'fixTitle' => KText::_('SETUP_PARTNER_FIX_TITLE', 'Let these sales partners order from the cart?'),
			'fixIntro' => KText::_('SETUP_PARTNER_FIX_INTRO', 'Their quotes are then calculated right away, so they can order straight from the cart – as their records say they may. This is set on each sales partner’s record (Pricing: Automatic pricing); the store setting stays as it is.'),
			'fixChange' => KText::_('SETUP_PARTNER_FIX_CHANGE', 'Pricing: %1$s, becomes %2$s'),
			'fixTitleOne' => KText::_('SETUP_PARTNER_FIX_TITLE_ONE', 'Let 1 sales partner order from the cart?'),
			'fixTitleMany' => KText::_('SETUP_PARTNER_FIX_TITLE_MANY', 'Let %d sales partners order from the cart?'),
			'fixChangeAll' => KText::_('SETUP_PARTNER_FIX_CHANGE_ALL', '%1$s – order pricing “%2$s”.'),
			'fixKept' => KText::_('SETUP_PARTNER_FIX_KEPT', 'their commission, territories and open quotes.'),
			'fixLeft' => KText::_('SETUP_PARTNER_FIX_LEFT', 'Left as they are:'),
			'fixNotChanged' => KText::_('SETUP_PARTNER_FIX_NOT_CHANGED', 'Not changed:'),
			'fixWillChange' => KText::_('SETUP_PARTNER_FIX_WILL_CHANGE', 'Will be changed:'),
			'fixApplyOne' => KText::_('SETUP_PARTNER_FIX_APPLY_ONE', 'Change 1 sales partner'),
			'fixApplyMany' => KText::_('SETUP_PARTNER_FIX_APPLY_MANY', 'Change %d sales partners'),
			'fixNothing' => KText::_('SETUP_PARTNER_FIX_NOTHING', 'None of them can be changed here.'),
			'fixButton' => KText::_('SETUP_PARTNER_FIX_BUTTON', 'Let them order from the cart'),
			'assignSeeBelow' => KText::_('SETUP_ASSIGN_SEE_BELOW', 'They are listed below – tick the ones you know and put them into a group.'),
			'listDialogClose' => KText::_('SETUP_ASSISTANT_LIST_DIALOG_CLOSE', 'Done'),
		);
	}

	/**
	 * The welcome (first visit, upgrade) and the overview: the phases with their steps' states.
	 */
	protected function prepareWelcome() {

		$this->cbxVersion = (string) KenedoPlatform::p()->getApplicationVersion();

		$this->firstOpenUrl = '';
		foreach ($this->steps as $key => $step) {
			if ($step['type'] !== 'summary' && $step['state']['state'] !== ConfigboxSetupAssistant::STEP_DONE) {
				$this->firstOpenUrl = $step['url'];
				break;
			}
		}
		if ($this->firstOpenUrl === '') {
			$last = end($this->steps);
			$this->firstOpenUrl = $last ? $last['url'] : $this->urlDashboard;
		}

		$this->newSteps = ConfigboxSetupAssistant::getNewSteps();
		$this->upgradeProgress = ConfigboxSetupAssistant::getUpgradeProgress();
		$this->stillOpen = array();
		$this->fromShopNew = array();
		$seenVersion = ConfigboxSetupAssistant::getState()['seenVersion'];
		$this->fromShop = array();
		$this->welcomeLater = array();
		foreach ($this->steps as $key => $step) {
			if ($step['type'] === 'summary') {
				continue;
			}
			if ($step['state']['state'] === ConfigboxSetupAssistant::STEP_DONE) {
				$this->fromShop[$key] = ConfigboxSetupAssistant::getStepSummary($key);
				// New in this version but already set (the shop had it, or it was set in an earlier visit): tagged New too
				if ($seenVersion !== '' && $step['since'] !== '' && version_compare($step['since'], $seenVersion, '>')) {
					$this->fromShopNew[] = $key;
				}
			}
			elseif ($step['state']['state'] === ConfigboxSetupAssistant::STEP_SKIPPED && !in_array($key, $this->newSteps, true)) {
				$this->welcomeLater[] = $step['title'];
			}
			// Not new, not done, not set up later: still open - listed with the new ones, never hidden
			elseif (!in_array($key, $this->newSteps, true)) {
				$this->stillOpen[] = $key;
			}
		}
		// The line under a new or open step: what is missing where something is, else what the step brings.
		$this->newLines = array();
		foreach (array_merge($this->newSteps, $this->stillOpen) as $key) {
			$items = $this->steps[$key]['state']['items'];
			$this->newLines[$key] = ($items && !$this->steps[$key]['state']['isNew']) ? strip_tags((string) $items[0]['title']) : (string) $this->steps[$key]['news'];
		}

		$required = array_filter($this->steps, function ($step) { return !empty($step['required']); });
		$this->requiredCount = count($required);
		// The required steps by name, as this platform and store have them (Magento has no "Your business"): the open
		// ones, and the ones the shop has done already
		$this->requiredOpenTitles = array();
		$this->requiredDoneTitles = array();
		foreach ($required as $step) {
			if ($step['state']['state'] === ConfigboxSetupAssistant::STEP_DONE) {
				$this->requiredDoneTitles[] = $step['title'];
			}
			else {
				$this->requiredOpenTitles[] = $step['title'];
			}
		}
		$this->haveAtHand = $this->getHaveAtHand();
		// The path on the first welcome shows every phase: what the store will see depends on the features it chooses.
		$this->welcomePhases = ConfigboxSetupAssistant::getPhases();
		// About a minute a step, rounded to five (board question 8); an upgrader is asked only about what is new or open,
		// somebody new about every step their platform has (the features are not chosen yet).
		$available = array_filter(ConfigboxSetupAssistant::getSteps(), function ($step) { return !empty($step['available']) && $step['type'] !== 'summary'; });
		$count = ($this->mode === 'upgrade') ? count($this->newSteps) : count($available);
		$this->minutes = max(5, (int) (round($count / 5) * 5));
		$this->licenceIsDemo = $this->isDemoLicence();
		$this->demoDaysLeft = $this->getDemoDaysLeft();
	}

	/**
	 * What the first welcome asks to have at hand - only what this platform and store will ask for.
	 *
	 * @return string[] One short sentence each
	 */
	protected function getHaveAtHand() {

		$out = array();

		if (isset($this->steps['licence']) && $this->steps['licence']['state']['state'] !== ConfigboxSetupAssistant::STEP_DONE) {
			$out[] = KText::_('SETUP_WELCOME_HAVE_LICENCE', 'Your licence key.');
		}
		// The address and the VAT ID are asked in "Your business" - where the host keeps the store's data, it is not asked
		if (isset($this->steps['business'])) {
			$out[] = KText::_('SETUP_WELCOME_HAVE_ADDRESS', 'Your company address and VAT ID.');
		}
		// Payment providers only where the cart and the checkout are ours
		if (isset(ConfigboxSetupAssistant::getFeatures()[ConfigboxSetupAssistant::FEATURE_SHOP])) {
			$out[] = KText::_('SETUP_WELCOME_HAVE_PAYMENT', 'The keys of your payment provider.');
		}
		if (ConfigboxLicense::has(ConfigboxLicense::ADDON_AI)) {
			$out[] = KText::_('SETUP_WELCOME_HAVE_AI', 'An AI key, if you have one.');
		}

		return $out;
	}

	/**
	 * The end screen: what is needed for selling, what can wait, and the first product.
	 */
	protected function prepareCompletion() {

		$this->neededSteps = array();
		$this->laterSteps = array();
		foreach ($this->steps as $key => $step) {
			if ($step['type'] === 'summary') {
				continue;
			}
			// Needed for selling: a required step, or one missing a legal text the checkout needs (getProgress())
			if ($step['required'] || in_array($key, $this->progress['requiredLeft'], true)) {
				$this->neededSteps[$key] = $step;
			}
			elseif ($step['state']['state'] !== ConfigboxSetupAssistant::STEP_DONE) {
				$this->laterSteps[$key] = $step;
			}
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT COUNT(*) FROM `#__cbx_products`");
		$this->catalogEmpty = ((int) $db->loadResult() === 0);
		$this->licenceIsDemo = $this->isDemoLicence();
		$this->cbxVersion = (string) KenedoPlatform::p()->getApplicationVersion();
		$this->doneCount = $this->progress['done'];
		$this->totalCount = $this->progress['total'];

		// An upgrader who came for what is new ends on what is new: the steps dated after the version it had seen.
		// The numbers come from ConfigboxSetupAssistant::getUpgradeProgress(), as on the upgrade welcome.
		$this->upgradeProgress = ConfigboxSetupAssistant::getUpgradeProgress();
		$this->upgradeSteps = array();
		foreach ($this->upgradeProgress['new'] as $key) {
			if (isset($this->steps[$key])) {
				$this->upgradeSteps[$key] = $this->steps[$key];
			}
		}

		// Not ready: the first thing a required step misses says why, its step is where to go.
		// "Still missing" names one thing per open required step - what it misses first, else the step itself - so the
		// count in "Almost there – N things" is the count of what is named and listed under it.
		$this->firstMissingStep = null;
		$this->firstMissingText = '';
		$this->missingTexts = array();
		foreach ($this->neededSteps as $key => $step) {
			if ($step['state']['state'] !== ConfigboxSetupAssistant::STEP_DONE) {
				// What keeps the store from selling first, where the step names such a thing (the legal texts)
				$selling = ConfigboxSetupAssistant::getSellingItems($step['state']['items']);
				$item = $selling ? reset($selling) : ($step['state']['items'] ? reset($step['state']['items']) : null);
				$text = $item ? trim(strip_tags((string) $item['title'])) : '';
				$this->missingTexts[$key] = ($text !== '') ? $text : (string) $step['title'];
				if ($this->firstMissingStep === null) {
					$this->firstMissingStep = $step;
					$this->firstMissingText = $text;
				}
			}
		}
	}

	/**
	 * @param KenedoProperty[] $properties
	 * @return bool Whether one of the fields has a value in the step's record
	 */
	protected function sectionHasValues(array $properties) {
		foreach ($properties as $name => $property) {
			if ($this->record && isset($this->record->{$name}) && trim((string) $this->record->{$name}) !== '') {
				return true;
			}
		}
		return false;
	}

	/**
	 * @return int|null The days a demo licence has left, null for a licence that is not a demo or has no end
	 */
	protected function getDemoDaysLeft() {
		if (!$this->licenceIsDemo) {
			return null;
		}
		$entitlement = ConfigboxLicense::getEntitlement();
		$end = isset($entitlement['licence']['termEnd']) ? (string) $entitlement['licence']['termEnd'] : '';
		return ($end !== '') ? max(0, (int) ConfigboxLicense::daysUntil($end)) : null;
	}

	/**
	 * @return bool Whether the store runs on a demo licence (the welcome's pill, the end screen's sample product)
	 */
	protected function isDemoLicence() {
		$licence = ConfigboxSetupStepRegistry::getStep('licence');
		if (!$licence) {
			return false;
		}
		$keep = $this->stepData;
		$licence->prepare($this);
		$isDemo = !empty($this->stepData['isDemo']);
		$this->stepData = $keep;
		return $isDemo;
	}

	/**
	 * @param string $featureKey
	 * @return string[] The titles of the steps a feature brings (the features step's "+ steps it brings")
	 */
	protected function getStepsOfFeature($featureKey) {
		$titles = array();
		foreach (ConfigboxSetupAssistant::getSteps() as $step) {
			if ($step['available'] && $step['type'] !== 'summary' && in_array($featureKey, (array) $step['features'], true) && !in_array(ConfigboxSetupAssistant::EVERY_STORE, (array) $step['features'], true)) {
				$titles[] = $step['title'];
			}
		}
		return $titles;
	}

	/**
	 * The EU tax step: where the store stands against the EUR 10,000 threshold, and its own VAT ID with the last VIES
	 * answer for it.
	 */
	protected function prepareEuTax() {

		$status = ConfigboxComplianceRules::isFeatureOn('oss') ? ConfigboxOss::thresholdStatus() : null;
		$store = ConfigboxStoreHelper::getStoreRecord();
		$vatId = $store ? trim((string) $store->shopuid) : '';

		$vatState = 'none';
		$checkedAt = '';
		if ($vatId !== '') {
			$latest = ConfigboxVatIdValidation::getLatestResult($vatId);
			$check = ConfigboxVatIdValidation::describe($latest);
			$vatState = in_array($check->status, array(ConfigboxVatIdValidation::STATUS_VALID, ConfigboxVatIdValidation::STATUS_INVALID), true) ? $check->status : 'unchecked';
			$checkedAt = ($check->checkedAt !== '') ? KenedoTimeHelper::getFormatted($check->checkedAt, 'date') : '';
		}

		$this->euTax = array(
			'threshold' => $status,
			'current' => $status ? ConfigboxOss::formatEuro($status->current) : '',
			'limit' => $status ? ConfigboxOss::formatEuro($status->threshold) : '',
			'percent' => $status ? (int) round(min(1, ($status->threshold > 0) ? $status->current / $status->threshold : 0) * 100) : 0,
			'vatId' => $vatId,
			'vatState' => $vatState,
			'vatCheckedAt' => $checkedAt,
			'storeLink' => KLink::getRoute('index.php?option=com_configbox&controller=adminshopdata', false),
			'businessUrl' => $this->getStoreDataPlace()['url'],
			'businessPlace' => $this->getStoreDataPlace()['label'],
		);
	}

	/**
	 * Where the store's country, name and VAT ID are changed: the step "Your business" where the platform has it, else
	 * the Store information screen (Magento has no business step - ConfigboxSetupStepBusiness::isAvailable()).
	 *
	 * @return array url, label (the place's name, for "From “…”." and "Set it in “…”"), isStep
	 */
	public function getStoreDataPlace() {
		if (isset($this->steps['business'])) {
			return array('url' => self::getStepUrl('business'), 'label' => KText::_('SETUP_STEP_BUSINESS', 'Your business'), 'isStep' => true);
		}
		return array(
			'url' => KLink::getRoute('index.php?option=com_configbox&controller=adminshopdata', false),
			'label' => KText::_('Store Information'),
			'isStep' => false,
		);
	}

	/**
	 * The invoices step: Peppol's participant ID only while Peppol is chosen, a line on each format, the Leitweg-ID note
	 * with XRechnung, and what an e-invoice needs from Store information.
	 */
	protected function prepareInvoiceNotes() {

		$store = ConfigboxStoreHelper::getStoreRecord();
		$missing = !$store || trim((string) $store->shopaddress1) === '' || trim((string) $store->shopuid) === '';

		$formats = array();
		foreach (ConfigboxEInvoice::getFormats() as $key => $format) {
			$formats[$key] = method_exists($format, 'getDescription') ? (string) $format->getDescription() : '';
		}

		$this->invoiceNotes = array(
			'missing' => $missing,
			'storeLink' => KLink::getRoute('index.php?option=com_configbox&controller=adminshopdata', false),
			'formats' => $formats,
		);

		$this->shownFor['peppol_participant_id'] = array('einvoice_format', array('peppol'));
		// The e-invoice download only where there is an e-invoice: not with "None – PDF only"
		$this->shownFor['einvoice_customer_download'] = array('einvoice_format', array_values(array_map('strval', array_keys(ConfigboxEInvoice::getFormats()))));
		// The format's own line under the list (part invoices_notes) says it for the chosen one
		$this->replacedTooltips[] = 'einvoice_format';

		// The formats as radio buttons with a line each - every format there is, a store's own ones too
		if (!isset($this->fieldChoices['einvoice_format'])) {
			$hints = array(
				'facturx' => KText::_('SETUP_EINVOICE_FACTURX_HINT', 'a PDF with the data inside – readable by everyone'),
				'xrechnung' => KText::_('SETUP_EINVOICE_XRECHNUNG_HINT', 'for public-sector buyers in Germany'),
				'peppol' => KText::_('SETUP_EINVOICE_PEPPOL_HINT', 'required in Belgium'),
			);
			$labels = array('facturx' => KText::_('SETUP_EINVOICE_FACTURX', 'ZUGFeRD / Factur-X'), 'xrechnung' => 'XRechnung', 'peppol' => 'Peppol');
			$choices = array('' => array('label' => KText::_('SETUP_EINVOICE_NONE', 'None – PDF only'), 'hint' => ''));
			foreach (ConfigboxEInvoice::getFormats() as $key => $format) {
				$choices[$key] = array(
					'label' => isset($labels[$key]) ? $labels[$key] : $format->getShortLabel(),
					'hint' => isset($hints[$key]) ? $hints[$key] : $format->getDescription(),
				);
			}
			$this->fieldChoices['einvoice_format'] = $choices;
		}
	}

	/**
	 * The privacy step: where the site's own privacy page was found, how long orders are kept by the country's rules
	 * (the preset while the step was never saved) and whether the private folders can be opened from the web.
	 */
	protected function preparePrivacy() {

		$found = ConfigboxPrivacyLinks::getSourceUrl(ConfigboxPrivacyLinks::SOURCE_SITE);
		$foundText = ($found !== '') ? sprintf(KText::_('SETUP_ASSISTANT_PRIVACY_FOUND', 'Found: %s'), (string) (parse_url($found, PHP_URL_PATH) ?: $found)) : KText::_('SETUP_ASSISTANT_PRIVACY_NOT_FOUND', 'The site has no privacy page of its own yet.');
		if (isset($this->fieldChoices['privacy_policy_source']['site'])) {
			$this->fieldChoices['privacy_policy_source']['site']['hint'] = $foundText;
		}
		else {
			$this->fieldHelps['privacy_policy_source'] = $foundText;
		}

		// How long the record is kept matters only while it is made
		$this->shownFor['staff_audit_retention_days'] = array('staff_audit_enabled', array('1'));

		// The AI chat's consent only for a store with the assistant on its website
		if (!in_array(ConfigboxSetupAssistant::FEATURE_ASSISTANT, ConfigboxSetupAssistant::getChosenFeatures(), true)) {
			foreach ($this->fieldProperties as $index => $property) {
				if ($property->propertyName === 'ai_ask_consent') {
					unset($this->fieldProperties[$index]);
				}
			}
		}

		// "Required by law" beside the cookie consent where the country's rules say so
		if (isset($this->fieldSwitches['consent_required']) && ConfigboxComplianceRules::isRequired('cookie_consent', ConfigboxComplianceRules::getStoreCountryIso())) {
			$this->fieldSwitches['consent_required']['badge'] = KText::_('SETUP_REQUIRED_BY_LAW', 'Required by law');
			// Switched off: the same warning as on the country step
			$this->fieldSwitches['consent_required']['offWarning'] = sprintf(KText::_('SETUP_ASSISTANT_REQUIRED_OFF', 'Off, although the law in %s requires it. Leave it off only if your adviser agrees.'), ConfigboxComplianceRules::getCountryName(ConfigboxComplianceRules::getStoreCountryIso()));
		}

		$retention = ConfigboxComplianceRules::getRetention();
		if ($retention['note'] !== '') {
			$this->fieldHelps['order_retention_years'] = $retention['note'];
			$this->replacedTooltips[] = 'order_retention_years';
		}
		if (!ConfigboxSetupAssistant::isDone('privacy') && isset($this->record->order_retention_years)
			&& (int) $this->record->order_retention_years === 10 && $retention['years'] !== 10) {
			$this->record->order_retention_years = $retention['years'];
		}

		$this->privateFolders = self::getPrivateFoldersData(ConfigboxPrivateFolders::getStatus());
	}

	/**
	 * What the part privacy_folders shows: the overall state, the folders that answer, and the lines that protect them
	 * on nginx (on Apache their own .htaccess files do it).
	 *
	 * @param array $status ConfigboxPrivateFolders::getStatus()
	 * @return array state, nginx (the configuration lines), server (apache, nginx or '')
	 */
	public static function getPrivateFoldersData(array $status) {

		$lines = array();
		foreach ($status['folders'] as $folder) {
			if (($folder['state'] ?? '') === ConfigboxPrivateFolders::STATE_PROTECTED) {
				continue;
			}
			$path = rtrim((string) parse_url((string) ($folder['url'] ?? ''), PHP_URL_PATH), '/');
			if ($path !== '') {
				$lines[] = 'location ^~ '.$path.' { deny all; }';
			}
		}

		$software = strtolower((string) ($_SERVER['SERVER_SOFTWARE'] ?? ''));

		return array(
			'state' => ConfigboxPrivateFolders::getOverallState($status),
			'nginx' => implode("\n", array_unique($lines)),
			'server' => (strpos($software, 'nginx') !== false) ? 'nginx' : ((strpos($software, 'apache') !== false) ? 'apache' : ''),
		);
	}

	/**
	 * The country step. The answers come from the store, or - while the owner changes them on the page - from the
	 * request (compliance_preview=1 with country_id, buyer_types, delivery_areas: setupAssistant.js asks for the page
	 * again and swaps the list).
	 *
	 * A store that already runs (set up before, or older than the assistant: ConfigboxComplianceRules::isRunningStore()) sees
	 * its current values, with the recommendation where it differs; a new store sees the presets.
	 */
	protected function prepareCompliance() {

		$preview = (KRequest::getInt('compliance_preview', 0) === 1);
		$store = ConfigboxStoreHelper::getStoreRecord();

		$countryId = $preview ? KRequest::getInt('country_id', 0) : (int) ($store->country_id ?? 0);
		$iso = $countryId ? strtoupper((string) ConfigboxCountryHelper::getCountry2Code($countryId)) : '';
		$buyers = $preview ? KRequest::getKeyword('buyer_types', ConfigboxComplianceRules::BUYERS_BOTH) : ConfigboxComplianceRules::getBuyerTypes();
		if (!in_array($buyers, array(ConfigboxComplianceRules::BUYERS_CONSUMERS, ConfigboxComplianceRules::BUYERS_BUSINESSES, ConfigboxComplianceRules::BUYERS_BOTH), true)) {
			$buyers = ConfigboxComplianceRules::BUYERS_BOTH;
		}
		$areas = $preview ? ConfigboxComplianceRules::cleanDeliveryAreas((array) KRequest::getArray('delivery_areas', array())) : ConfigboxComplianceRules::getDeliveryAreas();
		if (!$preview && !$areas) {
			$areas = array(ConfigboxComplianceRules::AREA_HOME, ConfigboxComplianceRules::AREA_REGION);
		}

		$profile = ConfigboxComplianceRules::getProfile($iso);
		$running = ConfigboxComplianceRules::isRunningStore();
		$recommendations = ConfigboxComplianceRules::getRecommendations($iso, $buyers, $areas);
		$settings = CbSettings::getInstance();

		$levels = array();
		foreach (ConfigboxComplianceRules::getLevelHeadings() as $level => $heading) {
			$levels[$level] = array('heading' => $heading, 'rows' => array());
		}

		foreach ($recommendations as $key => $recommendation) {

			$builtIn = ($recommendation['setting'] === '');
			$level = $builtIn ? ConfigboxComplianceRules::LEVEL_BUILTIN : $recommendation['level'];
			$current = $builtIn ? 1 : (int) ((string) $settings->get($recommendation['setting'], (string) (int) $recommendation['default']) === '1');
			$value = ($running || $builtIn) ? $current : (int) $recommendation['preset'];
			// On, but for EU shops only and the store is not in the EU (it moved out): drawn off, and saving the step
			// switches it off - the list above it says so (switchedOff). Its switch cannot be used outside the EU, so the
			// value is posted for it (part country_row). A feature the owner can still switch here (the withdrawal of a
			// US store) stays as it is: keeping it is a choice.
			$switchOff = (!$builtIn && !empty($recommendation['euOnly']) && !ConfigboxComplianceRules::isEuCountry($iso) && $current === 1);
			if ($switchOff) {
				$value = 0;
			}
			$parent = ($recommendation['parent'] !== '') ? ConfigboxComplianceRules::getFeature($recommendation['parent']) : null;

			$dependents = array();
			foreach (ConfigboxComplianceRules::getDependents($key) as $dependentKey) {
				$dependent = ConfigboxComplianceRules::getFeature($dependentKey);
				$dependents[$dependentKey] = array('setting' => $dependent['setting'], 'title' => $dependent['title']);
			}

			if (!isset($levels[$level])) {
				$levels[$level] = array('heading' => ConfigboxComplianceRules::getLevelLabel($level), 'rows' => array());
			}

			$levels[$level]['rows'][$key] = array(
				'feature' => $key,
				'setting' => $recommendation['setting'],
				'title' => $recommendation['title'],
				'text' => ($recommendation['why'] !== '') ? $recommendation['why'] : $recommendation['text'],
				'builtIn' => $builtIn,
				'switchable' => !$builtIn && $recommendation['switchable'],
				'level' => $level,
				'badge' => $builtIn ? ConfigboxComplianceRules::getLevelLabel(ConfigboxComplianceRules::LEVEL_BUILTIN) : $recommendation['badge'],
				'required' => ($level === ConfigboxComplianceRules::LEVEL_REQUIRED),
				'value' => $value,
				'switchOff' => $switchOff,
				'differs' => ($running && !$builtIn && $recommendation['switchable'] && $current !== (int) $recommendation['preset']),
				'preset' => (int) $recommendation['preset'],
				'parent' => $recommendation['parent'],
				'parentSetting' => $parent ? $parent['setting'] : '',
				'parentTitle' => $parent ? $parent['title'] : '',
				'dependents' => $dependents,
				'countryName' => ConfigboxComplianceRules::getCountryName($iso),
				'requiredText' => ($level === ConfigboxComplianceRules::LEVEL_REQUIRED) ? ConfigboxComplianceRules::getRequiredText($recommendation, ConfigboxComplianceRules::getCountryName($iso), $buyers) : '',
			);
		}

		// A dependent goes under its parent when both are in one list
		foreach ($levels as $level => $group) {
			$ordered = array();
			foreach ($group['rows'] as $key => $row) {
				if ($row['parent'] !== '' && isset($group['rows'][$row['parent']])) {
					continue;
				}
				$ordered[$key] = $row;
				foreach ($group['rows'] as $childKey => $child) {
					if ($child['parent'] === $key) {
						$ordered[$childKey] = $child;
					}
				}
			}
			$levels[$level]['rows'] = $ordered;
		}

		$switchedOff = array();
		foreach ($levels as $group) {
			foreach ($group['rows'] as $row) {
				if ($row['switchOff']) {
					$switchedOff[] = $row['title'];
				}
			}
		}

		$this->compliance = array(
			'switchedOff' => $switchedOff,
			'countryId' => $countryId,
			'iso' => $iso,
			'countryName' => ConfigboxComplianceRules::getCountryName($iso),
			'buyers' => $buyers,
			'areas' => $areas,
			'deliveryLabels' => $profile['delivery'],
			'noRules' => ($iso !== '' && $profile['noRules']),
			'levels' => array_filter($levels, function ($group) { return count($group['rows']) > 0; }),
			'confirmation' => ConfigboxComplianceRules::getDisclaimerConfirmationText(),
			'runningStore' => $running,
			'countrySelectHtml' => ConfigboxCountryHelper::createCountrySelect('country_id', $countryId ?: null, KText::_('SETUP_ASSISTANT_CHOOSE_COUNTRY', 'Choose your country'), null, 'form-select cb-sa-country-select', array('id' => 'cb-sa-country', 'data-searchable' => '1')),
			'previewUrl' => self::getStepUrl('country'),
			'businessUrl' => $this->getStoreDataPlace()['url'],
			'businessPlace' => $this->getStoreDataPlace()['label'],
			'businessIsStep' => $this->getStoreDataPlace()['isStep'],
		);
	}

	/**
	 * The legal step's table: which of the store's legal texts are written (Store information).
	 */
	protected function prepareLegalTexts() {
		$this->legalTexts = ConfigboxSetupLegalTexts::getRows();
		// The days for delivery count only where the period starts when the customer receives the goods
		$this->shownFor['withdrawal_delivery_days'] = array('withdrawal_period_start', array(ConfigboxWithdrawal::START_DELIVERY));
	}

	/**
	 * AI assistant step: of the providers' keys only the chosen model's shows, and the model's help
	 * speaks of this page instead of the Settings screen's groups.
	 */
	protected function prepareAiFields() {

		// Never chosen: the model the assistant runs on then (ConfigboxChatAdvisorHelper::getSettings()).
		if ((string) $this->record->ai_model === '') {
			$this->record->ai_model = (string) $this->properties['ai_model']->getPropertyDefinition('default');
		}

		foreach (ConfigboxSetupAssistant::getAiKeyChoices((string) $this->record->ai_model) as $keySetting => $choices) {
			$this->shownFor[$keySetting] = array('ai_model', $choices);
		}

		$analysis = ConfigboxSetupAssistant::getSeparateAnalysisModel();

		// What reads the finished conversations, in plain words: the model's own name, not the settings' list label
		if ($analysis === '') {
			$evaluation = KText::_('SETUP_AI_EVALUATION_SAME_PLAIN', 'The same model later reads the finished conversations to find what visitors wished for.');
		}
		else {
			$models = ConfigboxAiModels::getModels();
			$analysisLabel = isset($models[$analysis]['label']) ? (string) $models[$analysis]['label'] : $analysis;
			$evaluation = sprintf(KText::_('SETUP_AI_EVALUATION_OTHER_PLAIN', 'Another model, %s, later reads the finished conversations to find what visitors wished for – set in the Settings.'), $analysisLabel);
		}

		$this->fieldHelps['ai_model'] = KText::_('SETUP_ASSISTANT_AI_MODEL_HELP_SHORT', 'Its provider’s key goes below.').' '.$evaluation;
		$this->replacedTooltips[] = 'ai_model';

		// The providers' keys as drawn (part field_key): "Anthropic key", stored with Replace, checked in place
		foreach (ConfigboxAiModels::getProviders() as $providerId => $provider) {
			$this->keyFields[$provider['keySetting']] = array(
				'provider' => $providerId,
				'providerName' => $provider['name'],
				'consoleUrl' => $provider['consoleUrl'],
				'note' => sprintf(KText::_('SETUP_AI_KEY_NOTE', 'The texts of conversations go to %s for the answers.'), $provider['name']).' '.ConfigboxAiModels::getDataNote($providerId),
			);
			$this->fieldLabels[$provider['keySetting']] = sprintf(KText::_('SETUP_AI_KEY_LABEL', '%s key'), $provider['name']);
			$this->fieldHelps[$provider['keySetting']] = '';
			$this->replacedTooltips[] = $provider['keySetting'];
		}
	}

	/**
	 * shop step: a list of methods as the step shows it - each with its title and whether customers
	 * can choose it.
	 *
	 * @param string $modelName
	 * @return object[] title, published
	 */
	protected function getMethods($modelName) {
		$out = array();
		$model = KenedoModel::getModel($modelName);
		foreach ((array) $model->getRecords(array(), array(), array(array('propertyName' => 'ordering', 'direction' => 'ASC'))) as $record) {
			$published = !empty($record->published);
			$out[] = (object) array('title' => (string) $record->title, 'published' => $published, 'state' => $published ? 'offered' : 'off');
		}
		return $out;
	}

	/**
	 * shop step, Commerce on: the payment providers as the Commerce checkout sees them. A published one is offered only
	 * when its provider is installed and set up (ConfigboxModelPaymentProvider::getEnabledProviders()); one that takes
	 * AI agents' payments only is never shown to people.
	 *
	 * @return object[] title, published, state (offered | off | incomplete | agents)
	 */
	protected function getPaymentProviders() {

		$model = KenedoModel::getModel('ConfigboxModelPaymentProvider');

		$offered = array();
		foreach ($model->getEnabledProviders() as $row) {
			$offered[(int) $row->id] = true;
		}
		$forAgents = array();
		foreach ($model->getEnabledProviders(true) as $row) {
			$forAgents[(int) $row->id] = true;
		}

		$out = array();
		foreach ((array) $model->getRecords(array(), array(), array(array('propertyName' => 'ordering', 'direction' => 'ASC'))) as $record) {
			$id = (int) $record->id;
			$published = !empty($record->published);
			$title = trim((string) $record->title);
			if ($title === '') {
				$provider = Commerce2PaymentProviderRegistry::getProvider((string) $record->provider_key);
				$title = $provider ? (string) $provider->getTitle() : (string) $record->provider_key;
			}
			if (!$published) {
				$state = 'off';
			}
			elseif (isset($offered[$id])) {
				$state = 'offered';
			}
			elseif (isset($forAgents[$id])) {
				$state = 'agents';
			}
			else {
				$state = 'incomplete';
			}
			$out[] = (object) array('title' => $title, 'published' => $published, 'state' => $state);
		}
		return $out;
	}

	/**
	 * @return bool partners step: whether the one-click fix can change any of the flagged partners
	 */
	public function hasFixablePartners() {
		foreach ($this->partnerFixPlan as $entry) {
			if ($entry['fixable']) {
				return true;
			}
		}
		return false;
	}

}
