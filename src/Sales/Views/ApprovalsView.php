<?php

namespace Rovexo\CbxCore\Sales\Views;

use Commerce2QuoteService;
use ConfigboxApprovals;
use ConfigboxCommerce2Company;
use ConfigboxCommerce2CustomerArea;
use ConfigboxCommerce2ManagerScope;
use ConfigboxCommerce2Partner;
use ConfigboxCompanyFromRequest;
use ConfigboxLinePrices;
use ConfigboxQuotePricing;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Access\Views\StaffSignInView;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Events\Observers as KenedoObserver;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;
use Rovexo\CbxCore\Sales\Views\ApprovalsView as ConfigboxViewApprovals;

use function array_filter;
use function array_keys;
use function array_slice;
use function count;
use function date;
use function implode;
use function preg_match;
use function sprintf;
use function strcmp;
use function strtotime;
use function usort;

/**
 * ConfigboxViewApprovals — the storefront page Approvals: everything that waits for the signed-in
 * person's decision, grouped by kind, each with the same decision the back office offers, and what
 * was decided lately. Built from ConfigboxApprovals alone (getPending(), getHistory()), so it shows
 * exactly what the person may decide.
 *
 * `kind` narrows the page to one kind of approval (the filter at the top).
 */
#[LegacyName('ConfigboxViewApprovals')]
class ApprovalsView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'approvals';

	/** The browser's title is the page's (KenedoView::display()). */
	public $setsDocumentTitle = true;

	public $component = 'com_configbox';
	public $controllerName = 'approvals';

	/** @var array[] tab => label, items, link, linkLabel - only those with something waiting */
	public $groups = array();

	/** @var array[] The tabs: key => label, url, count (null for none), active */
	public $tabs = array();

	/** @var string The tab shown: '' for all, a key of getTabDefinitions(), or 'decided' */
	public $kind = '';

	/** @var object The request being rendered (row.php and what it opens to), see describeItem() */
	public $item;

	/** @var int */
	public $total = 0;

	/** @var object[] ConfigboxApprovals::getHistory() */
	public $history = array();

	/** @var string[] company id => name: the sales partners a request may be approved for */
	public $partners = array();

	/** @var string[] company id => name: the customers' companies a request may join */
	public $customerCompanies = array();

	/** @var string */
	public $urlPage = '';

	/** @var string */
	public $urlCustomerArea = '';

	/** @var StaffSignInView|null Above the page while somebody of the staff works here */
	public $staffBar;

	/** @var string The item whose "Adjust before deciding" is open (type-id), after Apply */
	public $open = '';

	/** @var array[] approval key => what "Adjust before deciding" of a quote needs: detail
	 *               (ConfigboxQuotePricing::getDetail()), maySetPrices, pricesBlocker (why not, '' when
	 *               they may), suggestedValidUntil */
	public $adjust = array();

	function getPageTitle() {
		return KText::_('APPROVALS_PAGE_TITLE', 'Approvals');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		// The company pickers are searchable Tom Selects, like the storefront areas' list filters.
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/kenedo/external/tom-select-2.6.2/css/tom-select.bootstrap5.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/storefront.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/commerce2-partner.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/approvals.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/staffsignin.css';
		return $urls;
	}

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		// Deciding sends the form without a page load (ConfigboxXhrFormHelper); the button shows it is busy.
		$calls[] = 'configbox/requestRows::init';
		$calls[] = 'configbox/approvals::initApprovals';
		// "Back to the list price" next to an adjusted unit price.
		$calls[] = 'configbox/quotelineprices::init';
		return $calls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/formissues::initEach';
		$calls[] = 'configbox/approvals::initSelectsEach';
		$calls[] = 'configbox/requestRows::initEach';
		return $calls;
	}

	/**
	 * @param string $link A page's link before routing
	 * @return string Its routed address, carrying the way back here ("Back to approvals")
	 */
	public function linkTo($link) {
		return KLink::getRoute(ConfigboxApprovals::linkFromPage($link, $this->kind), false);
	}

	function getViewCssClasses() {
		$classes = parent::getViewCssClasses();
		// Built from the storefront areas' components (commerce2-partner.css is scoped to .commerce2-partner-view).
		$classes[] = 'commerce2-partner-view';
		$classes[] = 'cb-approvals-view';
		return $classes;
	}

	function prepareTemplateVars() {

		$definitions = $this->getTabDefinitions();
		$tabOfType = array();

		foreach ($definitions as $key => $definition) {
			foreach ($definition['types'] as $type) {
				$tabOfType[$type] = $key;
			}
		}

		// A link may name a kind of approval instead of its tab (the e-mails do).
		$kind = KRequest::getKeyword('kind', '');
		$this->kind = isset($tabOfType[$kind]) ? $tabOfType[$kind] : ((isset($definitions[$kind]) || $kind === 'decided') ? $kind : '');
		$this->urlPage = KLink::getRoute(ConfigboxApprovals::getPageLink(), false);
		$this->staffBar = StaffSignInView::getBar(ConfigboxApprovals::getPageLink());
		$this->urlCustomerArea = ($this->staffBar === null && ConfigboxCommerce2CustomerArea::isEnabled()) ? KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink(), false) : '';

		$waiting = array();
		$quotes = array();

		foreach (ConfigboxApprovals::getPending() as $item) {
			$tab = isset($tabOfType[$item->type]) ? $tabOfType[$item->type] : 'other';
			$waiting[$tab][] = $item;
			$this->total++;
		}

		// The oldest first, also where a tab holds more than one kind
		foreach (array_keys($waiting) as $tab) {
			usort($waiting[$tab], function($a, $b) {
				return strcmp((string) $a->requestedAt, (string) $b->requestedAt);
			});
		}

		$this->tabs[''] = array('label' => KText::_('APPROVALS_FILTER_ALL', 'All'), 'url' => $this->urlPage, 'count' => $this->total, 'active' => ($this->kind === ''));

		foreach ($definitions as $key => $definition) {

			$items = isset($waiting[$key]) ? $waiting[$key] : array();

			if ($items || $this->kind === $key) {
				$this->tabs[$key] = array('label' => $definition['label'], 'url' => KLink::getRoute(ConfigboxApprovals::getPageLink().'&kind='.$key, false), 'count' => count($items), 'active' => ($this->kind === $key));
			}

			if ($items && ($this->kind === '' || $this->kind === $key)) {
				$this->groups[$key] = array('label' => $definition['label'], 'items' => $items, 'link' => '', 'linkLabel' => '');
				$quotes = ($key === 'quotes') ? $items : $quotes;
			}
		}

		$this->tabs['decided'] = array('label' => KText::_('APPROVALS_TAB_DECIDED', 'Decided'), 'url' => KLink::getRoute(ConfigboxApprovals::getPageLink().'&kind=decided', false), 'count' => null, 'active' => ($this->kind === 'decided'));

		if ($this->kind === 'decided') {
			$this->history = ConfigboxApprovals::getHistory(20);
			return;
		}

		$open = KRequest::getString('open', '');
		$this->open = (preg_match('/^[a-z_]+-\d+$/', $open) === 1) ? $open : '';

		// Quotes waiting for prices: adjusted here before deciding, with the pricing pages' own data.
		if ($quotes) {

			$this->groups['quotes']['link'] = $this->linkTo(ConfigboxQuotePricing::getPageLink().'&f[awaiting]=1');
			$this->groups['quotes']['linkLabel'] = KText::_('APPROVALS_ALL_QUOTES_WAITING', 'All quotes waiting for prices');

			foreach ($quotes as $item) {
				$quote = ConfigboxQuotePricing::getQuoteRow($item->id);
				if (!$quote || $item->blocker !== '') {
					continue;
				}
				$blocker = ConfigboxLinePrices::getStaffBlocker($quote, false);
				$this->adjust[$item->key] = array(
					'detail'              => ConfigboxQuotePricing::getDetail($item->id),
					'maySetPrices'        => ($blocker === ''),
					'pricesBlocker'       => $blocker,
					'suggestedValidUntil' => date('Y-m-d', strtotime('+'.Commerce2QuoteService::getValidityDays().' days')),
				);
			}
		}

		// The choices an account request offers - only for those who decide them.
		if (isset($this->groups['accounts'])) {

			$db = KenedoPlatform::getDb();

			$db->setQuery("SELECT `id`, `company_name` FROM `#__cbx_company` WHERE `company_type` = 'sales_partner' AND ".ConfigboxCommerce2ManagerScope::getPartnerCondition('`id`')." ORDER BY `company_name`");
			foreach ((array) $db->loadObjectList() as $row) {
				$this->partners[(int) $row->id] = (string) $row->company_name;
			}

			$db->setPreparedQuery("SELECT `id`, `company_name` FROM `#__cbx_company` WHERE `company_type` = :type ORDER BY `company_name`", array('type' => ConfigboxCommerce2Company::TYPE_DIRECT_CUSTOMER));
			foreach ((array) $db->loadObjectList() as $row) {
				$this->customerCompanies[(int) $row->id] = (string) $row->company_name;
			}
		}

		foreach ($this->groups as $key => $group) {
			foreach ($group['items'] as $item) {
				$this->describeItem($item, $key);
			}
		}
	}

	/**
	 * The page's tabs and the kinds of approval in each, in their order. A store regroups them with the event
	 * onConfigBoxApprovalTabs. A tab shows while something in it waits.
	 *
	 * @return array[] key => label, types (ConfigboxApprovals::TYPE_*)
	 */
	protected function getTabDefinitions() {

		$tabs = array(
			'accounts' => array('label' => KText::_('APPROVALS_TAB_ACCOUNTS', 'Accounts'), 'types' => array(ConfigboxApprovals::TYPE_SALES_PARTNER, ConfigboxApprovals::TYPE_DIRECT_CUSTOMER)),
			'quotes'   => array('label' => KText::_('APPROVALS_TAB_QUOTES', 'Quotes'), 'types' => array(ConfigboxApprovals::TYPE_PRICE_RELEASE)),
			'orders'   => array('label' => KText::_('APPROVALS_TAB_ORDERS', 'Orders'), 'types' => array(ConfigboxApprovals::TYPE_COMPANY_ORDER, ConfigboxApprovals::TYPE_AGENT_ORDER)),
			'details'  => array('label' => KText::_('ACCOUNT_REQUEST_KIND_CHANGE', 'Changed details'), 'types' => array(ConfigboxApprovals::TYPE_COMPANY_CHANGE)),
			'agents'   => array('label' => KText::_('AGENT_REQUESTS_TITLE', 'AI agent use'), 'types' => array(ConfigboxApprovals::TYPE_AGENT_USE)),
			'systems'  => array('label' => KText::_('MACHINE_ACCESS_REQUESTS_TITLE_PLURAL', 'System accesses'), 'types' => array(ConfigboxApprovals::TYPE_MACHINE_ACCESS)),
		);

		KenedoObserver::triggerEvent('onConfigBoxApprovalTabs', array(&$tabs));

		return $tabs;
	}

	/**
	 * Adds what the page shows of a request to ConfigboxApprovals::getItem(): tab, template (account | quote |
	 * request), sub, ago, person, companyFormUrl; for an account question, choices (match | new | other => title,
	 * hint), choice, matchId, companies. A store changes it with the event onConfigBoxApprovalItem.
	 *
	 * @param object $item
	 * @param string $tab
	 */
	protected function describeItem($item, $tab) {

		$isPartner = ($item->type === ConfigboxApprovals::TYPE_SALES_PARTNER);

		$item->tab = $tab;
		$item->sub = $item->subtitle;
		$item->ago = ($item->requestedAt !== '') ? ConfigboxApprovals::getAgo($item->requestedAt) : '';
		$item->person = ($item->requestedBy !== '') ? $item->requestedBy : $item->title;
		$item->template = ($item->type === ConfigboxApprovals::TYPE_PRICE_RELEASE) ? 'quote' : 'request';
		$item->companyFormUrl = '';
		$item->question = '';
		$item->choices = array();
		$item->choice = '';
		$item->matchId = 0;
		$item->companies = array();

		if (ConfigboxCompanyFromRequest::isCompanyRequestType($item->type)) {

			$item->template = 'account';
			$item->sub = sprintf($isPartner ? KText::_('APPROVALS_SUB_PARTNER', 'Sales partner account for %s') : KText::_('APPROVALS_SUB_COMPANY', 'Company account for %s'), $item->subtitle);
			$item->facts = array_slice($item->facts, 0, 1, true) + array(KText::_('ACCOUNT_REQUEST_COMPANY_LABEL', 'Company') => $item->subtitle) + $item->facts;
			$item->companyFormUrl = KLink::getRoute(ConfigboxApprovals::getPageLink().'&act=company_form&approval_type='.$item->type.'&approval_id='.(int) $item->id.'&output_mode=view_only', false);
			$item->question = $isPartner ? KText::_('ACCOUNT_REQUEST_QUESTION_PARTNER', 'Which sales partner is it for?') : KText::_('ACCOUNT_REQUEST_QUESTION_COMPANY', 'Which company is it for?');
			$item->companies = $isPartner ? $this->partners : $this->customerCompanies;

			$similar = $isPartner ? ConfigboxCommerce2Partner::findSimilar($item->subtitle) : ConfigboxCommerce2CustomerArea::findSimilar($item->subtitle);

			if ($similar) {
				$item->matchId = (int) $similar[0]->id;
				$item->choices['match'] = array('title' => (string) $similar[0]->company_name, 'hint' => ConfigboxApprovals::describeSimilarCompany($similar[0], $isPartner));
			}

			$item->choices['new'] = array('title' => KText::_('ACCOUNT_REQUEST_NEW_COMPANY', 'A new company'), 'hint' => KText::_('ACCOUNT_REQUEST_NEW_COMPANY_HINT', 'Its form opens, filled in from what they told you'));

			if (count($item->companies) > ($similar ? 1 : 0)) {
				$item->choices['other'] = array('title' => $isPartner ? KText::_('ACCOUNT_REQUEST_OTHER_PARTNER', 'Another of your sales partners') : KText::_('ACCOUNT_REQUEST_OTHER_COMPANY', 'One of your companies'), 'hint' => '');
			}

			$item->choice = $similar ? 'match' : 'new';
		}

		if ($item->template !== 'quote') {
			if ($item->requestedBy !== '') {
				$item->facts[KText::_('APPROVALS_REQUESTED_BY', 'Requested by')] = $item->requestedBy;
			}
			if ($item->requestedAt !== '') {
				$item->facts[KText::_('ACCOUNT_REQUEST_ASKED_ON', 'Asked on')] = KenedoTimeHelper::getFormatted($item->requestedAt, 'date');
			}
		}

		KenedoObserver::triggerEvent('onConfigBoxApprovalItem', array(&$item));
	}

	/**
	 * @param object $entry ConfigboxApprovals::getHistory()
	 * @return string What was decided, in a word
	 */
	public function getOutcomeLabel($entry) {

		if ($entry->outcome === 'returned') {
			return KText::_('APPROVALS_OUTCOME_RETURNED', 'Returned');
		}
		if ($entry->outcome === 'declined') {
			return KText::_('APPROVALS_OUTCOME_DECLINED', 'Declined');
		}

		return ($entry->type === ConfigboxApprovals::TYPE_PRICE_RELEASE) ? KText::_('APPROVALS_OUTCOME_RELEASED', 'Released') : KText::_('APPROVALS_OUTCOME_APPROVED', 'Approved');
	}

	/**
	 * @param object $entry
	 * @return string What stands under the title: whose it is, or what kind of request it was
	 */
	public function getHistorySub($entry) {
		if ($entry->type === ConfigboxApprovals::TYPE_DIRECT_CUSTOMER) {
			return implode(' · ', array_filter(array(KText::_('ACCOUNT_REQUEST_KIND_COMPANY', 'Company account'), $entry->subtitle)));
		}
		return ($entry->type === ConfigboxApprovals::TYPE_PRICE_RELEASE && $entry->subtitle !== '') ? $entry->subtitle : implode(' · ', array_filter(array($entry->typeLabel, $entry->subtitle)));
	}

}
