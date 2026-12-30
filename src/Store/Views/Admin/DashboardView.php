<?php

namespace Rovexo\CbxCore\Store\Views\Admin;

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Access\AccessCheck;
use CbSettings;
use ConfigboxAdminAssistantHelper;
use ConfigboxBackOfficePermissions;
use ConfigboxCommerce2Dashboard;
use ConfigboxCommerce2Partner;
use ConfigboxCommerce2Settings;
use ConfigboxCurrencyHelper;
use ConfigboxDashboardQueue;
use ConfigboxDashboardQueueKind;
use ConfigboxOss;
use ConfigboxSetupAssistant;
use ConfigboxSetupChecks;
use ConfigboxSystemVars;
use ConfigboxTaxTreatment;
use ConfigboxUpdateHelper;
use Exception;
use KenedoPlatform;
use Rovexo\CbxCore\Assistant\Views\Admin\SetupAssistantView as ConfigboxViewAdminsetupassistant;
use Rovexo\CbxCore\Catalog\Views\Admin\ProductTourView as ConfigboxViewAdminproducttour;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Views\Commerce2DashboardView as ConfigboxViewCommerce2dashboard;
use Rovexo\CbxCore\Store\Models\DashboardModel as ConfigboxModelDashboard;
use Rovexo\CbxCore\Store\Views\Admin\DashboardView as ConfigboxViewAdmindashboard;
use stdClass;

use function abs;
use function array_filter;
use function array_intersect_key;
use function array_map;
use function array_merge;
use function array_values;
use function count;
use function explode;
use function implode;
use function in_array;
use function max;
use function round;
use function shuffle;
use function sprintf;

#[LegacyName('ConfigboxViewAdmindashboard')]
class DashboardView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'admindashboard';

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
	 * @var array[] The queue "Waiting for you" by urgency: urgency => array(title, items) - ConfigboxDashboardQueue::getGroups().
	 *              Only what the signed-in user may decide or fix.
	 */
	public $queueGroups = array();

	/** @var array[] The queue's filter tabs: key => array(label, count) - ConfigboxDashboardQueue::getTabs() */
	public $queueTabs = array();

	/** @var int How many rows wait for the user in all */
	public $queueCount = 0;

	/** @var int How many of them today */
	public $queueTodayCount = 0;

	/** @var object The row the part queue_item draws (a ConfigboxDashboardQueueKind::newItem() object) */
	public $queueItem;

	/** @var mixed What the row's detail part draws (the item's detail) */
	public $queueDetail;

	/**
	 * @var bool Whether the assistant's box shows on top (part `ask`): only where the back-office assistant is set up and
	 *           works for this user (ConfigboxAdminAssistantHelper::isConfigured() - the `ai` add-on, a working key, not a
	 *           regional sales manager). Nowhere else - no box that leads to "connect a provider first".
	 */
	public $assistantReady = false;

	/** @var string[] The questions offered under the box */
	public $assistantSuggestions = array();

	/**
	 * @var object|null The figures beside the queue (part `figures`) where Commerce is on: kpis (label, value, change,
	 *                  trend: down|up|same, spark), stages (label, count, value, share, tone, url), split (own, partner,
	 *                  each label, value, orders, change), valueBasis, urlQuotes, urlTerritoryMap. null where Commerce is
	 *                  off or the user may not see quotes and orders.
	 */
	public $figures = null;

	/** @var string The headline's line under it: the last 30 days' order value against the 30 days before */
	public $summaryLine = '';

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
		return $urls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/dashboard::initDashboard';
		// Check now in the licence notices (ConfigboxLicense::getNotices()).
		$calls[] = 'configbox/adminLicense::initLicenseNoticesOnce';
		$calls[] = ConfigboxViewCommerce2dashboard::getInitCall();
		return $calls;
	}

	/**
	 * @var string The Commerce panel - quotes, orders and their trend - where Commerce is on and the
	 * user may see quotes and orders; it takes the place of the classic Recent orders card.
	 * @see ConfigboxViewCommerce2dashboard
	 */
	public $commerceHtml = '';

	/**
	 * @var bool Whether the classic checkout's panels show: the pulse band (part `pulse`: its orders and net
	 * value of 30 days, customers, published products, the 12 weeks of carts, quotations and orders) and the
	 * latest classic orders. Only where Commerce is off (mode `off`); in `eval` and `live` the Commerce panel
	 * takes their place.
	 */
	public $showClassicPanels = true;

	/**
	 * @var object|null Where the store stands against the EUR 10,000 threshold for sales to consumers in other EU
	 *                  countries (ConfigboxOss::thresholdStatus(), part `ossthreshold`); null for a store outside the
	 *                  EU or one without such sales
	 */
	public $ossThreshold = null;

	/** @var array What the update to the new permissions changed - part `permissionsnotice` (Access\Staff\UpdateNotice) */
	public $permissionPoints = array();

	/** @var string ConfigboxOss::getMode() */
	public $ossMode = '';

	/** @var bool Whether the person may open the catalog: its counts and the link to it */
	public $mayOpenCatalog = false;

	/** @var string The full map's screen */
	public $urlTerritoryMap = '';

	/**
	 * Whether the dashboard links to the territory map ("Open the map" beside Who sells): Commerce on, sales
	 * partners on, and the person may open the map's own screen (the menu's and the controller's gate).
	 *
	 * @return bool
	 */
	public static function mayShowTerritoryMap() {
		return ConfigboxCommerce2Settings::isEnabled()
			&& ConfigboxCommerce2Partner::isEnabled()
			&& ConfigboxBackOfficePermissions::mayOpenController('salespartnermap');
	}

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
	/** @var array Where the setup stands: ConfigboxSetupAssistant::getProgress() (the same states as the assistant) */
	public $setupProgress = array();
	/** @var array[] The checklist items by the step they belong to (step key => items); '' for items of no open step */
	public $setupChecksByStep = array();
	/** @var string[] The steps that are done, for "Show what is done" */
	public $setupDoneSteps = array();
	/** @var object The checklist item the part setup_check draws */
	public $setupCheck;
	/** @var string The step the part setup_step draws */
	public $setupStepKey = '';
	/** @var string The assistant's next open step, or its overview */
	public $urlSetupContinue = '';

	/**
	 * The Store setup card reads the assistant's own states (getProgress), grouped the same way as its end screen:
	 * needed for selling, can wait, done. A checklist item is shown under the step it belongs to.
	 */
	protected function prepareSetupCard() {

		$this->setupProgress = ConfigboxSetupAssistant::getProgress();
		$this->urlSetupContinue = KLink::getRoute('index.php?option=com_configbox&controller=adminsetupassistant', false);

		$openSteps = array_merge($this->setupProgress['requiredLeft'], $this->setupProgress['open']);
		if ($openSteps) {
			$this->urlSetupContinue = ConfigboxViewAdminsetupassistant::getStepUrl($openSteps[0]);
		}

		$this->setupChecksByStep = array('' => array());
		foreach ($this->setupChecks as $check) {
			$stepKey = !empty($check->step) ? ConfigboxSetupAssistant::resolveKey($check->step) : '';
			if ($stepKey === '' || !in_array($stepKey, $openSteps, true)) {
				$stepKey = '';
			}
			$this->setupChecksByStep[$stepKey][] = $check;
		}

		$this->setupDoneSteps = array();
		foreach ($this->setupProgress['states'] as $stepKey => $state) {
			if ($state['state'] === ConfigboxSetupAssistant::STEP_DONE) {
				$this->setupDoneSteps[] = $stepKey;
			}
		}
	}

	function prepareTemplateVars() {

		// The setup assistant's welcome, once: for a store that never set anything up, and after an upgrade that brought
		// steps new to the store (until "Remind me later" runs out). The first-run wizard is the assistant's first phase.
		if (ConfigboxBackOfficePermissions::canEditSettings() && ConfigboxSetupAssistant::wantsWelcome()) {
			KenedoPlatform::p()->redirect(KLink::getRoute('index.php?option=com_configbox&controller=adminsetupassistant'));
		}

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
		$access = Cbx::get(AccessCheck::class);

		// What somebody may not open is not shown here either: no figures, no links into it
		$this->mayOpenCatalog = $access->may('catalog:view');
		$this->currentStats = $access->mayAnyOf(array('system:view', 'settings:view')) ? $model->getCurrentStats() : array();

		$this->permissionPoints = Cbx::get(\Rovexo\CbxCore\Access\Staff\UpdateNotice::class)->getPoints();

		// The EUR 10,000 threshold (part ossthreshold): for an EU store that sells to consumers in other EU countries
		if ($access->may('payments:view') && ConfigboxUpdateHelper::tableFieldExists('#__cbx_config', 'oss_mode') && ConfigboxTaxTreatment::storeAppliesEuRules()) {
			$status = ConfigboxOss::thresholdStatus();
			if ($status->current > 0 || $status->previous > 0 || ConfigboxOss::getMode() !== ConfigboxOss::MODE_OFF) {
				$this->ossThreshold = $status;
				$this->ossMode = ConfigboxOss::getMode();
			}
		}

		// With Commerce on (eval or live), the classic checkout's panels go - and their queries with them.
		$this->showClassicPanels = !ConfigboxCommerce2Settings::isEnabled() && $access->may('orders:view');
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

		// The territory map is one click away (the figures' "Open the map"); it no longer leads the dashboard.
		if (self::mayShowTerritoryMap()) {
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
		$this->prepareSetupCard();
		$this->setupMayCreateGroups = $this->setupMayAct &&(KenedoPlatform::p()->getBackOfficeAccessLevel(KenedoPlatform::p()->getBackOfficeUserId()) === 'full');

		$this->queueGroups = ConfigboxDashboardQueue::getGroups();
		$this->queueTabs = ConfigboxDashboardQueue::getTabs();
		$this->queueCount = ConfigboxDashboardQueue::countItems();
		$this->queueTodayCount = ConfigboxDashboardQueue::countItems(ConfigboxDashboardQueueKind::URGENCY_TODAY);

		$this->assistantReady = ConfigboxAdminAssistantHelper::isConfigured();
		if ($this->assistantReady) {
			$this->assistantSuggestions = $this->getAssistantSuggestions();
		}

		if (ConfigboxCommerce2Dashboard::mayShow()) {
			$this->figures = $this->getFigures();
			$this->summaryLine = $this->getSummaryLine($this->figures);
		}

	}

	/**
	 * The questions under the assistant's box - about what the dashboard shows.
	 *
	 * @return string[]
	 */
	protected function getAssistantSuggestions() {

		$suggestions = array();

		if ($this->queueCount) {
			$suggestions[] = KText::_('DASHBOARD_ASK_FIRST', 'What should I deal with first?');
		}

		if (ConfigboxCommerce2Dashboard::mayShow()) {
			$suggestions[] = KText::_('DASHBOARD_ASK_TREND', 'How are sales going compared to last month?');
			$suggestions[] = KText::_('DASHBOARD_ASK_QUOTES', 'Which open quotes should I follow up?');
		}

		$suggestions[] = KText::_('DASHBOARD_ASK_STORE', 'What could I improve in my store?');

		return $suggestions;
	}

	/**
	 * The figures beside the queue: the last 30 days against the 30 days before, the open work by stage, and who sells.
	 *
	 * @return object
	 */
	protected function getFigures() {

		$panel = ConfigboxCommerce2Dashboard::getPanelOnce();
		$days = $panel->trends['days'];
		$current = $days['current'];
		$previous = $days['previous'];
		$money = function($value) use ($panel) {
			return ConfigboxCurrencyHelper::getFormattedWithSymbol((float) $value, $panel->currencySymbol, 0);
		};

		$conversion = function($figures) {
			return $figures['quotes'] ? (int) round(100 * $figures['converted'] / $figures['quotes']) : null;
		};

		$figures = new stdClass();
		$figures->valueBasis = $panel->showsNet
			? sprintf(KText::_('DASHBOARD_C2_VALUES_NET', 'Values are net, in %s.'), $panel->currency)
			: sprintf(KText::_('DASHBOARD_C2_VALUES_GROSS', 'Values are gross, in %s.'), $panel->currency);
		$figures->urlQuotes = ConfigboxCommerce2Dashboard::getQuotesLink(array());
		$figures->urlTerritoryMap = $this->urlTerritoryMap;

		$values = array_map(function($bucket) { return (float) $bucket['value']; }, $days['buckets']);
		$orders = array_map(function($bucket) { return (float) $bucket['orders']; }, $days['buckets']);
		$quotes = array_map(function($bucket) { return (float) $bucket['quotes']; }, $days['buckets']);

		$figures->kpis = array(
			self::kpi(KText::_('DASHBOARD_KPI_ORDER_VALUE', 'Order value'), $money($current['value']), $current['value'], $previous['value'], $money($previous['value']), $values),
			self::kpi(KText::_('Orders'), (string) $current['orders'], $current['orders'], $previous['orders'], (string) $previous['orders'], $orders),
			self::kpi(KText::_('DASHBOARD_KPI_QUOTES', 'Quotes'), (string) $current['quotes'], $current['quotes'], $previous['quotes'], (string) $previous['quotes'], $quotes),
		);

		$rateNow = $conversion($current);
		$ratePrev = $conversion($previous);
		if ($rateNow !== null) {
			$kpi = self::kpi(KText::_('DASHBOARD_KPI_CONVERSION', 'Quotes that became orders'), $rateNow.' %', $rateNow, $ratePrev ?? 0, ($ratePrev !== null) ? $ratePrev.' %' : '-', array());
			// Points, not per cent of per cent
			if ($ratePrev !== null && $rateNow !== $ratePrev) {
				$kpi->change = sprintf(KText::_('DASHBOARD_KPI_POINTS', '%s points'), abs($rateNow - $ratePrev));
			}
			$figures->kpis[] = $kpi;
		}

		$tiles = array();
		foreach ($panel->quoteTiles as $tile) {
			$tiles['quote-'.$tile->key] = $tile;
		}
		foreach ($panel->orderTiles as $tile) {
			$tiles['order-'.$tile->key] = $tile;
		}

		$stages = array(
			'quote-requested' => array(KText::_('DASHBOARD_STAGE_PRICE', 'Waiting for a price'), 'critical'),
			'quote-sent'      => array(KText::_('DASHBOARD_STAGE_CUSTOMER', 'Waiting for the customer'), 'warning'),
			'order-pending'   => array(KText::_('DASHBOARD_STAGE_PENDING', 'Ordered, not confirmed'), 'critical'),
			'order-confirmed' => array(KText::_('DASHBOARD_STAGE_TO_SHIP', 'Confirmed, to ship'), 'info'),
			'order-unpaid'    => array(KText::_('DASHBOARD_STAGE_UNPAID', 'Not paid'), 'warning'),
		);

		// Where the host shop owns the checkout, the host confirms, ships and collects its orders: only the quotes' stages
		if (ConfigboxCommerce2Settings::hostOwnsCheckout()) {
			$stages = array_intersect_key($stages, array('quote-requested' => true, 'quote-sent' => true));
		}

		$figures->stages = array();
		$max = 0.0;
		foreach ($stages as $key => list($label, $tone)) {
			if (isset($tiles[$key])) {
				$max = max($max, $tiles[$key]->value);
			}
		}
		foreach ($stages as $key => list($label, $tone)) {
			if (!isset($tiles[$key])) {
				continue;
			}
			$tile = $tiles[$key];
			$figures->stages[] = (object) array(
				'key'   => $key,
				'label' => $label,
				'count' => $tile->number,
				'value' => $money($tile->value),
				'share' => $max > 0 ? max(($tile->value > 0) ? 2 : 0, (int) round(100 * $tile->value / $max)) : 0,
				'tone'  => $tone,
				'url'   => $tile->url,
			);
		}

		$figures->split = null;
		if ($panel->showSplit) {
			$year = $panel->trends['months'];
			$now = $year['current'];
			$before = $year['previous'];
			$figures->split = (object) array(
				'own' => (object) array(
					'label'  => KText::_('DASHBOARD_SPLIT_OWN', 'Own sales'),
					'value'  => $money($now['value'] - $now['valuePartner']),
					'raw'    => $now['value'] - $now['valuePartner'],
					'orders' => $now['orders'] - $now['ordersPartner'],
					'change' => self::change($now['value'] - $now['valuePartner'], $before['value'] - $before['valuePartner']),
				),
				'partner' => (object) array(
					'label'  => KText::_('DASHBOARD_SPLIT_PARTNERS', 'Sales partners'),
					'value'  => $money($now['valuePartner']),
					'raw'    => $now['valuePartner'],
					'orders' => $now['ordersPartner'],
					'change' => self::change($now['valuePartner'], $before['valuePartner']),
				),
			);
			$total = $figures->split->own->raw + $figures->split->partner->raw;
			$figures->split->partnerShare = $total > 0 ? (int) round(100 * $figures->split->partner->raw / $total) : 0;
		}

		return $figures;
	}

	/**
	 * @param float $now
	 * @param float $before
	 * @return object percent (int|null), trend: up|down|same
	 */
	protected static function change($now, $before) {
		if ($before <= 0) {
			return (object) array('percent' => null, 'trend' => ($now > 0) ? 'up' : 'same');
		}
		$percent = (int) round(100 * ($now - $before) / $before);
		return (object) array('percent' => abs($percent), 'trend' => ($percent > 0) ? 'up' : (($percent < 0) ? 'down' : 'same'));
	}

	/**
	 * One figure of the last 30 days.
	 *
	 * @param string $label
	 * @param string $value      shown
	 * @param float $now
	 * @param float $before
	 * @param string $beforeText shown as "was ..."
	 * @param float[] $series    per day, for the line under it
	 * @return object label, value, change, trend, before, spark (SVG polyline points, '' for none)
	 */
	protected static function kpi($label, $value, $now, $before, $beforeText, array $series) {

		$change = self::change($now, $before);

		$points = '';
		if (count($series) > 1 && max($series) > 0) {
			$max = max($series);
			$step = 120 / (count($series) - 1);
			$coordinates = array();
			foreach (array_values($series) as $i => $y) {
				$coordinates[] = round($i * $step, 1).','.round(26 - 24 * $y / $max, 1);
			}
			$points = implode(' ', $coordinates);
		}

		return (object) array(
			'label'  => $label,
			'value'  => $value,
			'change' => ($change->percent !== null) ? $change->percent.' %' : '',
			'trend'  => $change->trend,
			'before' => sprintf(KText::_('DASHBOARD_KPI_WAS', 'was %s'), $beforeText),
			'spark'  => $points,
		);
	}

	/**
	 * "Order value in the last 30 days: €75,616, 59 % less than the 30 days before."
	 *
	 * @param object $figures
	 * @return string
	 */
	protected function getSummaryLine($figures) {

		$kpi = $figures->kpis[0];

		if ($kpi->trend === 'same' || $kpi->change === '') {
			return sprintf(KText::_('DASHBOARD_SUMMARY_SAME', 'Order value in the last 30 days: %s.'), $kpi->value);
		}

		return ($kpi->trend === 'up')
			? sprintf(KText::_('DASHBOARD_SUMMARY_UP', 'Order value in the last 30 days: %1$s, %2$s more than the 30 days before.'), $kpi->value, $kpi->change)
			: sprintf(KText::_('DASHBOARD_SUMMARY_DOWN', 'Order value in the last 30 days: %1$s, %2$s less than the 30 days before.'), $kpi->value, $kpi->change);
	}
	
}
