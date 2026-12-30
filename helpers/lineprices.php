<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Pricing\LinePrices\BelowListPrices;
use Rovexo\CbxCore\Pricing\LinePrices\LinePriceLayers;
use Rovexo\CbxCore\Pricing\LinePrices\LinePricePermissions;
use Rovexo\CbxCore\Pricing\LinePrices\LinePriceTotals;
use Rovexo\CbxCore\Pricing\LinePrices\PartnerCustomerPrices;
use Rovexo\CbxCore\Pricing\LinePrices\StoreLinePrices;

/**
 * ConfigboxLinePrices - the name from before the namespaces: the three prices a quote line can carry, who may
 * set which, and which one a reader sees (3.8.205). Every method forwards to a service of
 * Rovexo\CbxCore\Pricing\LinePrices; new code asks for that:
 *
 *   LinePricePermissions   who may set which price: the two settings, the rule of a sales partner, why somebody
 *                          may not price a quote (staffMaySetPrices(), resolvePartnerRule(), getStaffBlocker() ...)
 *   StoreLinePrices        the store's own price of a line: checking what was entered, setting it, the quote's
 *                          figures afterwards (set(), apply(), getPriceProblem(), fieldName(), getFigures())
 *   LinePriceTotals        what follows on the document once prices changed (refresh(), refreshListTotals())
 *   LinePriceLayers        the list, approver and partner price of a line, and who reads a document
 *                          (viewerOf(), getLayer(), getCustomerLayer(), project(), taxOf())
 *   BelowListPrices        the lines the store priced below their list price (getLines(), describe(), getWarning())
 *   PartnerCustomerPrices  a sales partner's document as its customer sees it (getCopy(), getRows(), project())
 *
 * THE LAYERS, per line (cbx_quote_line, copied verbatim onto cbx_order_line):
 *   list      what the product's pricing calculated when the line was frozen - never overwritten.
 *             unit_price_net, list_line_net, list_tax_amount, list_line_gross
 *   approver  the store's own price, set by a pricer, an approver or an administrator - on a quote
 *             that waits for prices (with the release) or on any open quote.
 *             price_override_net (unit), approver_line_net, approver_tax_amount, approver_line_gross,
 *             approver_price_by_user_id, approver_price_at
 *   partner   what a sales partner charges ITS customer (Commerce2CommissionService::setCustomerPrices).
 *             partner_unit_price_net, partner_line_net, partner_tax_amount, partner_line_gross,
 *             partner_price_by_party_id, partner_price_at
 *
 * WHAT THE STORE CHARGES - the "buy price" of a partner, the price of a direct customer - is the
 * approver price, else the list price. It stays in line_total_net / taxable_amount / tax_amount, which
 * every total, the tax per rate, the discount, the order and the invoice read; the layers next to it are
 * what each reader is shown and the record of who changed what.
 *
 * THE SETTINGS:
 *   quote_own_line_prices  (store, Settings > Quotes) Approvers and staff may set their own line prices.
 *   partner_line_prices    (store, Settings > Sales partners; customer group; sales partner company)
 *                          Sales partners may change prices for their customers - inherit | allow |
 *                          deny below the store, the most specific level that says something counts.
 * Both default to allow, which is what the store did before they existed.
 *
 * What callers always passed (numbers as text, NULL or FALSE for a record that is not there) is cast here.
 *
 * @see docs/technical/com_configbox_quote_line_prices.md
 * @see docs/internal/modernization/old-and-new-names.md
 */
class ConfigboxLinePrices {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	/** Commerce setting: may staff set their own line prices - '1' | '0' */
	const SETTING_STAFF = LinePricePermissions::SETTING_STAFF;

	/** Commerce setting / column on #__cbx_groups and #__cbx_company: may partners change prices */
	const SETTING_PARTNER = LinePricePermissions::SETTING_PARTNER;

	const INHERIT = LinePricePermissions::INHERIT;
	const ALLOW = LinePricePermissions::ALLOW;
	const DENY = LinePricePermissions::DENY;

	/** Who reads a document, for viewerOf() */
	const VIEWER_STAFF = LinePriceLayers::VIEWER_STAFF;
	const VIEWER_PARTNER = LinePriceLayers::VIEWER_PARTNER;
	const VIEWER_PARTNER_CUSTOMER = LinePriceLayers::VIEWER_PARTNER_CUSTOMER;
	const VIEWER_DIRECT = LinePriceLayers::VIEWER_DIRECT;

	/** The largest unit price anybody can enter (the columns hold 16 digits before the point) */
	const PRICE_MAX = StoreLinePrices::PRICE_MAX;

	/** Quote states whose line prices can still change */
	const OPEN_STATUSES = LinePricePermissions::OPEN_STATUSES;

	/**
	 * Open quote states in which the buyer already has the prices (automatic pricing: draft; manual: sent
	 * after the release) - they hold until the quote expires: lower only (setStorePrices()).
	 */
	const QUOTED_STATUSES = LinePricePermissions::QUOTED_STATUSES;

	/**
	 * @return string Why a price of a quote the buyer already has cannot go up - on the page, in the API.
	 * @see LinePricePermissions::getQuotedPricesHoldText()
	 */
	public static function getQuotedPricesHoldText() {
		return Cbx::get(LinePricePermissions::class)->getQuotedPricesHoldText();
	}

	// ================================================================================================
	// Settings
	// ================================================================================================

	/**
	 * @return bool Whether approvers, pricers and administrators may give a line a price of their own.
	 * @see LinePricePermissions::staffMaySetPrices()
	 */
	public static function staffMaySetPrices() {
		return Cbx::get(LinePricePermissions::class)->staffMaySetPrices();
	}

	/**
	 * @return bool The store's word on sales partners changing prices.
	 * @see LinePricePermissions::storeLetsPartnersChangePrices()
	 */
	public static function storeLetsPartnersChangePrices() {
		return Cbx::get(LinePricePermissions::class)->storeLetsPartnersChangePrices();
	}

	/**
	 * @param mixed $value
	 * @return string inherit | allow | deny
	 * @see LinePricePermissions::normalise()
	 */
	public static function normalise($value) {
		return Cbx::get(LinePricePermissions::class)->normalise(is_scalar($value) ? (string) $value : '');
	}

	/**
	 * @param string|null $above allow | deny - what applies while the field leaves it to the level above;
	 *                           null: the store's setting
	 * @return string[]
	 * @see LinePricePermissions::getChoices()
	 */
	public static function getChoices($above = null) {
		return Cbx::get(LinePricePermissions::class)->getChoices(($above === null) ? null : (string) $above);
	}

	/**
	 * @return string[] allow, deny => in words
	 * @see LinePricePermissions::getRuleLabels()
	 */
	public static function getRuleLabels() {
		return Cbx::get(LinePricePermissions::class)->getRuleLabels();
	}

	/**
	 * @param object|null $partner A #__cbx_company row (a sales partner)
	 * @return array allowed (bool), level (store | group | partner), steps (level => inherit|allow|deny)
	 * @see LinePricePermissions::resolvePartnerRule()
	 */
	public static function resolvePartnerRule($partner) {
		return Cbx::get(LinePricePermissions::class)->resolvePartnerRule(is_object($partner) ? $partner : null);
	}

	/**
	 * @param object|null $partner
	 * @return bool
	 * @see LinePricePermissions::partnerMayChangePrices()
	 */
	public static function partnerMayChangePrices($partner) {
		return Cbx::get(LinePricePermissions::class)->partnerMayChangePrices(is_object($partner) ? $partner : null);
	}

	/**
	 * Forget what this request read.
	 * @see LinePricePermissions::forget()
	 */
	public static function flushCache() {
		Cbx::get(LinePricePermissions::class)->forget();
	}

	/**
	 * @return string The refusal a partner gets when it may not change prices
	 * @see LinePricePermissions::getPartnerRefusal()
	 */
	public static function getPartnerRefusal() {
		return Cbx::get(LinePricePermissions::class)->getPartnerRefusal();
	}

	// ================================================================================================
	// Who may set the store's own price
	// ================================================================================================

	/**
	 * Why the person in this request may NOT set the store's own line prices on a quote - '' when they may.
	 *
	 * @param object $quote      A #__cbx_quote row
	 * @param bool   $backOffice true: the back office; false: the storefront pricing page
	 * @return string
	 * @see LinePricePermissions::getStaffBlocker()
	 */
	public static function getStaffBlocker($quote, $backOffice) {
		// No quote is "there is no such quote"; anything else that is no row has no state, so it is closed - as before
		return Cbx::get(LinePricePermissions::class)->getStaffBlocker(is_object($quote) ? $quote : ($quote ? new stdClass() : null), (bool) $backOffice);
	}

	// ================================================================================================
	// Setting the store's own price
	// ================================================================================================

	/**
	 * What is wrong with a unit price entered for a line - '' when nothing is.
	 *
	 * @param mixed $value
	 * @return string
	 * @see StoreLinePrices::getPriceProblem()
	 */
	public static function getPriceProblem($value) {
		return Cbx::get(StoreLinePrices::class)->getPriceProblem(is_array($value) ? 'Array' : (string) $value);
	}

	/**
	 * The name of a line's unit price field on the pricing page and the back-office quote.
	 *
	 * @param int $lineId
	 * @return string
	 * @see StoreLinePrices::fieldName()
	 */
	public static function fieldName($lineId) {
		return Cbx::get(StoreLinePrices::class)->fieldName((int) $lineId);
	}

	/**
	 * Sets the store's own unit price of lines of an open quote (or takes it off), and the quote's discount in percent.
	 *
	 * @param int        $quoteId
	 * @param array      $unitNetByLineId line id => unit net price; '', null or the list price itself =
	 *                                    back to the list price; a line not named keeps what it has
	 * @param int        $byUserId        The host user acting (0 from the CLI or an API key)
	 * @param float|string|null|false $discountPct false: unchanged; null or '': no quote discount; a number 0-100
	 * @param string     $reason          Why, stored on the lines given a price
	 * @return array figures() of the quote afterwards
	 * @throws KenedoNotFoundException|KenedoValidationException
	 * @see StoreLinePrices::set()
	 */
	public static function setStorePrices($quoteId, array $unitNetByLineId, $byUserId = 0, $discountPct = false, $reason = '') {
		// FALSE and NULL say something of their own (unchanged, no discount); anything else is read as text, as before
		$discount = ($discountPct === false || $discountPct === null) ? $discountPct : (is_array($discountPct) ? 'Array' : (string) $discountPct);
		return Cbx::get(StoreLinePrices::class)->set((int) $quoteId, $unitNetByLineId, (int) $byUserId, $discount, (string) $reason);
	}

	/**
	 * Writes the store's own unit price onto one line, or takes it off.
	 *
	 * @param object     $line     A #__cbx_quote_line row
	 * @param float|null $unit     null: back to the list price
	 * @param int        $byUserId
	 * @param string     $now
	 * @param string     $reason
	 * @return bool Whether the line changed
	 * @see StoreLinePrices::apply()
	 */
	public static function applyStorePrice($line, $unit, $byUserId, $now, $reason = '') {
		return Cbx::get(StoreLinePrices::class)->apply(is_object($line) ? $line : new stdClass(), ($unit === null) ? null : (float) $unit, (int) $byUserId, (string) $now, (string) $reason);
	}

	/**
	 * The tax of a net amount on a line: at the line's frozen rate, none on a line that is not taxed.
	 *
	 * @param object $line
	 * @param float  $net
	 * @return float
	 * @see LinePriceLayers::taxOf()
	 */
	public static function taxOf($line, $net) {
		return Cbx::get(LinePriceLayers::class)->taxOf(is_object($line) ? $line : new stdClass(), (float) $net);
	}

	/**
	 * After lines of a document changed price: its totals, tax per rate and discount from the lines, its
	 * list totals, and what a sales partner earns (and the partner's layer).
	 *
	 * @param string $docType quote | order
	 * @param int    $docId
	 * @see LinePriceTotals::refresh()
	 */
	public static function afterPricesChanged($docType, $docId) {
		Cbx::get(LinePriceTotals::class)->refresh((string) $docType, (int) $docId);
	}

	/**
	 * A document's totals at list prices, from its lines (before any discount).
	 *
	 * @param string $docType quote | order
	 * @param int    $docId
	 * @see LinePriceTotals::refreshListTotals()
	 */
	public static function refreshListTotals($docType, $docId) {
		Cbx::get(LinePriceTotals::class)->refreshListTotals((string) $docType, (int) $docId);
	}

	// ================================================================================================
	// Reading
	// ================================================================================================

	/**
	 * Who reads a document, for picking the prices they see.
	 *
	 * @param object   $doc     A #__cbx_quote or #__cbx_order row
	 * @param int|null $partyId The reader's party; null: the store (staff)
	 * @return string VIEWER_STAFF | VIEWER_PARTNER | VIEWER_PARTNER_CUSTOMER | VIEWER_DIRECT
	 * @see LinePriceLayers::viewerOf()
	 */
	public static function viewerOf($doc, $partyId) {
		return Cbx::get(LinePriceLayers::class)->viewerOf(is_object($doc) ? $doc : null, ($partyId === null) ? null : (int) $partyId);
	}

	/**
	 * The figures of one line in one layer.
	 *
	 * @param object $line A line row
	 * @param string $layer list | approver | partner | store (what the store charges)
	 * @return array|null unitNet, net, tax, gross (floats); null where the line has no such layer
	 * @see LinePriceLayers::getLayer()
	 */
	public static function lineLayer($line, $layer) {
		return Cbx::get(LinePriceLayers::class)->getLayer(is_object($line) ? $line : new stdClass(), (string) $layer);
	}

	/**
	 * What the customer of a sales partner pays for a line: the partner's price, else the store's.
	 *
	 * @param object $line
	 * @return array unitNet, net, tax, gross
	 * @see LinePriceLayers::getCustomerLayer()
	 */
	public static function customerLayer($line) {
		return Cbx::get(LinePriceLayers::class)->getCustomerLayer(is_object($line) ? $line : new stdClass());
	}

	/**
	 * The three layers of a line for the store's readers (back office, store API, webhooks): decimal
	 * strings, who set a price and when.
	 *
	 * @param object $line
	 * @return array list, approver (null), partner (null)
	 * @see LinePriceLayers::project()
	 */
	public static function projectLayers($line) {
		return Cbx::get(LinePriceLayers::class)->project(is_object($line) ? $line : new stdClass());
	}

	/**
	 * A quote's figures after a change, for the page that changed it. Staff only.
	 *
	 * @param int $quoteId
	 * @return array
	 * @see StoreLinePrices::getFigures()
	 */
	public static function figures($quoteId) {
		return Cbx::get(StoreLinePrices::class)->getFigures((int) $quoteId);
	}

	/**
	 * The lines of a quote the store priced below their list price.
	 *
	 * @param int $quoteId
	 * @return array[] lineId, title, quantity, listUnit, unit, perUnit (how much less per piece), total (on the line) - floats
	 * @see BelowListPrices::getLines()
	 */
	public static function getBelowListLines($quoteId) {
		return Cbx::get(BelowListPrices::class)->getLines((int) $quoteId);
	}

	/**
	 * @param array[] $lines    getBelowListLines()
	 * @param string  $currency The document's currency (ISO code)
	 * @return string[] One sentence per line
	 * @see BelowListPrices::describe()
	 */
	public static function describeBelowList(array $lines, $currency) {
		return Cbx::get(BelowListPrices::class)->describe($lines, (string) $currency);
	}

	/**
	 * What the store is told when it saved prices below the list price - '' when none is.
	 *
	 * @param int $quoteId
	 * @return string
	 * @see BelowListPrices::getWarning()
	 */
	public static function getBelowListWarning($quoteId) {
		return Cbx::get(BelowListPrices::class)->getWarning((int) $quoteId);
	}

	/**
	 * THE customer copy of a sales partner's document - what the partner's customer pays.
	 *
	 * @param object   $doc     The quote or order row
	 * @param object[] $lines   Its line rows
	 * @return array lines (line id => unitNet, net, tax), subtotal (lines' net), discount, discountPct (or
	 *               null), net, tax, gross, taxes (rate key => rate, taxable, amount - after the discount),
	 *               discountByRate (list of rate, net (the share), tax (what it takes off)) - floats
	 * @see PartnerCustomerPrices::getCopy()
	 */
	public static function customerCopy($doc, array $lines) {
		return Cbx::get(PartnerCustomerPrices::class)->getCopy(is_object($doc) ? $doc : new stdClass(), $lines);
	}

	/**
	 * A document's rows as the customer of a sales partner sees them, for the storefront pages that print rows.
	 *
	 * @param object  $doc           The quote or order row
	 * @param object[] $lines         Its line rows
	 * @param array   $configsByLine line id => config rows
	 * @return array doc, lines, taxesByRate, configsByLine
	 * @see PartnerCustomerPrices::getRows()
	 */
	public static function customerPricedRows($doc, array $lines, array $configsByLine) {
		return Cbx::get(PartnerCustomerPrices::class)->getRows(is_object($doc) ? $doc : new stdClass(), $lines, $configsByLine);
	}

	/**
	 * A projection (Commerce2QuoteService::projectQuote() / the storefront order) as the customer of a sales
	 * partner sees it.
	 *
	 * @param array  $projection Commerce2QuoteService::projectQuote() shape, with prices
	 * @param string $docType    quote | order
	 * @return array
	 * @see PartnerCustomerPrices::project()
	 */
	public static function atCustomerPrices(array $projection, $docType = 'quote') {
		return Cbx::get(PartnerCustomerPrices::class)->project($projection, (string) $docType);
	}

}
