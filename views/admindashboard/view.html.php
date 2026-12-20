<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdmindashboard extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'admindashboard';

	/**
	 * @var object[] List of issues that absolutely need to be resolved
	 * @see ConfigboxModelDashboard::getCriticalIssues
	 */
	public $criticalIssues;

	/**
	 * @var object[] List of issues that may cause problems
	 * @see ConfigboxModelDashboard::getIssues
	 */
	public $issues;

	/**
	 * @var object[] List of performance tips
	 * @see ConfigboxModelDashboard::getPerformanceTips
	 */
	public $performanceTips;

	/**
	 * @var object[] List of server stats
	 * @see ConfigboxModelDashboard::getCurrentStats
	 */
	public $currentStats;

	/**
	 * @var bool Indicates if product tour should be shown
	 */
	public $showProductTour = false;

	/**
	 * @var string HTML for the admin product tour
	 * @see ConfigboxViewAdminproducttour
	 */
	public $tourHtml;


	/**
	 * @var string
	 */
	public $urlEndPointDashboardInfo;

	/**
	 * @var string
	 */
	public $licenseKey;

	/**
	 * @var string
	 */
	public $configboxVersion;

	/**
	 * @var object Store KPIs for the pulse band
	 * @see ConfigboxModelDashboard::getStoreKpis
	 */
	public $storeKpis;

	/**
	 * @var object[] Store activity (carts/quotations/orders) per ISO week, oldest first
	 * @see ConfigboxModelDashboard::getWeeklyActivity
	 */
	public $weeklyActivity;

	/**
	 * @var object[] Latest orders
	 * @see ConfigboxModelDashboard::getRecentOrders
	 */
	public $recentOrders;

	/**
	 * @var object Catalog entity counts
	 * @see ConfigboxModelDashboard::getCatalogCounts
	 */
	public $catalogCounts;

	/**
	 * @var string The base currency symbol, for the net order value KPI
	 */
	public $currencySymbol;

	/**
	 * @return ConfigboxModelDashboard
	 * @throws Exception
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelDashboard');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/dashboard.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/chatadvisorjournal.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/recommendations.css';
		if (self::mayShowTerritoryMap()) {
			$urls[] = ConfigboxPeriodPickerHelper::getStyleSheetUrl();
			$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/sales-partner-map.css';
		}
		return $urls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/dashboard::initDashboard';
		// Check now in the licence notices (ConfigboxLicense::getNotices()).
		$calls[] = 'configbox/adminLicense::initLicenseNoticesOnce';
		$calls[] = ConfigboxViewCommerce2dashboard::getInitCall();
		if (self::mayShowTerritoryMap()) {
			$calls[] = 'configbox/salesPartnerMap::initMapEach';
		}
		return $calls;
	}

	/**
	 * @var string The Commerce panel - quotes, orders and their trend - where Commerce is on and the
	 * user may see quotes and orders; it takes the place of the classic Recent orders card.
	 * @see ConfigboxViewCommerce2dashboard
	 */
	public $commerceHtml = '';

	/**
	 * @var string The panel "Your recommendations" - for whoever has recommendations to act on
	 * (assigned, ready for review, new for the supervisor or the group). @see ConfigboxViewAdminchatrecommendations::renderPanel()
	 */
	public $recommendationsHtml = '';

	/** @var bool Commerce and sales partners are switched on: the dashboard says who waits for an account */
	public $showAccountRequests = false;

	/**
	 * @var bool Whether the classic checkout's panels show: the pulse band (part `pulse`: its orders and net
	 * value of 30 days, customers, published products, the 12 weeks of carts, quotations and orders) and the
	 * latest classic orders. Only where Commerce is off (mode `off`); in `eval` and `live` the Commerce panel
	 * takes their place.
	 */
	public $showClassicPanels = true;

	/** @var bool Whether the territory map leads the dashboard (part `territories`), see mayShowTerritoryMap() */
	public $showTerritoryMap = false;

	/** @var string The territory map (ConfigboxViewSalesPartnerMap, embedded, sales trends first) */
	public $territoryMapHtml = '';

	/** @var string The full map's screen */
	public $urlTerritoryMap = '';

	/**
	 * Whether the dashboard shows the territory map: Commerce on, sales partners on, and the person may open the
	 * map's own screen (the menu's and the controller's gate).
	 *
	 * @return bool
	 */
	public static function mayShowTerritoryMap() {
		return ConfigboxCommerce2Settings::isEnabled()
			&& ConfigboxCommerce2Partner::isEnabled()
			&& ConfigboxBackOfficePermissions::mayOpenController('salespartnermap');
	}
	/** @var object[] The people waiting for a decision on their account request, oldest first (a handful) */
	public $accountRequests = array();
	/** @var int How many wait in all */
	public $accountRequestsTotal = 0;
	/** @var string Where the requests are decided */
	public $urlAccountRequests = '';

	/** @var object[] The setup checklist's items that are not in order, ignored ones included (each has `ignored`) @see ConfigboxSetupChecks::getItems */
	public $setupChecks = array();
	/** @var int How many of them the store ignores */
	public $setupChecksIgnored = 0;
	/** @var bool Whether the user may fix and ignore them (may change the settings) */
	public $setupMayAct = false;
	/** @var bool Whether the user may create user groups (a Super User) */
	public $setupMayCreateGroups = false;
	/** @var string The setup assistant's first step @see ConfigboxSetupAssistant */
	public $urlSetupAssistant = '';
	/** @var bool Whether the owner has been through the assistant's first step ("Run ... again") */
	public $setupAssistantChosen = false;
	/** @var array[] The assistant's steps for this store - a checklist item links to its step when it is one of them */
	public $setupAssistantSteps = array();

	function prepareTemplateVars() {

		if (ConfigboxSystemVars::getVar('post_install_done') == NULL) {
			KenedoPlatform::p()->redirect(KLink::getRoute('index.php?option=com_configbox&controller=adminpostinstall'));
		}

		$this->recommendationsHtml = KenedoView::getView('ConfigboxViewAdminchatrecommendations')->renderPanel();

		if (ConfigboxSystemVars::getVar('admin_tour_done') == NULL) {
			$tourView = KenedoView::getView('ConfigboxViewAdminproducttour');
			$this->showProductTour = false;
			$this->tourHtml = $tourView->getHtml();
		}

		$model = $this->getDefaultModel();

		$this->licenseKey = CbSettings::getInstance()->get('product_key');
		$this->configboxVersion = KenedoPlatform::p()->getApplicationVersion();

		$serverList = explode(',', CbSettings::getInstance()->get('license_manager_satellites'));
		shuffle($serverList);

		$this->urlEndPointDashboardInfo = 'https://www.configbox.at/external/dashboard/dashboard.php';

		$this->criticalIssues = $model->getCriticalIssues();
		$this->issues = $model->getIssues();
		$this->performanceTips = $model->getPerformanceTips();
		$this->currentStats = $model->getCurrentStats();

		// With Commerce on (eval or live), the classic checkout's panels go - and their queries with them.
		$this->showClassicPanels = !ConfigboxCommerce2Settings::isEnabled();
		if ($this->showClassicPanels) {
			$this->storeKpis = $model->getStoreKpis();
			$this->weeklyActivity = $model->getWeeklyActivity(12);
			$this->recentOrders = $model->getRecentOrders(6);
		}
		else {
			$this->recentOrders = array();
		}
		if (ConfigboxCommerce2Dashboard::mayShow()) {
			$this->commerceHtml = KenedoView::getView('ConfigboxViewCommerce2dashboard')->getHtml();
		}

		// The territory map on top, its sales trends first.
		$this->showTerritoryMap = self::mayShowTerritoryMap();
		if ($this->showTerritoryMap) {
			$mapView = KenedoView::getView('ConfigboxViewSalesPartnerMap');
			$mapView->embedded = true;
			$mapView->initialMode = 'trend';
			$this->territoryMapHtml = $mapView->getHtml();
			$this->urlTerritoryMap = KLink::getRoute('index.php?option=com_configbox&controller=salespartnermap', false);
		}
		$this->catalogCounts = $model->getCatalogCounts();
		$this->currencySymbol = ConfigboxCurrencyHelper::getBaseCurrency()->symbol;

		$this->setupChecks = ConfigboxSetupChecks::getItems();
		$this->setupChecksIgnored = count(array_filter($this->setupChecks, function ($item) { return $item->ignored; }));
		$this->setupMayAct = ConfigboxBackOfficePermissions::canEditSettings();
		$this->urlSetupAssistant = ConfigboxViewAdminsetupassistant::getStepUrl('features');
		$this->setupAssistantChosen = ConfigboxSetupAssistant::hasChosen();
		$this->setupAssistantSteps = ConfigboxSetupAssistant::getStepsForStore();
		$this->setupMayCreateGroups = $this->setupMayAct &&(KenedoPlatform::p()->getBackOfficeAccessLevel(KenedoPlatform::p()->getBackOfficeUserId()) === 'full');

		if (ConfigboxCommerce2Settings::isEnabled() && ConfigboxCommerce2CustomerArea::queueIsOpen()) {
			// Sales partner requests and company account requests, the oldest first.
			$pending = ConfigboxCommerce2CustomerArea::getPendingForQueue();
			$this->showAccountRequests = true;
			$this->accountRequestsTotal = count($pending);
			$this->accountRequests = array_slice($pending, 0, 5);
			$this->urlAccountRequests = KLink::getRoute(ConfigboxViewCompanies::getRequestsLink());
		}

	}
	
}
