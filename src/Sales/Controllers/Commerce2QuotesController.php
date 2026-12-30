<?php

namespace Rovexo\CbxCore\Sales\Controllers;

use Commerce2CommissionService;
use Commerce2DealService;
use Commerce2QuoteDocument;
use Commerce2QuoteService;
use ConfigboxApprovals;
use ConfigboxCommerce2ApprovalRequired;
use ConfigboxCommerce2CustomerArea;
use ConfigboxCommerce2Mandate;
use ConfigboxCommerce2Partner;
use ConfigboxCommerce2Party;
use ConfigboxCommerce2Settings;
use ConfigboxCommerceAlreadyOrdered;
use ConfigboxDocumentCurrency;
use ConfigboxFormTokenHelper;
use ConfigboxStorefrontCommerceHelper;
use ConfigboxXhrFormHelper;
use Exception;
use KenedoPlatform;
use KRequest;
use KSession;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\NotFoundException as KenedoNotFoundException;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Controllers\Commerce2QuotesController as ConfigboxControllerCommerce2Quotes;
use Rovexo\CbxCore\Sales\Models\QuoteModel as ConfigboxModelQuote;
use Rovexo\CbxCore\Sales\Views\Commerce2QuotesView as ConfigboxViewCommerce2Quotes;

use function array_flip;
use function array_intersect_key;
use function array_unshift;
use function array_values;
use function count;
use function implode;
use function is_array;
use function method_exists;
use function sprintf;
use function trim;

/**
 * ConfigboxControllerCommerce2Quotes — the storefront quotes area (distinct from the admin `quotes`
 * controller). A party sees the quotes it raised or that were raised for it, opens a detail, and — when the
 * quote is still open and it owns it — accepts it, which converts the quote to an order.
 *
 * Every quote id from the request is loaded ownership-scoped (getQuoteForParty), so a party can never view or
 * accept another party's quote. The convert engine is itself idempotent + double-conversion-proof; this
 * controller adds the authorization + friendly-error layer on top.
 *
 * THE WRITING TASKS ANSWER TWO WAYS. The quote page's script (assets/javascript/commerce2quotepage.js)
 * sends its forms by XHR with output_mode=view_only and gets JSON: {success, message, issues (field name
 * => message, for configbox/formissues), html (the quote page as it is now)}. Without the script the
 * same forms post the plain way and come back to the quote page with a system message. Either way the
 * form carries the session's form token (ConfigboxFormTokenHelper) and the rules are the services' -
 * the storefront MCP tools call the same ones.
 */
#[LegacyName('ConfigboxControllerCommerce2Quotes')]
class Commerce2QuotesController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'commerce2quotes';

	/**
	 * @return ConfigboxModelQuote
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelQuote');
	}

	/**
	 * @return ConfigboxViewCommerce2Quotes
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewCommerce2Quotes');
	}

	protected function getDefaultViewList() {
		return NULL;
	}

	protected function getDefaultViewForm() {
		return NULL;
	}

	function display() {
		if ($this->guard() === false) { return; }

		// The list of quotes is a tab of the person's area; this address keeps working.
		$this->setRedirect($this->getListUrl());
		$this->redirect();
	}

	/**
	 * Quote detail.
	 */
	function showQuote() {
		if ($this->guard() === false) { return; }
		KenedoView::getView('ConfigboxViewCommerce2Quote')->display();
	}

	/**
	 * Shared gate: mode on + logged in. Returns the current party id, or false after redirecting to the cart
	 * (or, for the page's script, after answering that the person is no longer signed in).
	 *
	 * @return int|false
	 */
	protected function guard() {

		if (ConfigboxCommerce2Settings::isEnabled() == false || KenedoPlatform::p()->isLoggedIn() == false) {

			if ($this->isXhr()) {
				$this->answer(false, KText::_('COMMERCE2_STORE_NOT_LOGGED_IN'));
				return false;
			}

			// Signed out meanwhile: the sign-in, and the quote after it
			$this->setRedirect((ConfigboxCommerce2Settings::isEnabled() && KRequest::getInt('quote_id'))
				? ConfigboxCommerce2Partner::getLoginUrl(ConfigboxCommerce2CustomerArea::getAreaLink('quotes', array('quote_id' => KRequest::getInt('quote_id'))))
				: KLink::getRoute('index.php?option=com_configbox&view=cart', false));
			$this->redirect();
			return false;
		}

		return (int) ConfigboxCommerce2Party::getCurrentPartyId();
	}

	/**
	 * The gate of the tasks that change a quote: guard() plus the form token.
	 *
	 * @return int|false the acting party id, or false once the refusal is answered
	 */
	protected function guardWrite() {

		$partyId = $this->guard();

		if ($partyId === false) {
			return false;
		}

		if (ConfigboxFormTokenHelper::requestHasValidToken() == false) {
			$this->refuse(KRequest::getInt('quote_id'), ConfigboxFormTokenHelper::getRefusalMessage());
			return false;
		}

		return $partyId;
	}

	/**
	 * Accept a quote → convert it to an order. Loads the quote scoped to the current party (rejecting quotes
	 * it does not own), then delegates to the convert engine. The engine throws on an already-converted or
	 * otherwise invalid quote; that is surfaced as a friendly message, never a 500.
	 *
	 * The buyer's reference and cost centre come along with the form and are checked first, by the same
	 * rules as saving them on their own (saveQuoteDetails).
	 */
	function acceptQuote() {

		$partyId = $this->guardWrite();
		if ($partyId === false) { return; }

		$quoteId = KRequest::getInt('quote_id');

		$quoteModel = $this->getDefaultModel();
		$quote = $quoteModel->getQuoteForParty($quoteId, $partyId);

		// Ownership + existence guard (getQuoteForParty returns null when the party is neither author nor customer).
		if (!$quote) {
			$this->refuseNotYours();
			return;
		}

		// Already converted (or the engine's other guards) → friendly message, back to the detail.
		if ($quote->status === 'converted' || !empty($quote->converted_order_id)) {
			$this->done($quoteId, KText::_('COMMERCE2_STORE_QUOTE_ALREADY_ACCEPTED'));
			return;
		}

		// The service owns the rules a quote is accepted by - prices released, not expired, the
		// company allowed to order - so this page, the PDF and an assistant all get the same answer.
		// Accepting leads into the quote's checkout ("Accept and check out"): addresses and payment there, and the
		// quote stays open until the order is placed. Only a quote above the person's order limit is accepted here -
		// it waits for an approval (ConfigboxCommerce2ApprovalRequired) and its checkout follows that.
		try {
			Commerce2QuoteService::setBuyerDetails($quoteId, $partyId, $this->getDetail('customer_reference'), $this->getDetail('cost_center'));

			$approved = ((string) $quote->approval_status === ConfigboxCommerce2Mandate::APPROVAL_APPROVED);
			$blocker = Commerce2QuoteService::getAcceptBlocker($quote);
			$excess = ($approved || $blocker !== '') ? null : ConfigboxCommerce2Mandate::getExcess($partyId, ConfigboxDocumentCurrency::toBase($quote->total_net, $quote), true);

			if (!$excess && !ConfigboxCommerce2Settings::hostOwnsCheckout()) {
				if ($blocker !== '') {
					throw new KenedoValidationException($blocker);
				}
				$this->leadTo(KLink::getRoute(Commerce2QuoteService::checkoutLink($quoteId), false));
				return;
			}

			$orderId = Commerce2QuoteService::accept($quoteId, $partyId);
		}
		catch (ConfigboxCommerceAlreadyOrdered $e) {
			// Asked for twice (two windows, a repeated click): it is accepted
			$this->done($quoteId, KText::_('COMMERCE2_STORE_QUOTE_ACCEPTED'));
			return;
		}
		catch (ConfigboxCommerce2ApprovalRequired $e) {
			// Not a refusal: the order is parked and the approvers know.
			$this->done($quoteId, $e->getMessage());
			return;
		}
		catch (KenedoValidationException $e) {
			$this->refuse($quoteId, $e->getMessage(), $e->getMessagesByField());
			return;
		}
		catch (Exception $e) {
			KLog::log('Commerce 2 quote accept/convert failed: '.$e->getMessage(), 'error');
			$this->refuse($quoteId, KText::_('COMMERCE2_STORE_ACCEPT_FAILED'));
			return;
		}

		KLog::log('Commerce 2 quote '.$quoteId.' accepted by party '.$partyId.' -> order '.$orderId.'.', 'debug');
		$this->done($quoteId, KText::_('COMMERCE2_STORE_QUOTE_ACCEPTED'));
	}

	/**
	 * The buyer's order reference and cost centre, saved on their own (the quote page saves each field
	 * as it is changed). Only what the request carries changes; an empty value takes it off.
	 */
	function saveQuoteDetails() {

		$partyId = $this->guardWrite();
		if ($partyId === false) { return; }

		$quoteId = KRequest::getInt('quote_id');

		try {
			Commerce2QuoteService::setBuyerDetails($quoteId, $partyId, $this->getDetail('customer_reference'), $this->getDetail('cost_center'));
		}
		catch (KenedoNotFoundException $e) {
			$this->refuseNotYours();
			return;
		}
		catch (KenedoValidationException $e) {
			$this->refuse($quoteId, $e->getMessage(), $e->getMessagesByField());
			return;
		}

		$this->done($quoteId, KText::_('COMMERCE2_QUOTE_DETAILS_SAVED', 'Saved.'));
	}

	/** The customer dialog's fields => what the services call them in a refusal. */
	const CUSTOMER_FIELD_MAP = array('display_name' => 'customer_display_name', 'email' => 'customer_email', 'phone' => 'customer_phone', 'tax_id' => 'customer_tax_id');

	/**
	 * A sales partner's quote: the customer's details, or another customer (the dialog behind "Edit"
	 * on the customer block - Commerce2QuoteService::setCustomer()).
	 */
	function setQuoteCustomer() {

		$partyId = $this->guardWrite();
		if ($partyId === false) { return; }

		$quoteId = KRequest::getInt('quote_id');
		$choice = KRequest::getString('customer_id', '');
		$choice = ($choice === 'new') ? 'new' : (int) $choice;

		// The store's customer fields decide which of them the dialog shows: one it does not show is left alone.
		$modes = ConfigboxStorefrontCommerceHelper::getAccountFieldModes();
		$details = array('display_name' => KRequest::getString('customer_display_name', ''));

		if (KRequest::getVar('customer_kind', null) !== null) {
			$details['kind'] = KRequest::getKeyword('customer_kind', 'person');
		}

		foreach (array('email', 'phone', 'tax_id') as $field) {
			if ($modes[$field] !== 'hidden') {
				$details[$field] = KRequest::getString('customer_'.$field, '');
			}
		}

		if ($choice !== 0) {
			$issues = ConfigboxStorefrontCommerceHelper::getAccountFieldIssues(array_intersect_key($details, array_flip(array('email', 'phone', 'tax_id'))), array_intersect_key($modes, array_flip(array('email', 'phone', 'tax_id'))));
			if (trim($details['display_name']) === '') {
				array_unshift($issues, array('field' => 'display_name', 'label' => 'Name', 'message' => KText::_('COMMERCE2_PARTNER_CUSTOMER_NAME_NEEDED', 'A customer needs a name.')));
			}
			if ($issues) {
				$e = new KenedoValidationException(KText::_('COMMERCE2_PARTNER_CUSTOMER_INCOMPLETE', 'Some details of the customer are missing.'), array_values($issues));
				$this->refuse($quoteId, $e->getMessage(), ConfigboxXhrFormHelper::getIssues($e, self::CUSTOMER_FIELD_MAP));
				return;
			}
		}

		try {
			$result = Commerce2QuoteService::setCustomer($quoteId, $partyId, $choice, $details);
		}
		catch (KenedoNotFoundException $e) {
			$this->refuseNotYours();
			return;
		}
		catch (KenedoValidationException $e) {
			$this->refuse($quoteId, $e->getMessage(), ConfigboxXhrFormHelper::getIssues($e, self::CUSTOMER_FIELD_MAP));
			return;
		}

		if ($result->retaxed) {
			$this->done($quoteId, KText::_('COMMERCE2_QUOTE_CUSTOMER_SAVED_RETAXED', 'The customer of the quote is saved. The VAT and the totals are recalculated for this customer - the net prices are the same.'));
			return;
		}

		$this->done($quoteId, KText::_('COMMERCE2_QUOTE_CUSTOMER_SAVED', 'The customer of the quote is saved.'));
	}

	/**
	 * The quote as a PDF. Rendered from the frozen rows on every request rather than stored: a quote
	 * waiting for its prices and the same quote after the release are different documents, and a file
	 * on disk would be the wrong one half the time.
	 */
	function downloadPdf() {

		$partyId = $this->guard();
		if ($partyId === false) { return; }

		$quoteId = KRequest::getInt('quote_id');

		if (!$this->getDefaultModel()->getQuoteForParty($quoteId, $partyId)) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_QUOTE_NOT_YOURS'), 'error');
			$this->setRedirect($this->getListUrl());
			$this->redirect();
			return;
		}

		if (!\Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Customer\Permissions\CustomerGroupPermissions::class)->mayDownloadQuotations()) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_QUOTE_PDF_NOT_FOR_GROUP', 'Your account cannot download quotes as a PDF. Please contact us.'), 'error');
			$this->setRedirect(KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('quote', $quoteId), false));
			$this->redirect();
			return;
		}

		Commerce2QuoteDocument::send($quoteId, true);
	}

	/**
	 * Amend a quote the store returned for changes: its lines go into a new cart that remembers the
	 * quote, and asking for a quote from that cart sends THIS quote again - same number, next revision
	 * (Commerce2QuoteService::copyToCart(), amendFromCart()).
	 */
	function amendQuote() {
		$this->putIntoCart(true);
	}

	/**
	 * Copy any quote the person can see into a new cart; asking for a quote from it raises a new one.
	 */
	function copyQuote() {
		$this->putIntoCart(false);
	}

	/**
	 * @param bool $amend
	 */
	protected function putIntoCart($amend) {

		$partyId = $this->guardWrite();
		if ($partyId === false) { return; }

		$quoteId = KRequest::getInt('quote_id');

		if (!$this->getDefaultModel()->getQuoteForParty($quoteId, $partyId)) {
			$this->refuseNotYours();
			return;
		}

		try {
			$report = Commerce2QuoteService::copyToCart($quoteId, $partyId, $amend);
		}
		catch (KenedoNotFoundException $e) {
			$this->refuseNotYours();
			return;
		}
		catch (KenedoValidationException $e) {
			$this->refuse($quoteId, $e->getMessage());
			return;
		}
		catch (Exception $e) {
			KLog::log('Putting quote '.$quoteId.' into a cart failed: '.$e->getMessage(), 'error');
			$this->refuse($quoteId, KText::_('COMMERCE2_QUOTE_COPY_FAILED', 'The quote could not be put into a cart. Please try again.'));
			return;
		}

		$messages = array();

		if ($report['linesCopied'] > 0) {
			$messages[] = $amend
				? sprintf(KText::_('COMMERCE2_QUOTE_AMENDING', 'Quote %s is in your cart. Change what you need, then request the quote again. It keeps its number.'), $report['quoteNumber'])
				: sprintf(KText::_('COMMERCE2_QUOTE_COPIED', 'Quote %s is copied into your cart. Requesting a quote from there creates a new one.'), $report['quoteNumber']);
		}

		$missing = array();
		foreach ($report['lines'] as $line) {
			if (!empty($line['problem'])) {
				$missing[] = $line['title'].' ('.$line['problem'].')';
			}
		}

		// The count says something only when an item did not make it.
		if ($missing) {
			$messages[] = sprintf(KText::_('COMMERCE2_QUOTE_COPIED_COUNT', '%s of %s items were copied.'), $report['linesCopied'], count($report['lines']));
			$messages[] = KText::_('COMMERCE2_QUOTE_COPY_MISSING', 'Not copied').': '.implode('; ', $missing);
		}

		// A host that keeps the cart itself (Magento) gets the copy into its own cart, and the customer goes
		// there: ConfigBox's cart page plays no part on such a platform. Not for amending, whose cart has to
		// stay ConfigBox's to remember the quote it amends - and not for a customer whose prices come with a
		// quote: the host's cart cannot be ordered for them, so the copy stays in ConfigBox's cart, where they
		// ask for the new quote (as after amending).
		$platform = KenedoPlatform::p();
		$target = KLink::getRoute('index.php?option=com_configbox&view=cart', false);
		$pricesOnRequest = (Commerce2QuoteService::resolvePricingMode((int) $partyId, 0) !== 'auto');

		if (!$amend && !$pricesOnRequest && $report['linesCopied'] > 0 && $platform->hostOwnsCart() && method_exists($platform, 'fillHostCart') && method_exists($platform, 'getHostCartUrl')) {
			try {
				if ($platform->fillHostCart((int) $report['cartId']) && (string) $platform->getHostCartUrl() !== '') {
					$target = (string) $platform->getHostCartUrl();
				}
			}
			catch (KenedoValidationException $e) {
				// The host's cart takes finished configurations only, and the copy left out what is no longer sold: a
				// line asks again (a required question now unanswered). The customer answers it in the configurator,
				// whose add-to-cart is the host's (getConfiguratorPageUrl(): Magento's product page).
				$open = $this->firstCopiedPosition($report);
				if (!$open) {
					$this->refuse($quoteId, $e->getMessage());
					return;
				}
				KenedoModel::getModel('ConfigboxModelCartposition')->setId((int) $open->id);
				KenedoModel::getModel('ConfigboxModelCartposition')->editPosition((int) $open->id, array('finished' => 0));
				// In place of "copied into your cart" (the first message: at least one line was copied)
				$messages[0] = sprintf(KText::_('COMMERCE2_QUOTE_COPIED_FINISH', 'Quote %s is copied. Please finish the configuration, then add it to your cart.'), $report['quoteNumber']).' '.$e->getMessage();
				$target = (string) $platform->getConfiguratorPageUrl((int) $open->prod_id);
			}
			catch (Exception $e) {
				KLog::log('Putting the copy of quote '.$quoteId.' into the host cart failed: '.$e->getMessage(), 'error');
				$this->refuse($quoteId, KText::_('COMMERCE2_QUOTE_COPY_FAILED', 'The quote could not be put into a cart. Please try again.'));
				return;
			}
		}

		$platform->sendSystemMessage(implode(' ', $messages), $missing ? 'warning' : 'notice');
		$this->setRedirect($target);
		$this->redirect();
	}

	/**
	 * The first line putIntoCart() copied, as a position: id, prod_id.
	 *
	 * @param array $report Commerce2QuoteService::copyToCart()'s
	 * @return object|null
	 */
	protected function firstCopiedPosition(array $report) {
		foreach ($report['lines'] as $line) {
			if (!empty($line['cartPositionId'])) {
				$db = KenedoPlatform::getDb();
				$db->setPreparedQuery("SELECT `id`, `prod_id` FROM `#__cbx_cart_positions` WHERE `id` = :id", array('id' => (int) $line['cartPositionId']));
				$position = $db->loadObject();
				if ($position) {
					return $position;
				}
			}
		}
		return null;
	}

	/**
	 * A sales partner says what it charges its customer, line by line (or takes a price off again by
	 * leaving the field empty). Changes nothing about the store's prices. The page's script sends one
	 * line at a time, as its field is changed; the plain form sends them all.
	 */
	function setCustomerPrices() {

		$partyId = $this->guardWrite();
		if ($partyId === false) { return; }

		$quoteId = KRequest::getInt('quote_id');
		$prices = KRequest::getArray('customer_unit_price', array());

		try {
			Commerce2CommissionService::setCustomerPrices($quoteId, $partyId, is_array($prices) ? $prices : array());
		}
		catch (KenedoNotFoundException $e) {
			$this->refuseNotYours();
			return;
		}
		catch (KenedoValidationException $e) {
			$this->refuse($quoteId, $e->getMessage(), $e->getMessagesByField());
			return;
		}

		$this->done($quoteId, KText::_('COMMERCE2_PARTNER_PRICES_SAVED', 'Your prices were saved.'));
	}

	/**
	 * The sales partner tracks the sale of its quote to its customer (Commerce2DealService): moves the
	 * deal to a stage (deal_stage = a stage id, sent by the stage's button), marks it won or lost, or
	 * reopens it (deal_action = won | lost | reopen, lost with deal_lost_reason), and sets the expected
	 * close date (deal_expected_close_date, '' takes it off). Only the partner that raised the quote.
	 */
	function setDeal() {

		$partyId = $this->guardWrite();
		if ($partyId === false) { return; }

		$quoteId = KRequest::getInt('quote_id');
		$changes = array();
		$message = KText::_('DEAL_SAVED', 'Saved.');

		$stageId = KRequest::getInt('deal_stage', 0);
		if ($stageId) {
			$changes['stageId'] = $stageId;
			$stage = Commerce2DealService::getStage($stageId);
			$message = $stage ? sprintf(KText::_('DEAL_MOVED_TO', 'The deal is now at %s.'), $stage->title) : $message;
		}

		$action = KRequest::getKeyword('deal_action', '');
		if ($action === 'won') {
			$changes['status'] = Commerce2DealService::STATUS_WON;
			$message = KText::_('DEAL_MARKED_WON', 'The deal is marked as won.');
		}
		elseif ($action === 'lost') {
			$changes['status'] = Commerce2DealService::STATUS_LOST;
			$changes['lostReason'] = KRequest::getString('deal_lost_reason', '');
			$message = KText::_('DEAL_MARKED_LOST', 'The deal is marked as lost.');
		}
		elseif ($action === 'reopen') {
			$changes['status'] = Commerce2DealService::STATUS_OPEN;
			$message = KText::_('DEAL_REOPENED', 'The deal is open again.');
		}

		$closeDate = KRequest::getString('deal_expected_close_date', null);
		if ($closeDate !== null) {
			$changes['expectedCloseDate'] = (string) $closeDate;
			if (!$stageId && $action === '') {
				$message = KText::_('DEAL_CLOSE_DATE_SAVED', 'The expected close date is saved.');
			}
		}

		try {
			Commerce2DealService::updateForParty($quoteId, $partyId, $changes);
		}
		catch (KenedoNotFoundException $e) {
			$this->refuseNotYours();
			return;
		}
		catch (KenedoValidationException $e) {
			$this->refuse($quoteId, $e->getMessage(), $e->getMessagesByField());
			return;
		}

		$this->done($quoteId, $message);
	}

	/**
	 * Approve or decline an order that waits for an approval. Who may is the mandate's call
	 * (ConfigboxCommerce2Mandate::getDecisionBlocker) - approving turns the quote into the order.
	 */
	function decideApproval() {

		$partyId = $this->guardWrite();
		if ($partyId === false) { return; }

		$quoteId = KRequest::getInt('quote_id');
		$approve = (KRequest::getKeyword('decision', '') === 'approve');

		try {
			if (!ConfigboxApprovals::getRow(ConfigboxApprovals::TYPE_COMPANY_ORDER, $quoteId)) {
				throw new KenedoNotFoundException('Quote '.$quoteId.' not found.');
			}
			// The one approvals model decides (first decision wins); the quote page is a shortcut to it.
			$result = ConfigboxApprovals::decide(ConfigboxApprovals::TYPE_COMPANY_ORDER, $quoteId, $approve, KRequest::getString('decision_note', ''));
			if ($approve && empty($result['orderId'])) {
				// Its requester pays first: approved, and checked out and paid like any quote (Mandate::decide())
				$this->done($quoteId, KText::_('COMMERCE2_APPROVAL_APPROVED_CHECKOUT', 'Approved. The quote can now be checked out and paid - the order is placed with the payment.'));
				return;
			}
			$this->done($quoteId, $approve
				? KText::_('COMMERCE2_APPROVAL_APPROVED', 'Approved - the order is placed.')
				: KText::_('COMMERCE2_APPROVAL_DECLINED', 'Declined. The quote stays as it is; nothing was ordered.'));
		}
		catch (ConfigboxCommerce2ApprovalRequired $e) {
			// Approved here; an AI agent placed it, and the store looks at those before it accepts them.
			$this->done($quoteId, KText::_('COMMERCE2_APPROVAL_APPROVED_STORE_NEXT', 'Approved. An AI agent placed this order, so it now waits for our approval - we will write to you as soon as it is decided.'));
		}
		catch (KenedoNotFoundException $e) {
			$this->refuseNotYours();
		}
		catch (KenedoValidationException $e) {
			$this->refuse($quoteId, $e->getMessage(), $e->getMessagesByField());
		}
		catch (Exception $e) {
			KLog::log('Deciding the approval of quote '.$quoteId.' failed: '.$e->getMessage(), 'error');
			$this->refuse($quoteId, KText::_('COMMERCE2_STORE_ACCEPT_FAILED'));
		}
	}

	/**
	 * @param string $name customer_reference | cost_center
	 * @return string|null What the request says for the field; null when it does not carry it (left as it is).
	 */
	protected function getDetail($name) {
		$value = KRequest::getString($name, null);
		return ($value === null) ? null : (string) $value;
	}

	/**
	 * @return bool Whether the request came from the page's script, which wants JSON back.
	 */
	protected function isXhr() {
		return (KenedoPlatform::p()->getOutputMode() === 'view_only');
	}

	/**
	 * It worked: the script gets the page as it is now (with the sentence as its notice), the plain
	 * form goes back to the quote with the sentence as a message.
	 *
	 * @param int    $quoteId
	 * @param string $message
	 */
	protected function done($quoteId, $message) {

		if ($this->isXhr()) {
			$this->answer(true, $message, array(), $quoteId);
			return;
		}

		KenedoPlatform::p()->sendSystemMessage($message, 'notice');
		$this->redirectToQuote($quoteId);
	}

	/**
	 * It was refused: the script gets the sentence and the fields it is about, the plain form goes
	 * back to the quote with the sentence.
	 *
	 * @param int      $quoteId
	 * @param string   $message
	 * @param string[] $issues field name => message
	 */
	protected function refuse($quoteId, $message, array $issues = array()) {

		if ($this->isXhr()) {
			$this->answer(false, $message, $issues);
			return;
		}

		KenedoPlatform::p()->sendSystemMessage($message, 'error');
		$this->redirectToQuote($quoteId);
	}

	/** The quote is not there, or not the person's to see. */
	protected function refuseNotYours() {

		if ($this->isXhr()) {
			$this->answer(false, KText::_('COMMERCE2_STORE_QUOTE_NOT_YOURS'));
			return;
		}

		KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_STORE_QUOTE_NOT_YOURS'), 'error');
		$this->setRedirect($this->getListUrl());
		$this->redirect();
	}

	/**
	 * The script's answer.
	 *
	 * @param bool     $success
	 * @param string   $message
	 * @param string[] $issues  field name => message (configbox/formissues marks them)
	 * @param int      $quoteId when it worked: the quote whose page goes along as `html`
	 */
	protected function answer($success, $message, array $issues = array(), $quoteId = 0) {

		// The shape configbox/server reads (ConfigboxJsonResponse's): the outcome, the sentences, and
		// what the page needs under `data`.
		$data = array(
			'success'  => (bool) $success,
			'errors'   => $success ? array() : array((string) $message),
			'messages' => $success ? array((string) $message) : array(),
			'data'     => array('issues' => (object) $issues),
		);

		if ($success && $quoteId) {
			// The page as it is now. Its notice is the sentence - said where the page says what happened.
			KSession::set('commerce2_quote_notice_'.(int) $quoteId, (string) $message);
			$view = KenedoView::getView('ConfigboxViewCommerce2Quote');
			$view->prepareTemplateVars();
			$data['data']['html'] = $view->getViewOutput('default');
		}

		$this->sendJsonResponse($data);
	}

	/**
	 * On to another page (the quote's checkout): the script is told where (`data.redirectUrl`, configbox/
	 * commerce2quotepage goes there), the plain form is redirected.
	 *
	 * @param string $url routed
	 */
	protected function leadTo($url) {

		if ($this->isXhr()) {
			$this->sendJsonResponse(array(
				'success'  => true,
				'errors'   => array(),
				'messages' => array(),
				'data'     => array('issues' => (object) array(), 'redirectUrl' => $url),
			));
			return;
		}

		$this->setRedirect($url);
		$this->redirect();
	}

	protected function redirectToQuote($quoteId) {
		$this->setRedirect(KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('quote', $quoteId), false));
		$this->redirect();
	}

	/**
	 * @return string The list of quotes: the partner area's for somebody of a sales partner, the
	 *                storefront's quotes page for everybody else.
	 */
	protected function getListUrl() {

		if (ConfigboxCommerce2Partner::isCurrentUserInArea()) {
			return KLink::getRoute(ConfigboxCommerce2Partner::getAreaLink('quotes'), false);
		}

		return KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink('quotes'), false);
	}

}
