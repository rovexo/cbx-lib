<?php

namespace Rovexo\CbxCore\Sales\Views;

use Commerce2CommissionService;
use Commerce2QuoteService;
use ConfigboxApprovals;
use ConfigboxLinePrices;
use ConfigboxQuotePricing;
use ConfigboxUpdateHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Access\Views\StaffSignInView;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;
use Rovexo\CbxCore\Sales\Quotes\QuoteListFilter;
use Rovexo\CbxCore\Sales\Quotes\QuoteListFilters;
use Rovexo\CbxCore\Sales\Views\QuotePricingView as ConfigboxViewQuotepricing;

use function array_merge;
use function date;
use function max;
use function rawurlencode;
use function sprintf;
use function strtotime;
use function substr;

/**
 * ConfigboxViewQuotepricing — the storefront pages of manual pricing (ConfigboxControllerQuotepricing):
 *
 *   default  Quotes: every quote the person may see - automatic and manual pricing - with the filters of
 *            ConfigboxQuotePricing::find() (the same the back office's Quotes list uses)
 *   quote    one quote, with everything needed to price it, and the forms to do it
 *
 * Only for people with the permission "Price quotes"; a regional sales manager sees their own sales
 * partners' quotes. Everybody else signed in is told the page is not for them.
 */
#[LegacyName('ConfigboxViewQuotepricing')]
class QuotePricingView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'quotepricing';

	/** The browser's title is the page's (KenedoView::display()). */
	public $setsDocumentTitle = true;

	public $component = 'com_configbox';
	public $controllerName = 'quotepricing';

	/** Quotes per page of the list */
	const PAGE_SIZE = 25;

	/** @var bool Whether the person may use these pages at all */
	public $allowed = false;

	/** @var array ConfigboxQuotePricing::cleanFilters() - what the list is narrowed to */
	public $filters = array();

	/** @var int How many filters are set */
	public $activeFilters = 0;

	/** @var array ConfigboxQuotePricing::getFilterChoices() */
	public $choices = array();

	/**
	 * @var QuoteListFilter[] The filters a store added to the list, by key, in the order of
	 *      their positions (QuoteListFilters::getAddedFilters()). The list's own are written out in the template.
	 */
	public $addedFilters = array();

	/** @var object[] ConfigboxQuotePricing::find() rows */
	public $rows = array();

	/** @var int */
	public $total = 0;

	/** @var int The list's page, from 1 */
	public $page = 1;

	/** @var int Quotes waiting for prices, of those the person may see */
	public $waiting = 0;

	/** @var array|null ConfigboxQuotePricing::getDetail() */
	public $detail = null;

	/** @var bool The quote waits for prices and the person may price it */
	public $mayPrice = false;

	/** @var string Why the person may see but not price it */
	public $priceBlocker = '';

	/** @var bool The person may set the store's own line prices and the discount of this quote (ConfigboxLinePrices::getStaffBlocker) */
	public $maySetPrices = false;

	/** @var string Why they may not, '' when they may */
	public $setPricesBlocker = '';

	/** @var array|null Commerce2CommissionService::getEarnings() */
	public $earnings = null;

	/** @var string Customer group (price group) of the sales partner */
	public $partnerGroup = '';

	/** @var string Suggested "valid until" (Y-m-d) */
	public $suggestedValidUntil = '';

	/** @var string */
	public $urlList = '';

	/** @var string */
	public $urlQuote = '';

	/** @var string The quote in the back office, '' for somebody without it */
	public $urlBackOffice = '';

	/** @var string The quote's PDF as the store sees it, '' where it cannot be offered */
	public $urlPdf = '';

	/** @var StaffSignInView|null Above the page while somebody of the staff works here */
	public $staffBar;

	/** @var string "Back to approvals" when the page was opened from there (ConfigboxApprovals::getBackUrl), else '' */
	public $urlBackToApprovals = '';

	function getPageTitle() {
		return ($this->detail) ? sprintf(KText::_('QUOTE_PRICING_QUOTE_TITLE', 'Quote %s'), $this->detail['quote']->quote_number) : KText::_('QUOTE_PRICING_PAGE_TITLE', 'Quotes');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		// The list's filters are searchable Tom Selects (configbox/approvals).
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/kenedo/external/tom-select-2.6.2/css/tom-select.bootstrap5.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/storefront.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/commerce2-partner.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/approvals.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/quotepricing.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/staffsignin.css';
		return $urls;
	}

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/xhrforms::initXhrForms';
		$calls[] = 'configbox/quotelineprices::init';
		return $calls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/formissues::initEach';
		$calls[] = 'configbox/approvals::initSelectsEach';
		return $calls;
	}

	function getViewCssClasses() {
		$classes = parent::getViewCssClasses();
		$classes[] = 'commerce2-partner-view';
		$classes[] = 'cb-quote-pricing-view';
		return $classes;
	}

	function prepareTemplateVars() {

		// Quotes past their validity say so in the lists, counts and filters.
		if (ConfigboxUpdateHelper::tableExists('#__cbx_quote')) {
			Commerce2QuoteService::markExpiredQuotes();
		}

		$this->allowed = ConfigboxQuotePricing::mayPrice();
		$this->staffBar = StaffSignInView::getBar(ConfigboxQuotePricing::getPageLink((KRequest::getKeyword('layout', '') === 'quote') ? KRequest::getInt('id') : 0));
		$this->urlList = KLink::getRoute(ConfigboxQuotePricing::getPageLink(), false);

		$isQuote = (KRequest::getKeyword('layout', '') === 'quote');
		$this->urlBackToApprovals = ConfigboxApprovals::getBackUrl($isQuote ? 'quotepricing_'.KRequest::getInt('id') : 'quotepricing_list');

		if (!$this->allowed) {
			return;
		}

		if (KRequest::getKeyword('layout', '') === 'quote') {
			$this->prepareQuote(KRequest::getInt('id'));
			return;
		}

		$this->filters = ConfigboxQuotePricing::cleanFilters((array) KRequest::getArray('f', array()));
		$defaults = ConfigboxQuotePricing::getFilterDefaults();
		foreach ($this->filters as $name => $value) {
			if ($value !== $defaults[$name]) {
				$this->activeFilters++;
			}
		}

		$this->page = max(1, KRequest::getInt('page', 1));
		$found = ConfigboxQuotePricing::find($this->filters, self::PAGE_SIZE, ($this->page - 1) * self::PAGE_SIZE);
		$this->rows = $found['rows'];
		$this->total = $found['total'];
		$this->choices = ConfigboxQuotePricing::getFilterChoices();
		$this->addedFilters = Cbx::get(QuoteListFilters::class)->getAddedFilters(QuoteListFilters::LIST_PRICING);

		$waiting = ConfigboxQuotePricing::find(array('awaiting' => 1), 1);
		$this->waiting = $waiting['total'];
	}

	/**
	 * @param int $quoteId
	 */
	protected function prepareQuote($quoteId) {

		$quote = ConfigboxQuotePricing::getQuoteRow($quoteId);

		if (!$quote || !ConfigboxQuotePricing::mayViewQuote($quote)) {
			return;
		}

		$this->detail = ConfigboxQuotePricing::getDetail($quoteId);
		$this->urlQuote = KLink::getRoute(ConfigboxQuotePricing::getPageLink($quoteId), false);
		$this->earnings = Commerce2CommissionService::getEarnings('quote', $quoteId);
		$this->suggestedValidUntil = date('Y-m-d', strtotime('+'.Commerce2QuoteService::getValidityDays().' days'));

		if ($quote->status === 'requested') {
			$this->priceBlocker = ConfigboxApprovals::getBlocker(ConfigboxApprovals::TYPE_PRICE_RELEASE, $quote);
			$this->mayPrice = ($this->priceBlocker === '');
		}

		// Prices of the store's own: the store's setting, an open quote, the permission (ConfigboxLinePrices).
		$this->setPricesBlocker = ConfigboxLinePrices::getStaffBlocker($quote, false);
		$this->maySetPrices = ($this->setPricesBlocker === '' && ($quote->status !== 'requested' || $this->mayPrice));

		$partner = $this->detail['partner'];
		if ($partner && (int) $partner->customer_group_id) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `title` FROM `#__cbx_groups` WHERE `id` = :id", array('id' => (int) $partner->customer_group_id));
			$this->partnerGroup = (string) $db->loadResult();
		}

		$platform = KenedoPlatform::p();
		if (ConfigboxApprovals::mayDecideStore() && $platform->getBackOfficeAccessLevel($platform->getUserId())) {
			$this->urlBackOffice = ConfigboxApprovals::getBackOfficeUrl('index.php?option=com_configbox&controller=quotes&task=edit&id='.(int) $quoteId);
		}
	}

	/**
	 * @param array $changes Filters to set (null removes one)
	 * @param int   $page
	 * @return string The list's address with the current filters changed
	 */
	public function getListUrl(array $changes = array(), $page = 1) {

		$filters = array_merge($this->filters, $changes);
		$defaults = ConfigboxQuotePricing::getFilterDefaults();
		$query = '';

		foreach ($filters as $name => $value) {
			if ($value !== null && isset($defaults[$name]) && $value !== $defaults[$name] && (string) $value !== '') {
				$query .= '&f['.$name.']='.rawurlencode((string) $value);
			}
		}

		if ($page > 1) {
			$query .= '&page='.(int) $page;
		}

		return KLink::getRoute(ConfigboxQuotePricing::getPageLink().$query, false);
	}

	/**
	 * @param string|null $time
	 * @return string In the reader's zone, '' for none
	 */
	public function when($time) {
		return ($time && substr((string) $time, 0, 4) !== '0000') ? KenedoTimeHelper::getFormatted((string) $time) : '';
	}

}
