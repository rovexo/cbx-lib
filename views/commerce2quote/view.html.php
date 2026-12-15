<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxViewCommerce2Quote — storefront quote detail. Reads the FROZEN snapshot rows (quote + lines +
 * per-line config) directly; nothing is recomputed. The quote is loaded ownership-scoped, so this view
 * doubles as an authorization check (a quote the party does not own resolves to null → thrown).
 *
 * The "Accept" action is offered only when the quote is still open (draft|sent) and not already converted.
 */
class ConfigboxViewCommerce2Quote extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'commerce2quotes';

	/** @var int */
	public $partyId;
	/** @var object the frozen quote row */
	public $quote;
	/** @var object[] frozen line rows */
	public $lines = array();
	/** @var array[] line_id => frozen config rows */
	public $configsByLine = array();
	/** @var string|null decoded billing snapshot (JSON string as stored) */
	public $billingSnapshot;
	/** @var string|null decoded shipping snapshot */
	public $shippingSnapshot;
	/** @var bool whether the current party may accept this quote */
	public $canAccept = false;
	/** @var string[] status key => localized label */
	public $statusLabels = array();

	/** @var bool whether this party may be shown the money yet (false while a request waits for its prices) */
	public $showPrices = true;
	/** @var array[] the quote's tax per frozen rate (Commerce2QuoteService::getTaxesByRate) */
	public $taxesByRate = array();
	/** @var array|null The approval this quote waits for or went through (ConfigboxCommerce2Mandate::projectApproval) */
	public $approval;

	/** @var bool whether the current person may approve or decline it */
	public $canDecideApproval = false;

	/** @var string why they may not, '' when they may */
	public $approvalBlocker = '';

	/** @var string */
	public $urlDecideApproval = '';

	/** @var array|null What the person may order alone (ConfigboxCommerce2Mandate::getExcess for this quote) */
	public $mandateExcess;

	/** @var string why the quote cannot be accepted, in a sentence for the buyer; '' when it can */
	public $acceptBlocker = '';
	/** @var array|null the party the quote is for, when somebody raised it for a customer */
	public $forCustomer = null;

	/** @var array|null What the viewer's sales company earns on this quote (Commerce2CommissionService::getEarnings); null for anybody else */
	public $partnerEarnings = null;

	/** @var bool Whether the partner can (still) say what it charges its customer */
	public $canSetCustomerPrices = false;

	/** @var bool Whether the store lets this partner change prices at all (ConfigboxLinePrices::partnerMayChangePrices) */
	public $partnerMayChangePrices = true;

	/** @var bool Whether the reader is the customer of the sales partner that raised the quote - they read the partner's prices */
	public $readerIsPartnerCustomer = false;

	public $urlSetCustomerPrices = '';
	public $urlCustomerPdf = '';
	public $urlPartnerArea = '';
	/** @var string */
	public $urlPdf;

	public $urlAccept;
	public $urlBackToList;
	/** @var string What just happened to the quote, shown once ('' for nothing) */
	public $notice = '';
	/** @var string Where "Back" leads (ConfigboxCommerce2Partner::getBackUrl) */
	public $urlBack = '';
	/** @var string What "Back" says - "Back to approvals" when the page was opened from there */
	public $labelBack = '';
	/** @var string The order this quote became, '' while it is none */
	public $urlOrder = '';

	/** @var string Where the buyer's reference and cost centre are saved on their own */
	public $urlSaveDetails = '';

	/** @var string The hidden field with the session's form token, for every form that changes the quote */
	public $tokenField = '';

	/** @var string The configbox/formissues attributes of the page's forms (ConfigboxFormIssuesHelper) */
	public $formAttributes = '';

	/** @var bool Whether a sales partner raised the quote (sales_partner_id set) - the header badge */
	public $isPartnerQuote = false;

	/** @var bool Whether the reader works for the sales partner that raised it */
	public $readerIsPartner = false;

	/** @var bool|null readerMayWorkOnQuote(), asked once */
	protected $readerMayWork = null;

	/** @var array|null The quote's buyer (Commerce2QuoteService::projectParty) - the customer block */
	public $customerParty = null;

	/** @var array|null The sales partner, as this reader may see it: name, code, contact, email, phone, manager (the RSM's name, for the partner only) */
	public $partnerInfo = null;

	/** @var array[] label => formatted time, in the reader's zone - created, changed, requested, released, declined/returned */
	public $dates = array();

	/** @var string What the store wrote back with a decline or a return ('' for none) - never the internal note */
	public $storeMessage = '';

	/** @var string The store's name, for "Message from ..." */
	public $storeName = '';

	/** @var int The quote's revision (1 as raised, one more per amendment) */
	public $revision = 1;

	/** @var array[] Commerce2QuoteService::getRevisions() - the earlier revisions, for the collapsed list */
	public $revisions = array();

	/** @var bool Whether the buyer may amend it (the store returned it for changes) */
	public $canAmend = false;

	/** @var bool Whether it can be copied into a new quote (it has lines) */
	public $canCopy = false;

	public $urlAmend = '';
	public $urlCopy = '';

	/** @var bool Whether the quote ran out (its validity date passed, no acceptance waits on it) - it can only be copied */
	public $isExpired = false;

	/** @var string The validity date, formatted for the reader ('' for none) */
	public $expiredOn = '';

	/** @var string The last day the quote can be accepted, formatted for the reader ('' for none) - the status panel */
	public $validUntil = '';

	/** @var string How long that is from today, in words ("12 days left", "Last day today"; '' when past or none) */
	public $validityLeft = '';

	/** @var string The number of the order this quote became ('' while it is none) */
	public $orderNumber = '';

	/** @var array|null The sales partner's deal on the quote (Commerce2DealService::project) - for that partner only */
	public $deal = null;

	/** @var object[] The store's active deal stages, in order (plus the deal's own stage where that was switched off) */
	public $dealStages = array();

	/** @var string[] deal status => label */
	public $dealStatusLabels = array();

	/** @var string Where the deal is changed */
	public $urlDeal = '';

	/** @var string When the deal was won or lost, for the reader ('' while open) */
	public $dealClosedOn = '';

	/** @var bool Whether the deal can be reopened (it is won or lost, and the quote did not become an order) */
	public $dealMayReopen = false;

	/** @var string The accept button's words: a sales partner records that its customer accepted */
	public $acceptLabel = '';

	/** @var bool Whether accepting here means the partner's customer said yes (the hint under the button) */
	public $acceptForCustomer = false;

	/**
	 * The script that sends the page's forms without leaving the page, and the field checks before
	 * sending (configbox/formissues), bound once per document - a page put in place by the script
	 * itself keeps working.
	 */
	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/commerce2quotepage::initQuotePage';
		return $calls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/formissues::initEach';
		return $calls;
	}

	/**
	 * The attributes of one "Your unit price" field: what the page checks before sending, in the words
	 * the server would answer with (Commerce2CommissionService::getCustomerPriceProblem()).
	 *
	 * @param object $line A frozen quote line
	 * @return string Ready to print, with a leading space
	 */
	function getCustomerPriceAttributes($line) {

		// The list price, or the buy price where that is higher - the server's rule, said before sending.
		$floor = Commerce2CommissionService::getCustomerPriceFloor($line, (string) $this->quote->currency);

		$attributes = array(
			'data-number'     => '1',
			'data-min'        => number_format($floor['unit'], 4, '.', ''),
			// How the field writes its amounts, so the page's check reads "3,260.00" as the server does
			// (Commerce2CommissionService::normaliseCustomerPrice())
			'data-grouping'     => KText::_('DIGIT_GROUPING_SYMBOL', ','),
			'data-decimal-mark' => KText::_('DECIMAL_MARK', '.'),

			'data-msg-number' => KText::_('COMMERCE2_PARTNER_PRICE_INVALID', '%s is not a price.'),
			'data-msg-min'    => $floor['message'],
			'data-msg-negative' => KText::_('COMMERCE2_PARTNER_PRICE_NEGATIVE', 'A price cannot be below zero.'),
		);

		$out = '';

		foreach ($attributes as $name => $value) {
			$out .= ' '.$name.'="'.hsc($value).'"';
		}

		return $out;
	}

	/**
	 * The note under a partner's price field, '' for none: where the store gave a special price below
	 * the list price, the partner's customer still pays at least the list price - the partner keeps the
	 * difference (Martin: own prices below the list price are for approvers, not sales partners).
	 *
	 * @param object $line A frozen quote line
	 * @return string
	 */
	function getCustomerPriceNote($line) {

		if (round(Commerce2QuoteService::effectiveUnitNet($line), 4) < round((float) $line->unit_price_net, 4)) {
			return sprintf(
				KText::_('LINE_PRICES_PARTNER_FLOOR_LIST', 'Our price to you is below the list price. Your customer pays at least the list price (%s).'),
				number_format((float) $line->unit_price_net, 2, '.', '').' '.$this->quote->currency
			);
		}

		return '';
	}

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	function getPageTitle() {
		return KText::_('COMMERCE2_STORE_QUOTE_TITLE');
	}

	/** Append the styling/test hook class to the wrapper (see the note in ConfigboxViewCommerce2Exit). */
	function getViewCssClasses() {
		$classes = parent::getViewCssClasses();
		$classes[] = 'commerce2-quote-detail-view';
		return $classes;
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/commerce2-partner.css';
		return $urls;
	}

	function prepareTemplateVars() {

		if (ConfigboxCommerce2Settings::isEnabled() == false) {
			throw new Exception('The Commerce 2 subsystem is not active.');
		}
		if (KenedoPlatform::p()->isLoggedIn() == false) {
			throw new Exception(KText::_('COMMERCE2_STORE_NOT_LOGGED_IN'));
		}

		$this->partyId = (int) ConfigboxCommerce2Party::resolveOrCreateCurrentParty();

		$quoteId = KRequest::getInt('quote_id');
		$quoteModel = KenedoModel::getModel('ConfigboxModelQuote');

		// A quote past its validity reads `expired` here as in the lists.
		Commerce2QuoteService::markExpiredQuotes();

		// Ownership-scoped fetch; null when the party is neither author nor customer → not authorized.
		$this->quote = $quoteModel->getQuoteForParty($quoteId, $this->partyId);
		if (!$this->quote) {
			throw new Exception(KText::_('COMMERCE2_STORE_QUOTE_NOT_YOURS'));
		}

		$this->lines = $quoteModel->getQuoteLines($quoteId);
		$this->taxesByRate = Commerce2QuoteService::getTaxesByRate('quote', (int) $quoteId);
		$lineIds = array();
		foreach ($this->lines as $line) {
			$lineIds[] = (int) $line->id;
		}
		$this->configsByLine = $quoteModel->getQuoteLineConfigs($lineIds);

		// Frozen address snapshots are stored as JSON on the quote row (no property; read via the row).
		$this->billingSnapshot = $this->decodeSnapshot(isset($this->quote->billing_address_snapshot) ? $this->quote->billing_address_snapshot : null);
		$this->shippingSnapshot = $this->decodeSnapshot(isset($this->quote->shipping_address_snapshot) ? $this->quote->shipping_address_snapshot : null);

		$this->statusLabels = ConfigboxCommerceEnums::quoteStatus();

		// ONE answer to "can it be accepted" and "may the money be shown", the same one the PDF and the
		// storefront MCP tools give - a request waiting for its prices shows none and cannot be accepted.
		$this->showPrices = Commerce2QuoteService::pricesAreReleased($this->quote);
		$this->acceptBlocker = Commerce2QuoteService::getAcceptBlocker($this->quote);
		$this->canAccept = ($this->acceptBlocker === '' && ConfigboxCommerce2Partner::mayPlaceOrders($this->partyId));
		$this->isExpired = Commerce2QuoteService::isExpired($this->quote);
		$this->expiredOn = (Commerce2QuoteService::validUntilDate($this->quote) !== '') ? KenedoTimeHelper::getFormattedOnly(Commerce2QuoteService::validUntilDate($this->quote), 'date') : '';

		// An order above somebody's limit waits here until an approver has looked at it.
		$this->approval = ConfigboxCommerce2Mandate::projectApproval($this->quote);

		if ($this->approval && $this->approval['status'] === ConfigboxCommerce2Mandate::APPROVAL_PENDING && $this->acceptBlocker === '') {
			$this->approvalBlocker = ConfigboxCommerce2Mandate::getDecisionBlocker($this->quote, $this->partyId);
			$this->canDecideApproval = ($this->approvalBlocker === '');
			$this->canAccept = false;
			$this->urlDecideApproval = KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('quote', $quoteId, 'approval'), false);
		}
		elseif ($this->canAccept && $this->showPrices) {
			// Said before the click, so nobody is surprised by "waiting for approval".
			$this->mandateExcess = ConfigboxCommerce2Mandate::getExcess($this->partyId, (float) $this->quote->total_net);
		}

		if ((int) $this->quote->author_party_id !== (int) $this->quote->customer_party_id) {
			$this->forCustomer = Commerce2QuoteService::projectParty((int) $this->quote->customer_party_id);
		}

		$this->urlPdf = KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('quote', $quoteId, 'pdf'), false);

		// The earnings are shown to the sales company that raised the quote - nobody else.
		$partner = ConfigboxCommerce2Partner::getApprovedPartnerForParty($this->partyId);

		// Not to an employee who only sees the quote to approve it: the panel is there to set prices.
		if ($partner && $this->showPrices && (int) $this->quote->sales_partner_id === (int) $partner->id && $this->readerMayWorkOnQuote()) {
			$this->partnerEarnings = Commerce2CommissionService::getEarnings('quote', $quoteId);
			// The store's word, the partner's customer group's or its own (ConfigboxLinePrices).
			$this->partnerMayChangePrices = ConfigboxLinePrices::partnerMayChangePrices($partner);
			$this->canSetCustomerPrices = $this->partnerMayChangePrices && in_array($this->quote->status, array('draft', 'sent'), true);
			$this->urlSetCustomerPrices = KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('quote', $quoteId, 'prices'), false);
			$this->urlCustomerPdf = KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('quote', $quoteId, 'customer-pdf'), false);
		}

		if ($partner) {
			$this->urlPartnerArea = KLink::getRoute(ConfigboxCommerce2Partner::getAreaLink('quotes'), false);
		}

		$this->urlAccept = KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('quote', $quoteId, 'accept'), false);
		$this->urlSaveDetails = KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('quote', $quoteId, 'details'), false);
		$this->tokenField = ConfigboxFormTokenHelper::getHiddenField();
		// Each field is marked where it stands; no "n fields need your attention" line above forms this small.
		$this->formAttributes = ConfigboxFormIssuesHelper::getFormAttributes(array(
			'one'    => '',
			'many'   => '',
			// What configbox/commerce2quotepage says next to a field it saves.
			'saving' => KText::_('COMMERCE2_QUOTE_FIELD_SAVING', 'Saving...'),
			'saved'  => KText::_('COMMERCE2_QUOTE_FIELD_SAVED', 'Saved'),
			'failed' => KText::_('COMMERCE2_QUOTE_FIELD_NOT_SAVED', 'That could not be saved. Please check your connection and try again.'),
		));
		$this->urlBackToList = KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink('quotes'), false);

		// What just happened to the quote (a configuration was put in it), said once.
		$this->notice = (string) KSession::get('commerce2_quote_notice_'.(int) $quoteId, '');
		if ($this->notice !== '') {
			KSession::set('commerce2_quote_notice_'.(int) $quoteId, '');
		}

		$this->prepareHeaderBlock($quoteId, $partner);

		// The customer of a sales partner reads the partner's prices: what the partner charges it, else the
		// store's price - never the store's price to the partner beside it, nor the store's discount to it.
		if ($this->showPrices && ConfigboxLinePrices::viewerOf($this->quote, $this->partyId) === ConfigboxLinePrices::VIEWER_PARTNER_CUSTOMER) {
			$this->readerIsPartnerCustomer = true;
			$this->applyCustomerPrices();
		}

		// Back: where the person came from inside the partner area, otherwise the list of quotes.
		$this->urlBack = ConfigboxCommerce2Partner::getBackUrl('quote_'.(int) $quoteId, $this->urlPartnerArea ? $this->urlPartnerArea : $this->urlBackToList);
		$this->labelBack = KText::_('COMMERCE2_STORE_BACK', 'Back');

		// Opened from the approvals page (an approver of the company): back there.
		$backToApprovals = ConfigboxApprovals::getBackUrl('quote_'.(int) $quoteId);
		if ($backToApprovals !== '') {
			$this->urlBack = $backToApprovals;
			$this->labelBack = KText::_('APPROVALS_BACK_TO', 'Back to approvals');
		}

		// An order this quote became: its page, for the link next to the status.
		if (!empty($this->quote->converted_order_id)) {
			$this->urlOrder = KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('order', (int) $this->quote->converted_order_id), false);
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `order_number` FROM `#__cbx_order` WHERE `id` = :id", array('id' => (int) $this->quote->converted_order_id));
			$this->orderNumber = (string) $db->loadResult();
		}

		$this->prepareValidity();
		$this->prepareDeal($quoteId);

		// A quote a sales partner raised for one of its customers is the partner's offer to that customer: accepting it here means the
		// customer said yes and the partner places the order with the store (binding) - the deal is won
		// with it (Commerce2DealService::markWonOnConversion). Anybody else accepts their own quote.
		$forItsCustomer = ((int) $this->quote->author_party_id !== (int) $this->quote->customer_party_id) || !empty($this->quote->customer_undisclosed);
		$this->acceptForCustomer = ($this->readerIsPartner && $forItsCustomer);
		$this->acceptLabel = $this->acceptForCustomer
			? KText::_('COMMERCE2_PARTNER_ACCEPT_FOR_CUSTOMER', 'Customer accepted - place the order')
			: KText::_('COMMERCE2_STORE_ACCEPT_QUOTE');
	}

	/**
	 * Whether the reader may work on this partner quote (its prices to the customer, its deal) - the
	 * answer the saves give (ConfigboxCommerce2PartnerTeam::mayWorkOnPartnerQuote()). An employee who
	 * reads the quote only because they approve it gets a read-only page with the approval.
	 *
	 * @return bool
	 */
	protected function readerMayWorkOnQuote() {

		if ($this->readerMayWork === null) {
			$this->readerMayWork = ConfigboxCommerce2PartnerTeam::mayWorkOnPartnerQuote((int) $this->quote->id, $this->partyId);
		}

		return $this->readerMayWork;
	}

	/**
	 * The deal panel - for the sales partner that raised the quote, nobody else.
	 *
	 * @param int $quoteId
	 */
	protected function prepareDeal($quoteId) {

		$this->dealStages = array();

		if (!$this->readerIsPartner || !$this->readerMayWorkOnQuote()) {
			return;
		}

		$this->deal = Commerce2DealService::project($this->quote);

		if (!$this->deal) {
			return;
		}

		$this->dealStatusLabels = Commerce2DealService::statusLabels();

		foreach (Commerce2DealService::getStages(false) as $stage) {
			if ($stage->published === 1 || $stage->id === $this->deal['stageId']) {
				$this->dealStages[] = $stage;
			}
		}

		$this->urlDeal = KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('quote', $quoteId, 'deal'), false);

		if ($this->deal['closedAt']) {
			$this->dealClosedOn = KenedoTimeHelper::getFormattedOnly((string) $this->quote->deal_closed_at, 'date');
		}

		$this->dealMayReopen = ($this->deal['isClosed'] && empty($this->quote->converted_order_id) && $this->quote->status !== 'converted');
	}

	/**
	 * The status panel's validity: the last day, and - while the quote is open - how many days are left.
	 */
	protected function prepareValidity() {

		$validUntil = Commerce2QuoteService::validUntilDate($this->quote);

		if ($validUntil === '') {
			return;
		}

		$this->validUntil = KenedoTimeHelper::getFormattedOnly($validUntil, 'date');

		if ($this->isExpired || !in_array($this->quote->status, array('draft', 'sent'), true)) {
			return;
		}

		$today = new DateTime(KenedoTimeHelper::getFormatted('NOW', 'Y-m-d'));
		$days = (int) $today->diff(new DateTime($validUntil))->format('%r%a');

		if ($days === 0) {
			$this->validityLeft = KText::_('COMMERCE2_QUOTE_VALID_LAST_DAY', 'Last day today');
		}
		elseif ($days === 1) {
			$this->validityLeft = KText::_('COMMERCE2_QUOTE_VALID_ONE_DAY_LEFT', '1 day left');
		}
		elseif ($days > 1) {
			$this->validityLeft = sprintf(KText::_('COMMERCE2_QUOTE_VALID_DAYS_LEFT', '%s days left'), $days);
		}
	}

	/**
	 * The header's facts: who the quote is between, its dates, the store's message, the revisions and
	 * what the buyer can do next (amend, copy). Only what this reader may see: a direct customer reads
	 * their own details; the sales partner that raised it reads its customer and itself with its
	 * regional sales manager; the partner's customer reads the partner's name and contact. The
	 * store's internal note is on the row and is NEVER read here.
	 *
	 * @param int         $quoteId
	 * @param object|null $readerPartner The reader's approved sales partner company, if any
	 */
	protected function prepareHeaderBlock($quoteId, $readerPartner) {

		$quote = $this->quote;

		$this->isPartnerQuote = !empty($quote->sales_partner_id);
		$this->readerIsPartner = ($readerPartner && $this->isPartnerQuote && (int) $quote->sales_partner_id === (int) $readerPartner->id);

		if (empty($quote->customer_undisclosed) || !$this->isPartnerQuote || $this->readerIsPartner) {
			$this->customerParty = Commerce2QuoteService::projectParty((int) $quote->customer_party_id);
		}

		if ($this->isPartnerQuote) {
			$partner = ConfigboxCommerce2Partner::getPartner((int) $quote->sales_partner_id);
			if ($partner) {
				$this->partnerInfo = array(
					'name'    => (string) $partner->company_name,
					'code'    => $this->readerIsPartner ? (string) $partner->partner_code : '',
					'contact' => trim((string) $partner->contact_name),
					'email'   => (string) $partner->company_email,
					'phone'   => (string) $partner->company_phone,
					// The store's own person for the partner - the partner's business, not its customer's.
					'manager' => $this->readerIsPartner ? (string) $partner->manager_name : '',
				);
			}
		}

		$format = function($time) {
			if (empty($time) || substr((string) $time, 0, 4) === '0000') {
				return '';
			}
			return KenedoTimeHelper::getFormatted((string) $time);
		};

		$returnedOrDeclined = in_array($quote->status, array(Commerce2QuoteService::DECLINE_FINAL, Commerce2QuoteService::DECLINE_RETURN), true);

		$dates = array(
			'created'   => array(KText::_('COMMERCE2_QUOTE_DATE_CREATED', 'Created'), $format($quote->created_at)),
			'changed'   => array(KText::_('COMMERCE2_QUOTE_DATE_CHANGED', 'Last changed'), $format($quote->updated_at)),
			'requested' => array(KText::_('COMMERCE2_QUOTE_DATE_REQUESTED', 'Prices requested'), ($quote->pricing_mode === 'on_request') ? $format(!empty($quote->requested_at) ? $quote->requested_at : $quote->created_at) : ''),
			// The date only - who at the store released them is the store's business.
			'released'  => array(KText::_('COMMERCE2_QUOTE_DATE_RELEASED', 'Prices released'), $format($quote->released_at)),
			// The validity is not one of them: the status panel says it, with the days left (prepareValidity()).
			'declined'  => array(($quote->status === Commerce2QuoteService::DECLINE_RETURN) ? KText::_('COMMERCE2_QUOTE_DATE_RETURNED', 'Returned for changes') : KText::_('COMMERCE2_QUOTE_DATE_DECLINED', 'Declined'), ($returnedOrDeclined && !empty($quote->declined_at)) ? $format($quote->declined_at) : ''),
		);

		$this->dates = array();
		foreach ($dates as $key => $date) {
			if ($date[1] !== '') {
				$this->dates[$key] = $date;
			}
		}

		$this->storeMessage = ($returnedOrDeclined && isset($quote->store_message) && $quote->store_message !== null) ? trim((string) $quote->store_message) : '';
		$store = ConfigboxStoreHelper::getStoreRecord();
		$this->storeName = ($store && !empty($store->shopname)) ? (string) $store->shopname : KText::_('COMMERCE2_QUOTE_THE_STORE', 'the store');

		$this->revision = isset($quote->revision) ? max(1, (int) $quote->revision) : 1;
		$this->revisions = ($this->revision > 1) ? Commerce2QuoteService::getRevisions((int) $quoteId) : array();

		$this->canAmend = ($quote->status === Commerce2QuoteService::DECLINE_RETURN);
		$this->canCopy = (count($this->lines) > 0);
		$this->urlAmend = KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('quote', $quoteId, 'amend'), false);
		$this->urlCopy = KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('quote', $quoteId, 'copy'), false);
	}

	/**
	 * The lines, totals and tax per rate at the partner's prices to its customer (ConfigboxLinePrices::
	 * customerLayer) - copies, the rows themselves are untouched.
	 */
	protected function applyCustomerPrices() {
		$priced = ConfigboxLinePrices::customerPricedRows($this->quote, $this->lines, $this->configsByLine);
		$this->quote = $priced['doc'];
		$this->lines = array_values($priced['lines']);
		$this->taxesByRate = $priced['taxesByRate'];
		$this->configsByLine = $priced['configsByLine'];
	}

	/**
	 * Decode a frozen JSON address snapshot to an assoc array (or null). The freeze service stores
	 * billing/shipping snapshots as JSON strings directly on the quote row.
	 *
	 * @param string|null $json
	 * @return array|null
	 */
	protected function decodeSnapshot($json) {
		if (empty($json)) {
			return null;
		}
		$decoded = json_decode($json, true);
		return is_array($decoded) ? $decoded : null;
	}

}
