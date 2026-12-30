<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Pricing\QuotePricing\PricerNames;
use Rovexo\CbxCore\Pricing\QuotePricing\QuoteInternalNotes;
use Rovexo\CbxCore\Pricing\QuotePricing\QuotePriceChanges;
use Rovexo\CbxCore\Pricing\QuotePricing\QuotePricerAccounts;
use Rovexo\CbxCore\Pricing\QuotePricing\QuotePricerSettings;
use Rovexo\CbxCore\Pricing\QuotePricing\QuotePricingDetails;
use Rovexo\CbxCore\Pricing\QuotePricing\QuotePricingLinks;
use Rovexo\CbxCore\Pricing\QuotePricing\QuotePricingMails;
use Rovexo\CbxCore\Pricing\QuotePricing\QuotePricingNotifications;
use Rovexo\CbxCore\Pricing\QuotePricing\QuotePricingPermissions;
use Rovexo\CbxCore\Pricing\QuotePricing\QuotePricingRecipients;
use Rovexo\CbxCore\Sales\Quotes\QuoteList;
use Rovexo\CbxCore\Sales\Quotes\QuoteListFilters;

/**
 * ConfigboxQuotePricing - the name from before the namespaces: manual pricing (3.8.190) - who prices quotes that
 * wait for prices, telling them, the storefront pages "Quotes" and the pricing of one quote, and the one query both
 * quote lists (storefront and back office) filter with. Every method forwards to a service; new code asks for that.
 *
 * Rovexo\CbxCore\Pricing\QuotePricing:
 *   QuotePricerSettings        who is told: the setting "Who prices requested quotes" and the accounts the store
 *                              named (getMode(), getModeChoices(), getAccountIds())
 *   QuotePricerAccounts        names those accounts, the website group follows (set())
 *   QuotePricingPermissions    who may price: the permission "Price quotes", a regional sales manager's own
 *                              partners (mayPrice(), mayPriceQuote(), mayViewQuote(), getPermittedAccounts() ...)
 *   QuotePricingRecipients     the people told about a quote: who prices it, who asked for it (getPricers(),
 *                              getManagerUserId(), getBuyer())
 *   QuotePricingMails          writes the mails about a quote (composeRequest(), composeRelease(), composeDecline())
 *   QuotePricingNotifications  sends them (notifyRequested(), notifyBuyerOfRelease(), notifyBuyerOfDecline())
 *   QuotePricingLinks          where the pricing pages are (getPageLink(), getStorefrontUrl())
 *   QuotePricingDetails        a quote as the people who price it see it (getQuoteRow(), getDetail())
 *   QuoteInternalNotes         the internal note of a quote (set())
 *   QuotePriceChanges          saving and releasing prices, the one way every page does it (save(), release(),
 *                              readPostedUnitPrices())
 *   PricerNames                what the people who worked on the prices are called (getAccountName(),
 *                              getReleaserName())
 * Rovexo\CbxCore\Sales\Quotes:
 *   QuoteListFilters           the filters of the quote lists (getDefaults(), clean(), getChoices(), getListLink())
 *   QuoteList                  the quotes that match them (find(), getListCondition())
 *
 * WHO MAY PRICE - the permission "Price quotes" (configbox.price_quotes, CAPABILITY). A regional
 * sales manager (RSM) who holds it prices only their own sales partners' quotes
 * (ConfigboxCommerce2ManagerScope); everybody else who holds it prices all. Super Users always may.
 *
 * WHO IS TOLD - the setting "Who prices requested quotes" (quote_pricers_mode):
 *   manager   the quote's sales partner's RSM, when they have an account that may price; else, and for
 *             quotes without a partner, the chosen accounts
 *   accounts  the chosen accounts (quote_pricers), always
 * The permission decides who may price; the setting decides who is told. A release goes through the
 * approvals model (ConfigboxApprovals::decide(TYPE_PRICE_RELEASE)) - first decision wins - and that
 * through the same release service the back office and the API use (Commerce2QuoteService::release()).
 *
 * THE INTERNAL NOTE (internal_note) is for the store's people only: it is on the back-office quote and
 * on the pricing page, never in Commerce2QuoteService::projectQuote() - which every customer- and
 * partner-facing surface reads - nor on an order, a PDF, a mail to the buyer or a webhook.
 *
 * What callers always passed (ids as text, NULL or FALSE for a quote that is not there) is cast here.
 *
 * @see docs/technical/com_configbox_quote_pricing.md
 * @see docs/internal/modernization/old-and-new-names.md
 */
class ConfigboxQuotePricing {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	/** The component permission (configbox.price_quotes) */
	const CAPABILITY = QuotePricingPermissions::CAPABILITY;

	/** Commerce setting: manager | accounts */
	const SETTING_MODE = QuotePricerSettings::SETTING_MODE;

	/** Commerce setting: JSON list of platform user ids */
	const SETTING_ACCOUNTS = QuotePricerSettings::SETTING_ACCOUNTS;

	const MODE_MANAGER = QuotePricerSettings::MODE_MANAGER;
	const MODE_ACCOUNTS = QuotePricerSettings::MODE_ACCOUNTS;

	/** The mails about a quote: to the people who price it, and to the person who asked */
	const MAIL_REQUESTED = QuotePricingMails::MAIL_REQUESTED;
	const MAIL_RELEASED  = QuotePricingMails::MAIL_RELEASED;
	const MAIL_DECLINED  = QuotePricingMails::MAIL_DECLINED;
	const MAIL_RETURNED  = QuotePricingMails::MAIL_RETURNED;

	/**
	 * Why a line's stored reason for its price is not worth showing: the places it was set from, which
	 * the page says otherwise ("Own price · who"). Any other reason (an assistant's, an import's) is shown.
	 */
	const SILENT_PRICE_REASONS = QuotePriceChanges::SILENT_PRICE_REASONS;

	/** The tables the lists' filters read */
	const FROM = QuoteList::FROM;

	/**
	 * @var array[] What was sent in this request through this class's notify...(): to, subject, html, text, sent - for
	 *              test automation, which empties and reads it. The service keeps its own record
	 *              (QuotePricingNotifications::getDispatched()); each notify...() here adds what it sent.
	 */
	public static $dispatched = array();

	// ================================================================================================
	// Settings
	// ================================================================================================

	/**
	 * @return string manager | accounts
	 * @see QuotePricerSettings::getMode()
	 */
	public static function getMode() {
		return Cbx::get(QuotePricerSettings::class)->getMode();
	}

	/**
	 * @return string[] mode => label
	 * @see QuotePricerSettings::getModeChoices()
	 */
	public static function getModeChoices() {
		return Cbx::get(QuotePricerSettings::class)->getModeChoices();
	}

	/**
	 * @return int[] The chosen accounts (platform user ids)
	 * @see QuotePricerSettings::getAccountIds()
	 */
	public static function getAccountIds() {
		return Cbx::get(QuotePricerSettings::class)->getAccountIds();
	}

	/**
	 * Writes the people who price quotes. Accounts added go into the website group for quote pricing,
	 * accounts taken off leave it again where the store had put them there.
	 *
	 * @param int[] $ids
	 * @see QuotePricerAccounts::set()
	 */
	public static function setAccountIds(array $ids) {
		Cbx::get(QuotePricerAccounts::class)->set($ids);
	}

	/**
	 * @return object[] The accounts that may price quotes: id, name, email - what the picker offers
	 * @see QuotePricingPermissions::getPermittedAccounts()
	 */
	public static function getPricerAccounts() {
		return Cbx::get(QuotePricingPermissions::class)->getPermittedAccounts();
	}

	// ================================================================================================
	// Who may price
	// ================================================================================================

	/**
	 * @param int|string|null $platformUserId null: the person deciding in this request
	 * @return bool Whether the account holds the permission "Price quotes"
	 * @see QuotePricingPermissions::mayPrice()
	 */
	public static function mayPrice($platformUserId = null) {
		// An id as a number or as text is asked about as it is; what is neither (TRUE, 5.0) as its text
		if ($platformUserId !== null && !is_int($platformUserId) && !is_string($platformUserId)) {
			$platformUserId = is_scalar($platformUserId) ? (string) $platformUserId : 0;
		}
		return Cbx::get(QuotePricingPermissions::class)->mayPrice($platformUserId);
	}

	/**
	 * Whether an admin user of a back office with accounts of its own (Magento) holds the permission.
	 *
	 * @param int $backOfficeUserId
	 * @return bool
	 * @see QuotePricingPermissions::backOfficeUserMayPrice()
	 */
	public static function backOfficeUserMayPrice($backOfficeUserId) {
		return Cbx::get(QuotePricingPermissions::class)->backOfficeUserMayPrice((int) $backOfficeUserId);
	}

	/**
	 * Whether the person deciding in this request may price this quote: the permission, and for a
	 * regional sales manager a quote of one of their own sales partners.
	 *
	 * @param object $quote A #__cbx_quote row
	 * @return bool
	 * @see QuotePricingPermissions::mayPriceQuote()
	 */
	public static function mayPriceQuote($quote) {
		// No quote is "not there"; anything else that is no row is a quote of no sales partner - as before
		return Cbx::get(QuotePricingPermissions::class)->mayPriceQuote(is_object($quote) ? $quote : ($quote ? new stdClass() : null));
	}

	/**
	 * Whether the person deciding in this request may open this quote on the pricing pages: the
	 * permission, and for a regional sales manager a quote of one of their own sales partners.
	 *
	 * @param object $quote
	 * @return bool
	 * @see QuotePricingPermissions::mayViewQuote()
	 */
	public static function mayViewQuote($quote) {
		return Cbx::get(QuotePricingPermissions::class)->mayViewQuote(is_object($quote) ? $quote : ($quote ? new stdClass() : null));
	}

	/**
	 * Forget what this request found out.
	 * @see QuotePricingPermissions::forget()
	 */
	public static function flushCache() {
		Cbx::get(QuotePricingPermissions::class)->forget();
	}

	// ================================================================================================
	// Telling them
	// ================================================================================================

	/**
	 * The people told about a quote that waits for prices.
	 *
	 * @param object|null $quote A #__cbx_quote row; null: the store's (the chosen accounts)
	 * @return object[] ConfigboxApprovalRecipients recipients, canDecide = may price
	 * @see QuotePricingRecipients::getPricers()
	 */
	public static function getRecipients($quote) {
		return Cbx::get(QuotePricingRecipients::class)->getPricers(is_object($quote) ? $quote : ($quote ? new stdClass() : null));
	}

	/**
	 * @param object $quote
	 * @return int The platform account of the quote's sales partner's RSM, 0 for none
	 * @see QuotePricingRecipients::getManagerUserId()
	 */
	public static function getManagerUserIdOfQuote($quote) {
		return Cbx::get(QuotePricingRecipients::class)->getManagerUserId(is_object($quote) ? $quote : new stdClass());
	}

	/**
	 * One e-mail to each person who prices a quote that now waits for prices. Quotes priced
	 * automatically are nobody's business here.
	 *
	 * @param int $quoteId
	 * @return int How many went out
	 * @see QuotePricingNotifications::notifyRequested()
	 */
	public static function notifyRequested($quoteId) {
		$known = count(Cbx::get(QuotePricingNotifications::class)->getDispatched());
		$sent = Cbx::get(QuotePricingNotifications::class)->notifyRequested((int) $quoteId);
		self::$dispatched = array_merge(self::$dispatched, array_slice(Cbx::get(QuotePricingNotifications::class)->getDispatched(), $known));
		return $sent;
	}

	/**
	 * The mail about a quote request, for one person - in the language and time zone notify() set.
	 *
	 * @param int    $quoteId
	 * @param object $recipient
	 * @return array kind, quoteId, subject, html (the whole framed mail), text (what it says, plain)
	 * @throws KenedoNotFoundException for a quote that is not there
	 * @see QuotePricingMails::composeRequest()
	 */
	public static function composeRequestMail($quoteId, $recipient) {
		return Cbx::get(QuotePricingMails::class)->composeRequest((int) $quoteId, is_object($recipient) ? $recipient : new stdClass());
	}

	/**
	 * Tells the person who asked for a quote that the store declined it or sent it back for changes -
	 * with the store's message and a button to the quote. In their language and time zone.
	 *
	 * @param int $quoteId
	 * @return bool Whether it went out
	 * @see QuotePricingNotifications::notifyBuyerOfDecline()
	 */
	public static function notifyBuyerOfDecline($quoteId) {
		$known = count(Cbx::get(QuotePricingNotifications::class)->getDispatched());
		$sent = Cbx::get(QuotePricingNotifications::class)->notifyBuyerOfDecline((int) $quoteId);
		self::$dispatched = array_merge(self::$dispatched, array_slice(Cbx::get(QuotePricingNotifications::class)->getDispatched(), $known));
		return $sent;
	}

	/**
	 * Tells the person who asked for a quote that its prices are released - the total, how long the
	 * offer stands and a button to the quote. In their language and time zone.
	 *
	 * Called once per release, by Commerce2QuoteService::release() - which every surface goes through
	 * (pricing page, Approvals page, back office, REST, MCP). Saving prices without releasing them tells
	 * nobody.
	 *
	 * @param int $quoteId
	 * @return bool Whether it went out
	 * @see QuotePricingNotifications::notifyBuyerOfRelease()
	 */
	public static function notifyBuyerOfRelease($quoteId) {
		$known = count(Cbx::get(QuotePricingNotifications::class)->getDispatched());
		$sent = Cbx::get(QuotePricingNotifications::class)->notifyBuyerOfRelease((int) $quoteId);
		self::$dispatched = array_merge(self::$dispatched, array_slice(Cbx::get(QuotePricingNotifications::class)->getDispatched(), $known));
		return $sent;
	}

	/**
	 * @param object $quote The row, released
	 * @return array kind, quoteId, subject, html, text
	 * @see QuotePricingMails::composeRelease()
	 */
	public static function composeReleaseMail($quote) {
		return Cbx::get(QuotePricingMails::class)->composeRelease(is_object($quote) ? $quote : new stdClass());
	}

	/**
	 * @param object $quote The row, declined or returned
	 * @return array kind, quoteId, subject, html, text
	 * @see QuotePricingMails::composeDecline()
	 */
	public static function composeDeclineMail($quote) {
		return Cbx::get(QuotePricingMails::class)->composeDecline(is_object($quote) ? $quote : new stdClass());
	}

	// ================================================================================================
	// Addresses
	// ================================================================================================

	/**
	 * @param int $quoteId 0: the list
	 * @return string The storefront page, unrouted
	 * @see QuotePricingLinks::getPageLink()
	 */
	public static function getPageLink($quoteId = 0) {
		return Cbx::get(QuotePricingLinks::class)->getPageLink((int) $quoteId);
	}

	/**
	 * @param string $link
	 * @return string In full, also when asked from the back office or the command line
	 * @see QuotePricingLinks::getStorefrontUrl()
	 */
	public static function getStorefrontUrl($link) {
		return Cbx::get(QuotePricingLinks::class)->getStorefrontUrl((string) $link);
	}

	// ================================================================================================
	// One quote
	// ================================================================================================

	/**
	 * @param int $quoteId
	 * @return stdClass|null The #__cbx_quote row
	 * @see QuotePricingDetails::getQuoteRow()
	 */
	public static function getQuoteRow($quoteId) {
		return Cbx::get(QuotePricingDetails::class)->getQuoteRow((int) $quoteId);
	}

	/**
	 * Everything the pricing page shows of a quote - the store's view of it, internal note included.
	 *
	 * @param int $quoteId
	 * @return array|null quote (row), projection (projectQuote, not the buyer's view), customerName,
	 *                    customer (party row), partner (company row incl. manager_*), managerName,
	 *                    lines (id, title, code, quantity, unitNet, calculatedUnitNet, totalNet, taxRate,
	 *                    overrideReason, selections [question, answer]), revisions, declinedBy,
	 *                    requestedAt, releasedAt, releasedBy, internalNote, internalNoteBy, internalNoteAt
	 * @see QuotePricingDetails::getDetail()
	 */
	public static function getDetail($quoteId) {
		return Cbx::get(QuotePricingDetails::class)->getDetail((int) $quoteId);
	}

	/**
	 * Keeps the internal note of a quote, with who wrote it and when.
	 *
	 * @param int    $quoteId
	 * @param string $note '' removes it
	 * @param int    $byUserId 0: the person deciding in this request
	 * @return bool Whether it changed
	 * @see QuoteInternalNotes::set()
	 */
	public static function setInternalNote($quoteId, $note, $byUserId = 0) {
		return Cbx::get(QuoteInternalNotes::class)->set((int) $quoteId, (string) $note, (int) $byUserId);
	}

	// ================================================================================================
	// Adjusting and releasing - the one way every page does it
	// ================================================================================================

	/**
	 * The unit prices a form posted (`unit_price[<line id>]`), as the release takes them: a decimal comma
	 * read as a point, an empty field left out (the line keeps what it has).
	 *
	 * @param mixed $posted KRequest::getVar('unit_price')
	 * @return string[] line id => unit net
	 * @see QuotePriceChanges::readPostedUnitPrices()
	 */
	public static function postedUnitPrices($posted) {
		return Cbx::get(QuotePriceChanges::class)->readPostedUnitPrices($posted);
	}

	/**
	 * Saves the store's own line prices and the quote's discount - from the back-office quote, the
	 * storefront pricing page and the approvals page alike.
	 *
	 * @param int    $quoteId
	 * @param mixed  $postedUnitPrices KRequest::getVar('unit_price') - line id => unit net; '' or the list
	 *                                 price = back to the list price
	 * @param string|false $discountPct false: unchanged; '' none; a percentage
	 * @param bool   $backOffice       Whose rules: the back office's (true) or the storefront's
	 * @param string $reason           pricing_page | approvals_page | admin
	 * @return string The warning to show when a price is now below the list price, '' otherwise
	 * @throws KenedoValidationException|KenedoNotFoundException
	 * @see QuotePriceChanges::save()
	 */
	public static function savePrices($quoteId, $postedUnitPrices, $discountPct, $backOffice, $reason) {
		// FALSE and NULL say something of their own (unchanged, no discount); anything else is read as text, as before
		$discount = ($discountPct === false || $discountPct === null) ? $discountPct : (is_array($discountPct) ? 'Array' : (string) $discountPct);
		return Cbx::get(QuotePriceChanges::class)->save((int) $quoteId, $postedUnitPrices, $discount, (bool) $backOffice, (string) $reason);
	}

	/**
	 * Releases the prices of a quote that waits for them - from the back-office quote, the storefront
	 * pricing page and the approvals page alike. A discount sent along is saved first (where the person may
	 * set prices); the release then takes the posted unit prices and the validity, through the approvals
	 * model (ConfigboxApprovals::decide(TYPE_PRICE_RELEASE): first decision wins).
	 *
	 * @param int          $quoteId
	 * @param mixed        $postedUnitPrices KRequest::getVar('unit_price')
	 * @param string|null  $discountPct      null: not sent
	 * @param string       $validUntil       Y-m-d, '' for the store's default validity
	 * @param bool         $backOffice
	 * @param string       $reason
	 * @return string The below-list warning, '' for none
	 * @throws ConfigboxApprovalDecidedException|KenedoValidationException
	 * @see QuotePriceChanges::release()
	 */
	public static function releasePrices($quoteId, $postedUnitPrices, $discountPct, $validUntil, $backOffice, $reason) {
		$discount = ($discountPct === null) ? null : (is_array($discountPct) ? 'Array' : (string) $discountPct);
		return Cbx::get(QuotePriceChanges::class)->release((int) $quoteId, $postedUnitPrices, $discount, (string) $validUntil, (bool) $backOffice, (string) $reason);
	}

	/**
	 * @param object $quote A #__cbx_quote row, or a row of the quote list
	 * @return string Who released the prices, '' for nobody
	 * @see PricerNames::getReleaserName()
	 */
	public static function getReleaserName($quote) {
		return is_object($quote) ? Cbx::get(PricerNames::class)->getReleaserName($quote) : '';
	}

	/**
	 * @param object $quote A #__cbx_quote or #__cbx_quote_revision row
	 * @return string
	 * @see PricerNames::getDeclinerName()
	 */
	public static function getDeclinerName($quote) {
		return is_object($quote) ? Cbx::get(PricerNames::class)->getDeclinerName($quote) : '';
	}

	/**
	 * @param int $platformUserId
	 * @return string The name of a platform account (a customer on Magento), '' for none
	 * @see PricerNames::getAccountName()
	 */
	public static function getUserName($platformUserId) {
		return Cbx::get(PricerNames::class)->getAccountName((int) $platformUserId);
	}

	// ================================================================================================
	// The list - one query for the storefront page and the back office's Quotes
	// ================================================================================================

	/**
	 * The filters the lists offer, with their defaults.
	 *
	 * @return array name => default
	 * @see QuoteListFilters::getDefaults()
	 */
	public static function getFilterDefaults() {
		return Cbx::get(QuoteListFilters::class)->getDefaults();
	}

	/**
	 * The address of the back office's Quotes with its filter panel set to exactly these filters - every
	 * other one lifted, as the panel is remembered.
	 *
	 * @param array $filters name => value (getFilterDefaults()); empty = all quotes
	 * @return string The address, before routing
	 * @see QuoteListFilters::getListLink()
	 */
	public static function getListLink(array $filters) {
		return Cbx::get(QuoteListFilters::class)->getListLink($filters);
	}

	/**
	 * @param array $input Raw (request) values
	 * @return array The filters, cleaned
	 * @see QuoteListFilters::clean()
	 */
	public static function cleanFilters(array $input) {
		return Cbx::get(QuoteListFilters::class)->clean($input);
	}

	/**
	 * The quotes that match, newest request first - narrowed to their own partners' for a regional
	 * sales manager.
	 *
	 * @param array $filters cleanFilters()
	 * @param int   $limit
	 * @param int   $offset
	 * @return array rows (object[]: id, quote_number, status, pricing_mode, created_at, requested_at,
	 *               released_at, released_by_user_id, released_by (name), valid_until, total_net,
	 *               currency, customer_name, partner_id, partner_name, partner_code, manager_id,
	 *               manager_name, country_code), total (int)
	 * @see QuoteList::find()
	 */
	public static function find(array $filters, $limit = 50, $offset = 0) {
		return Cbx::get(QuoteList::class)->find($filters, (int) $limit, (int) $offset);
	}

	/**
	 * The filters as one SQL condition on a quote id column - for the back office's Quotes list,
	 * which is a Kenedo listing and takes plain conditions (ConfigboxModelQuote::getAccessWheres()).
	 *
	 * @param array  $filters
	 * @param string $idColumn The quote id column of the listing's query, quoted
	 * @return string '' when no filter is set
	 * @see QuoteList::getListCondition()
	 */
	public static function getListCondition(array $filters, $idColumn) {
		return Cbx::get(QuoteList::class)->getListCondition($filters, (string) $idColumn);
	}

	/**
	 * The choices of the list's dropdowns.
	 *
	 * @return array managers (id => name), partners (id => name (code)), releasedBy (user id => name), countries (code => code)
	 * @see QuoteListFilters::getChoices()
	 */
	public static function getFilterChoices() {
		return Cbx::get(QuoteListFilters::class)->getChoices();
	}

}
