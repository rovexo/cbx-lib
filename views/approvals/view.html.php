<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxViewApprovals — the storefront page Approvals: everything that waits for the signed-in
 * person's decision, grouped by kind, each with the same decision the back office offers, and what
 * was decided lately. Built from ConfigboxApprovals alone (getPending(), getHistory()), so it shows
 * exactly what the person may decide.
 *
 * `kind` narrows the page to one kind of approval (the filter at the top).
 */
class ConfigboxViewApprovals extends KenedoView {

	/** The browser's title is the page's (KenedoView::display()). */
	public $setsDocumentTitle = true;

	public $component = 'com_configbox';
	public $controllerName = 'approvals';

	/** @var array[] type => (label, items) - only kinds with something waiting */
	public $groups = array();

	/** @var string[] type => label + count, for the filter */
	public $filters = array();

	/** @var string The kind the page is narrowed to, '' for all */
	public $kind = '';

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

	/** @var string The pricing list narrowed to quotes waiting for prices, '' for somebody who may not price */
	public $urlPricingList = '';

	/** @var string The item whose "Adjust before deciding" is open (type-id), after Apply */
	public $open = '';

	/** @var array[] approval key => what "Adjust before deciding" of a quote needs: detail
	 *               (ConfigboxQuotePricing::getDetail()), maySetPrices, pricesBlocker (why not, '' when
	 *               they may), suggestedValidUntil */
	public $adjust = array();

	/** @var object|null The item tmpl/adjust.php is for - set by the decision form right before rendering it */
	public $adjustItem;

	/** @var array|null That item's entry of $adjust - set with $adjustItem */
	public $adjustEntry;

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
		return $urls;
	}

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		// Deciding sends the form without a page load (ConfigboxXhrFormHelper); the button shows it is busy.
		$calls[] = 'configbox/xhrforms::initXhrForms';
		$calls[] = 'configbox/approvals::initApprovals';
		// "Back to the list price" next to an adjusted unit price.
		$calls[] = 'configbox/quotelineprices::init';
		return $calls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/formissues::initEach';
		$calls[] = 'configbox/approvals::initSelectsEach';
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

		$this->kind = KRequest::getKeyword('kind', '');
		$this->urlPage = KLink::getRoute(ConfigboxApprovals::getPageLink(), false);
		$this->urlCustomerArea = ConfigboxCommerce2CustomerArea::isEnabled() ? KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink(), false) : '';

		$types = ConfigboxApprovals::getTypes();
		$counts = array();

		foreach (ConfigboxApprovals::getPending() as $item) {
			if (!isset($counts[$item->type])) {
				$counts[$item->type] = 0;
			}
			$counts[$item->type]++;
			$this->total++;

			if ($this->kind !== '' && $this->kind !== $item->type) {
				continue;
			}

			if (!isset($this->groups[$item->type])) {
				$this->groups[$item->type] = array('label' => $types[$item->type]['labelPlural'], 'items' => array());
			}
			$this->groups[$item->type]['items'][] = $item;
		}

		foreach ($counts as $type => $count) {
			$this->filters[$type] = $types[$type]['labelPlural'].' ('.$count.')';
		}

		$this->history = ConfigboxApprovals::getHistory(20);

		$open = KRequest::getString('open', '');
		$this->open = (preg_match('/^[a-z_]+-\d+$/', $open) === 1) ? $open : '';

		// Quotes waiting for prices: adjusted here before deciding, with the pricing pages' own data.
		if (isset($this->groups[ConfigboxApprovals::TYPE_PRICE_RELEASE])) {

			$this->urlPricingList = $this->linkTo(ConfigboxQuotePricing::getPageLink().'&f[awaiting]=1');

			foreach ($this->groups[ConfigboxApprovals::TYPE_PRICE_RELEASE]['items'] as $item) {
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
		if (isset($this->groups[ConfigboxApprovals::TYPE_SALES_PARTNER]) || isset($this->groups[ConfigboxApprovals::TYPE_DIRECT_CUSTOMER])) {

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
	}

}
