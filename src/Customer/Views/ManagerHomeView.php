<?php

namespace Rovexo\CbxCore\Customer\Views;

use Commerce2QuoteService;
use ConfigboxAgentAccess;
use ConfigboxCommerce2Dashboard;
use ConfigboxCommerce2ManagerScope;
use ConfigboxCommerce2Partner;
use ConfigboxCommerce2Provisional;
use ConfigboxCommerce2Territory;
use ConfigboxCommerceEnums;
use ConfigboxCurrencyHelper;
use ConfigboxUpdateHelper;
use KenedoPlatform;
use Rovexo\CbxCore\Customer\Views\CompaniesView as ConfigboxViewCompanies;
use Rovexo\CbxCore\Customer\Views\ManagerHomeView as ConfigboxViewManagerhome;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Views\Commerce2DashboardView as ConfigboxViewCommerce2dashboard;

use function count;
use function gmdate;
use function implode;
use function time;

/**
 * ConfigboxViewManagerhome — a regional sales manager's home: the sales partners they look after,
 * the account requests from those partners' territories and the quotes that wait for prices.
 *
 * It shows the partners of the manager's record the current back-office user is linked to
 * (ConfigboxCommerce2ManagerScope::getCurrentManagerId()) - for the restricted manager, for whom it
 * replaces the dashboard, and for a linked administrator alike.
 */
#[LegacyName('ConfigboxViewManagerhome')]
class ManagerHomeView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'managerhome';

	public $usesAdminFrame = true;

	public $component = 'com_configbox';
	public $controllerName = 'managerhome';

	/** @var object|null The manager's record: id, display_name */
	public $manager;

	/** @var bool Whether the user sees their own partners only */
	public $isRestricted = false;

	/** @var object[] The partners: id, company_name, partner_code, status, statusLabel, territories (labels), customers, quotes, orders, waiting, url */
	public $partners = array();

	/** @var object[] People waiting for a decision on their account, oldest first: display_name, company_name, requested_at */
	public $requests = array();

	/** @var object[] Quotes waiting for prices, oldest first: id, quote_number, created_at, partner_name, customer_name, url */
	public $waitingQuotes = array();

	/** @var int */
	public $waitingQuotesTotal = 0;

	/** @var int Orders of the partners in the last 30 days */
	public $ordersLast30 = 0;

	/** @var float Their net value in the base currency */
	public $ordersNetLast30 = 0.0;

	/** @var string */
	public $currency = '';

	/** @var bool Whether the store works with sales partner accounts (and so has account requests) */
	public $showRequests = false;

	public $urlCompanies = '';
	public $urlRequests = '';
	public $urlQuotes = '';
	public $urlOrders = '';
	public $urlManagers = '';

	/**
	 * @var string The dashboard's Commerce panel, in the manager's scope (their partners' quotes and
	 * orders) - for the restricted manager only, for whom this page is the dashboard. A linked
	 * administrator has the full panel on the dashboard.
	 * @see ConfigboxViewCommerce2dashboard
	 */
	public $commerceHtml = '';

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = ConfigboxViewCommerce2dashboard::getInitCall();
		return $calls;
	}

	function getDefaultModel() {
		return NULL;
	}

	function getPageTitle() {
		return KText::_('COMMERCE2_MANAGER_HOME_TITLE', 'My sales partners');
	}

	/**
	 * The cards and figures are the dashboard's (assets/css/dashboard.css), whose rules hang off the
	 * dashboard's view class.
	 *
	 * @return string[]
	 */
	function getViewCssClasses() {
		$classes = parent::getViewCssClasses();
		$classes[] = 'view-admindashboard';
		$classes[] = 'cb-manager-home';
		return $classes;
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/dashboard.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/chatadvisorjournal.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/recommendations.css';
		return $urls;
	}

	/** @var string The panel "Your recommendations" - for a manager named for them (3.8.290) */
	public $recommendationsHtml = '';

	function prepareTemplateVars() {

		$this->recommendationsHtml = KenedoView::getView('ConfigboxViewAdminchatrecommendations')->renderPanel();

		// Quotes past their validity say so in the lists, counts and filters.
		if (ConfigboxUpdateHelper::tableExists('#__cbx_quote')) {
			Commerce2QuoteService::markExpiredQuotes();
		}

		$this->isRestricted = ConfigboxCommerce2ManagerScope::isRestricted();
		$this->showRequests = ConfigboxCommerce2Partner::isEnabled();
		$this->currency = (string) ConfigboxCurrencyHelper::getBaseCurrency()->code;

		$this->urlCompanies = KLink::getRoute('index.php?option=com_configbox&controller=companies', false);
		$this->urlRequests = KLink::getRoute(ConfigboxViewCompanies::getRequestsLink(), false);
		$this->urlQuotes = KLink::getRoute('index.php?option=com_configbox&controller=quotes', false);
		$this->urlOrders = KLink::getRoute('index.php?option=com_configbox&controller=salesorders', false);
		$this->urlManagers = KLink::getRoute('index.php?option=com_configbox&controller=regionalsalesmanagers', false);

		if ($this->isRestricted && ConfigboxCommerce2Dashboard::mayShow()) {
			$this->commerceHtml = KenedoView::getView('ConfigboxViewCommerce2dashboard')->getHtml();
		}

		$managerId = ConfigboxCommerce2ManagerScope::getCurrentManagerId();

		if ($managerId === 0) {
			return;
		}

		$db = KenedoPlatform::getDb();

		$db->setQuery("SELECT `id`, `display_name` FROM `#__cbx_regional_sales_manager` WHERE `id` = ".$managerId);
		$this->manager = $db->loadObject();

		$partnerIds = ConfigboxCommerce2ManagerScope::getPartnerIdsOfManager($managerId);

		if (count($partnerIds) == 0) {
			return;
		}

		$idList = implode(',', $partnerIds);
		$statusLabels = ConfigboxCommerceEnums::companyStatus();
		$showTerritories = ConfigboxCommerce2Territory::isEnabled();

		$db->setQuery("SELECT sp.`id`, sp.`company_name`, sp.`partner_code`, sp.`status`,
				(SELECT COUNT(*) FROM `#__cbx_party` AS c WHERE c.`owner_agent_party_id` = sp.`party_id`) AS `customers`,
				(SELECT COUNT(*) FROM `#__cbx_quote` AS q WHERE q.`sales_partner_id` = sp.`id`) AS `quotes`,
				(SELECT COUNT(*) FROM `#__cbx_quote` AS w WHERE w.`sales_partner_id` = sp.`id` AND w.`status` = 'requested') AS `waiting`,
				(SELECT COUNT(*) FROM `#__cbx_order` AS o WHERE o.`sales_partner_id` = sp.`id` AND ".ConfigboxCommerce2Provisional::sqlVisible('o.').") AS `orders`
			FROM `#__cbx_company` AS sp
			WHERE sp.`id` IN (".$idList.")
			ORDER BY sp.`company_name`");

		foreach ((array) $db->loadObjectList() as $partner) {

			$partner->statusLabel = isset($statusLabels[$partner->status]) ? $statusLabels[$partner->status] : (string) $partner->status;
			$partner->url = KLink::getRoute('index.php?option=com_configbox&controller=companies&task=edit&id='.(int) $partner->id, false);
			$partner->territories = array();

			if ($showTerritories) {
				foreach (ConfigboxCommerce2Territory::getTerritories((int) $partner->id) as $territory) {
					$partner->territories[] = $territory->label;
				}
			}

			$this->partners[] = $partner;
		}

		if ($this->showRequests) {

			$requestIds = ConfigboxCommerce2ManagerScope::getRequestIdsOfPartners($partnerIds);

			if (count($requestIds)) {
				$db->setQuery("SELECT e.`id`, e.`company_name`, e.`requested_at`, p.`display_name`
					FROM `#__cbx_company_user` AS e
					JOIN `#__cbx_party` AS p ON p.`id` = e.`party_id`
					WHERE e.`status` = 'pending' AND e.`id` IN (".implode(',', $requestIds).")
					ORDER BY e.`requested_at`, e.`id`");
				$this->requests = (array) $db->loadObjectList();
			}
		}

		// Requests to use an AI agent of the accounts this manager looks after - where the store lets
		// the managers decide them (ConfigboxAgentAccess).
		if (ConfigboxAgentAccess::managersDecide()) {

			foreach (ConfigboxAgentAccess::getPendingRequests() as $agentRequest) {

				if ((int) $agentRequest->manager_id !== $managerId) {
					continue;
				}

				$this->requests[] = (object) array(
					'id'           => (int) $agentRequest->id,
					'company_name' => ($agentRequest->store_company !== '') ? $agentRequest->store_company : (string) $agentRequest->company_name,
					'requested_at' => $agentRequest->requested_at,
					'display_name' => $agentRequest->display_name,
					'request_type' => ConfigboxAgentAccess::REQUEST_TYPE,
				);
			}

			$this->showRequests = true;
		}

		$db->setQuery("SELECT COUNT(*) FROM `#__cbx_quote` WHERE `status` = 'requested' AND `sales_partner_id` IN (".$idList.")");
		$this->waitingQuotesTotal = (int) $db->loadResult();

		$db->setQuery("SELECT q.`id`, q.`quote_number`, COALESCE(q.`created_at`, q.`updated_at`) AS `created_at`, sp.`company_name` AS `partner_name`, c.`display_name` AS `customer_name`
			FROM `#__cbx_quote` AS q
			JOIN `#__cbx_company` AS sp ON sp.`id` = q.`sales_partner_id`
			LEFT JOIN `#__cbx_party` AS c ON c.`id` = q.`customer_party_id`
			WHERE q.`status` = 'requested' AND q.`sales_partner_id` IN (".$idList.")
			ORDER BY COALESCE(q.`created_at`, q.`updated_at`), q.`id`
			LIMIT 8");

		foreach ((array) $db->loadObjectList() as $quote) {
			$quote->url = KLink::getRoute('index.php?option=com_configbox&controller=quotes&task=edit&id='.(int) $quote->id, false);
			$this->waitingQuotes[] = $quote;
		}

		$db->setPreparedQuery("SELECT COUNT(*) AS `number`, COALESCE(SUM(IF(`currency` = :currency, `total_net`, 0)), 0) AS `net`
			FROM `#__cbx_order`
			WHERE `sales_partner_id` IN (:partner_ids) AND `status` NOT IN ('cancelled', 'canceled') AND COALESCE(`created_at`, `updated_at`) >= :since AND ".ConfigboxCommerce2Provisional::sqlVisible(),
			array('currency' => $this->currency, 'partner_ids' => $partnerIds, 'since' => gmdate('Y-m-d H:i:s', time() - 30 * 86400)));
		$orders = $db->loadObject();

		if ($orders) {
			$this->ordersLast30 = (int) $orders->number;
			$this->ordersNetLast30 = (float) $orders->net;
		}
	}

}
