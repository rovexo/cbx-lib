<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The setup assistant's page: the progress list of this store's steps with where each stands, and the
 * current step (request parameter `step`; the first step when none is given - which is also what the
 * dashboard's "Run the setup assistant again" opens).
 *
 * @see ConfigboxSetupAssistant
 * @see ConfigboxControllerAdminsetupassistant
 */
class ConfigboxViewAdminsetupassistant extends KenedoView {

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

	/** @var string The step's "Read more" link: the guide opened in the help drawer at the step's section ('' without one) */
	public $helpLinkHtml = '';

	/** @var array[] The words the step explains (ConfigboxSetupAssistant::getTerms()): term, text */
	public $stepTerms = array();

	/** @var string[] Checklist items the step lets the owner settle on the page itself - their links to other screens are left out */
	public $inlineItems = array();

	/** @var object[] shop step: the payment methods (title, published) */
	public $paymentMethods = array();

	/** @var object[] shop step: the shipping methods (title, published) */
	public $shippingMethods = array();

	/** @var array procurement step: endpoints (label => address), accounts (count), takesOrders */
	public $punchout = array();

	/** @var array summary step: what a new store does next - urlProducts, productsHelpHtml */
	public $nextSteps = array();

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
		return $urls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/setupAssistant::initEach';
		return $calls;
	}

	function prepareTemplateVars() {

		$this->mayAct = ConfigboxBackOfficePermissions::canEditSettings();
		$this->mayCreateGroups = $this->mayAct && (KenedoPlatform::p()->getBackOfficeAccessLevel(KenedoPlatform::p()->getBackOfficeUserId()) === 'full');
		$this->formToken = ConfigboxFormTokenHelper::getToken();
		$this->urlDashboard = KLink::getRoute('index.php?option=com_configbox&controller=admindashboard', false);
		$this->urlFirstSteps = KLink::getRoute('index.php?option=com_configbox&controller=adminshopdata', false);

		$this->steps = ConfigboxSetupAssistant::getStepsForStore();

		foreach ($this->steps as $key => &$step) {
			$step['state'] = ConfigboxSetupAssistant::getStepState($key);
			$step['url'] = self::getStepUrl($key);
		}
		unset($step);

		$requested = KRequest::getKeyword('step', '');
		$this->currentKey = isset($this->steps[$requested]) ? $requested : 'features';
		$this->step = $this->steps[$this->currentKey];

		$keys = array_keys($this->steps);
		$index = array_search($this->currentKey, $keys, true);
		$this->position = $index + 1;
		$this->urlBack = ($index > 0) ? $this->steps[$keys[$index - 1]]['url'] : '';

		// The first steps: what the wizard before this one set up.
		$dashboardModel = KenedoModel::getModel('ConfigboxModelDashboard');
		$this->firstSteps = array(
			'ok' => ($dashboardModel->isLicenseKeyEntered() && !$dashboardModel->shopCountryIsMissing()),
			'text' => KText::_('SETUP_ASSISTANT_FIRST_STEPS', 'Licence, languages, tax, store and currencies'),
		);

		if ($this->step['type'] === 'features') {

			$chosen = ConfigboxSetupAssistant::hasChosen() ? ConfigboxSetupAssistant::getChosenFeatures() : ConfigboxSetupAssistant::getFeaturesInUse();

			foreach (ConfigboxSetupAssistant::getFeatures() as $featureKey => $feature) {
				$this->features[$featureKey] = $feature + array('chosen' => in_array($featureKey, $chosen, true));
			}

			$this->commerceOff = (ConfigboxCommerce2Settings::isEnabled() == false);

			// The install (and the first steps) filled currencies and tax classes with starting data;
			// they are not steps here (setup stays short), but the owner should know to look at them.
			// Not on Magento, where the host keeps them.
			if (KenedoPlatform::getName() !== 'magento2' && ConfigboxBackOfficePermissions::canEditSettings()) {
				$this->startingDataLinks = array(
					KText::_('SETUP_ASSISTANT_LINK_CURRENCIES_TAXES', 'Currencies and tax classes') => ConfigboxCommerce2SettingsFields::getSettingsLink('reference_lists_start'),
					KText::_('SETUP_ASSISTANT_LINK_COUNTRY_TAX_RATES', 'Tax rates by country and region') => ConfigboxCommerce2SettingsFields::getSettingsLink('countries_start'),
				);
			}
		}

		if ($this->currentKey === 'groups') {

			$this->unplaced = ConfigboxGroupBackfill::getUnplacedAccounts(true);
			$this->mayAssign = $this->mayAct && ConfigboxGroupAssignment::websiteGroupsAvailable();

			// Groups for customers only: a back-office group is no choice for a website's customers.
			foreach (ConfigboxGroupAssignment::getWebsiteGroupChoices() as $choice) {
				if ($choice['available'] && !$choice['backOffice']) {
					$this->websiteGroupChoices[] = $choice;
				}
			}

			$this->customerGroupChoices = ConfigboxGroupAssignment::getCustomerGroupChoices();

			$platform = KenedoPlatform::p();
			$this->urlUserList = method_exists($platform, 'getUserListUrl') ? (string) $platform->getUserListUrl() : '';
		}

		if ($this->currentKey === 'partners') {
			$this->partnerFixPlan = ConfigboxSetupAssistant::getPartnerPricingFixPlan();
		}

		$this->hasAssistantTab = ConfigboxAdminAssistantHelper::isConfigured();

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
			$this->paymentMethods = $this->getMethods('ConfigboxModelPaymentMethods');
			$this->shippingMethods = $this->getMethods('ConfigboxModelShippingMethods');
		}

		if ($this->currentKey === 'procurement') {
			$issuer = rtrim(ConfigboxOauthHelper::getIssuer(), '/');
			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT COUNT(*) FROM `#__cbx_punchout_account`");
			$this->punchout = array(
				'accounts' => (int) $db->loadResult(),
				'takesOrders' => ConfigboxPunchoutHelper::takesPurchaseOrders(),
				'endpoints' => array(
					'cxml' => array('label' => KText::_('PUNCHOUT_ADMIN_ENDPOINT_CXML', 'cXML (setup, orders, profile)'), 'url' => $issuer.'/cbx-api/punchout/cxml'),
					'oci' => array('label' => KText::_('PUNCHOUT_ADMIN_ENDPOINT_OCI', 'OCI'), 'url' => $issuer.'/cbx-api/punchout/oci'),
				),
			);
		}

		if ($this->step['type'] === 'summary') {
			$this->nextSteps = array(
				'urlProducts' => KLink::getRoute('index.php?option=com_configbox&controller=adminproducts', false),
				'productsHelpHtml' => ConfigboxHelpHelper::getArticleLinkHtml('products/how-a-product-fits-together.md', KText::_('SETUP_ASSISTANT_NEXT_PRODUCT_HELP', 'How a product fits together')),
				'addProductHelpHtml' => ConfigboxHelpHelper::getArticleLinkHtml('products/add-a-product.md', KText::_('SETUP_ASSISTANT_NEXT_PRODUCT_ADD_HELP', 'Add a product, step by step')),
			);
		}

		$this->jsTexts = array(
			'newTab' => KText::_('SETUP_ASSISTANT_NEW_TAB', '(opens in a new tab)'),
			'close' => KText::_('SETUP_ASSISTANT_CLOSE', 'Close'),
			'cancel' => KText::_('SETUP_ASSISTANT_CANCEL', 'Cancel'),
			'working' => KText::_('SETUP_CHECK_WORKING', 'Working...'),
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
			'fixIntro' => KText::_('SETUP_PARTNER_FIX_INTRO', 'Their quotes are then calculated right away, so they can order straight from the cart - as their records say they may. This is set on each sales partner\'s record (Pricing: Automatic pricing); the store setting stays as it is.'),
			'fixChange' => KText::_('SETUP_PARTNER_FIX_CHANGE', 'Pricing: %1$s, becomes %2$s'),
			'fixNotChanged' => KText::_('SETUP_PARTNER_FIX_NOT_CHANGED', 'Not changed:'),
			'fixWillChange' => KText::_('SETUP_PARTNER_FIX_WILL_CHANGE', 'Will be changed:'),
			'fixApplyOne' => KText::_('SETUP_PARTNER_FIX_APPLY_ONE', 'Change 1 sales partner'),
			'fixApplyMany' => KText::_('SETUP_PARTNER_FIX_APPLY_MANY', 'Change %d sales partners'),
			'fixNothing' => KText::_('SETUP_PARTNER_FIX_NOTHING', 'None of them can be changed here.'),
			'fixButton' => KText::_('SETUP_PARTNER_FIX_BUTTON', 'Let them order from the cart'),
			'assignSeeBelow' => KText::_('SETUP_ASSIGN_SEE_BELOW', 'They are listed below - tick the ones you know and put them into a group.'),
			'listDialogClose' => KText::_('SETUP_ASSISTANT_LIST_DIALOG_CLOSE', 'Done'),
		);

		if ($this->step['type'] === 'fields') {

			$model = KenedoModel::getModel($this->step['model']);
			$this->record = $model->getRecord($this->step['recordId']);
			$this->properties = array();

			foreach ($this->step['fields'] as $fieldName) {
				$properties = $model->getProperties();
				if (isset($properties[$fieldName])) {
					$this->properties[$fieldName] = $properties[$fieldName];
				}
			}

			if ($this->currentKey === 'assistant') {
				$this->prepareAiFields();
			}

			$this->youId = ConfigboxBackOfficeAccounts::getCurrentUserId();

			foreach ($this->step['roles'] as $role) {
				$this->roleViews[$role] = ConfigboxSetupAssistant::getRoleView($role);
			}
		}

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

		if ($analysis === '') {
			$evaluation = KText::_('SETUP_ASSISTANT_AI_EVALUATION_SAME', 'This model also evaluates the conversations.');
		}
		else {
			$choices = ConfigboxAiModels::getChoices(ConfigboxAiModels::USE_ANALYSIS);
			$evaluation = sprintf(KText::_('SETUP_ASSISTANT_AI_EVALUATION_OTHER', 'The conversations are evaluated by %s, as set in the Settings.'), isset($choices[$analysis]) ? $choices[$analysis] : $analysis);
		}

		$this->fieldHelps['ai_model'] = KText::_('SETUP_ASSISTANT_AI_MODEL_HELP', 'Enter the key of this model\'s provider below. The provider receives what visitors write - read its note there about where the data is processed.').' '.$evaluation;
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
			$out[] = (object) array('title' => (string) $record->title, 'published' => !empty($record->published));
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
