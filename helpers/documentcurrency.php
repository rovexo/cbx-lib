<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Pricing\Currency\AccountCurrencyPreference;
use Rovexo\CbxCore\Pricing\Currency\BaseCurrencyAmounts;
use Rovexo\CbxCore\Pricing\Currency\Currency;
use Rovexo\CbxCore\Pricing\Currency\CurrencyChoices;
use Rovexo\CbxCore\Pricing\Currency\CurrencyPreferences;
use Rovexo\CbxCore\Pricing\Currency\DocumentCurrencyColumns;
use Rovexo\CbxCore\Pricing\Currency\DocumentCurrencyConversion;
use Rovexo\CbxCore\Pricing\Currency\DocumentCurrencyRules;
use Rovexo\CbxCore\Pricing\Currency\EnabledCurrencies;

/**
 * ConfigboxDocumentCurrency - the name from before the namespaces: what currency a quote, an order or a payment is
 * in, and who prefers which. Every method forwards to a service of Rovexo\CbxCore\Pricing\Currency; new code asks
 * for that:
 *
 *   DocumentCurrencyRules       which currency a new document is made in, and until when a document's currency can
 *                               change (forNewDocument(), quoteFrozenReason(), orderFrozenReason(), guardStore())
 *   DocumentCurrencyConversion  puts a document's amounts into its currency (setForNewDocument(),
 *                               changeQuoteCurrency(), scaleLines(), refreshTotals(), rateOf())
 *   DocumentCurrencyColumns     the columns a document keeps its currency and its money in (DOC_MONEY, LINE_MONEY,
 *                               backfill(), countDocumentsIn())
 *   BaseCurrencyAmounts         a document's amounts in the base currency (of(), sqlFor())
 *   EnabledCurrencies           the currencies that can be chosen (find(), need())
 *   CurrencyChoices             the currencies as forms offer them and texts name them (all(), describe(), label(),
 *                               defaultCode(), storeHasChoice(), preferenceProperty(), renderPreferenceSelect())
 *   CurrencyPreferences         who prefers which currency (forParty(), forUser(), normalize(), normalizeKept(),
 *                               disabled())
 *   AccountCurrencyPreference   the "Currency" card of the customer and the partner area (stateFor(), tileFor(),
 *                               save())
 *
 * What callers always passed (numbers as text, NULL, what is no record) is cast here, and what goes out is what it
 * always was: a currency as its plain record (Currency::$record), the states of the card and the tile, the backfill's
 * result and the disabled preferences as plain arrays.
 *
 * @see docs/technical/com_configbox_document_currency.md
 * @see docs/internal/modernization/old-and-new-names.md
 */
class ConfigboxDocumentCurrency {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	/** Money columns per table - what a recalculation at another rate scales. */
	const DOC_MONEY = DocumentCurrencyColumns::DOC_MONEY;
	const LINE_MONEY = DocumentCurrencyColumns::LINE_MONEY;

	/**
	 * The currency a new document is made in.
	 *
	 * @param int             $authorPartyId
	 * @param int             $customerPartyId
	 * @param int|string|null $requested An id or ISO code; null to decide
	 * @return object id, code, symbol, multiplicator
	 * @throws KenedoValidationException when a requested currency is not an enabled one
	 * @see DocumentCurrencyRules::forNewDocument()
	 */
	public static function forNewDocument($authorPartyId, $customerPartyId, $requested = null) {

		// Asked for with what is neither a whole number nor a text (2.0, FALSE, a list): that never meant "decide" -
		// it is looked up, and refused when it is no currency
		if ($requested !== NULL && !is_int($requested) && !is_string($requested)) {
			return self::requireEnabled($requested);
		}

		$currency = Cbx::get(DocumentCurrencyRules::class)->forNewDocument((int) $authorPartyId, (int) $customerPartyId, $requested);
		return $currency ? $currency->record : NULL;
	}

	/**
	 * Sets a new document's currency and converts the amounts it was frozen with at the currency's rate.
	 *
	 * @param string $docType quote | order
	 * @param int    $docId
	 * @param object $currency id, code, multiplicator
	 * @return float the rate
	 * @see DocumentCurrencyConversion::setForNewDocument()
	 */
	public static function setForNewDocument($docType, $docId, $currency) {
		// What is no record has no id, no code and no rate, as before
		return Cbx::get(DocumentCurrencyConversion::class)->setForNewDocument((string) $docType, (int) $docId, Currency::fromRecord(is_object($currency) ? $currency : new stdClass()));
	}

	/**
	 * Why a quote's currency cannot be changed any more - '' while it can.
	 *
	 * @param object $quote The cbx_quote row, or a quote model's record
	 * @return string
	 * @see DocumentCurrencyRules::quoteFrozenReason()
	 */
	public static function getQuoteFrozenReason($quote) {
		return Cbx::get(DocumentCurrencyRules::class)->quoteFrozenReason(is_object($quote) ? $quote : NULL);
	}

	/**
	 * @return string Why an order's currency cannot be changed - always.
	 * @see DocumentCurrencyRules::orderFrozenReason()
	 */
	public static function getOrderFrozenReason() {
		return Cbx::get(DocumentCurrencyRules::class)->orderFrozenReason();
	}

	/**
	 * Puts a quote that is still open into another currency.
	 *
	 * @param int        $quoteId
	 * @param int|string $currency id or ISO code of an enabled currency
	 * @return bool whether anything changed
	 * @throws KenedoValidationException when the quote is frozen or the currency is not an enabled one
	 * @see DocumentCurrencyConversion::changeQuoteCurrency()
	 */
	public static function changeQuoteCurrency($quoteId, $currency) {
		return Cbx::get(DocumentCurrencyConversion::class)->changeQuoteCurrency((int) $quoteId, is_int($currency) ? $currency : (is_scalar($currency) ? (string) $currency : ''));
	}

	/**
	 * The currency guard of a document's store().
	 *
	 * @param string $docType quote | order
	 * @param object $data    The record about to be stored (changed in place)
	 * @return int|null The currency to change a quote to, null for no change
	 * @throws KenedoValidationException
	 * @see DocumentCurrencyRules::guardStore()
	 */
	public static function guardStore($docType, $data) {
		// What is no record names no document: nothing to guard
		return is_object($data) ? Cbx::get(DocumentCurrencyRules::class)->guardStore((string) $docType, $data) : NULL;
	}

	/**
	 * Scales the lines (and their configuration prices and tax rows) of a document.
	 *
	 * @param string $docType
	 * @param int    $docId
	 * @param float  $factor
	 * @param int    $afterLineId Only lines with a higher id (lines just added to a quote); 0 = all
	 * @see DocumentCurrencyConversion::scaleLines()
	 */
	public static function scaleLines($docType, $docId, $factor, $afterLineId) {
		Cbx::get(DocumentCurrencyConversion::class)->scaleLines((string) $docType, (int) $docId, (float) $factor, (int) $afterLineId);
	}

	/**
	 * A document's totals and tax breakdown from its lines.
	 *
	 * @param string $docType
	 * @param int    $docId
	 * @see DocumentCurrencyConversion::refreshTotals()
	 */
	public static function refreshTotals($docType, $docId) {
		Cbx::get(DocumentCurrencyConversion::class)->refreshTotals((string) $docType, (int) $docId);
	}

	/**
	 * An amount of a document in the base currency.
	 *
	 * @param float       $amount
	 * @param object|null $doc A row with `currency_rate` (and `currency`)
	 * @return float
	 * @see BaseCurrencyAmounts::of()
	 */
	public static function toBase($amount, $doc) {
		return Cbx::get(BaseCurrencyAmounts::class)->of((float) $amount, is_object($doc) ? $doc : NULL);
	}

	/**
	 * SQL for a document column in the base currency.
	 *
	 * @param string $column e.g. `total_net` or o.`total_net`
	 * @param string $alias  The table alias with its dot, e.g. 'o.', or ''
	 * @return string
	 * @see BaseCurrencyAmounts::sqlFor()
	 */
	public static function sqlToBase($column, $alias = '') {
		return Cbx::get(BaseCurrencyAmounts::class)->sqlFor((string) $column, (string) $alias);
	}

	/**
	 * An enabled currency by id or ISO code, or null.
	 *
	 * @param int|string $idOrCode
	 * @return object|null
	 * @see EnabledCurrencies::find()
	 */
	public static function getEnabled($idOrCode) {
		$currency = Cbx::get(EnabledCurrencies::class)->find(is_int($idOrCode) ? $idOrCode : (is_scalar($idOrCode) ? (string) $idOrCode : ''));
		return $currency ? $currency->record : NULL;
	}

	/**
	 * @param int|string $idOrCode
	 * @return object
	 * @throws KenedoValidationException
	 * @see EnabledCurrencies::need()
	 */
	public static function requireEnabled($idOrCode) {
		return Cbx::get(EnabledCurrencies::class)->need(is_int($idOrCode) ? $idOrCode : (is_scalar($idOrCode) ? (string) $idOrCode : ''))->record;
	}

	/**
	 * The enabled currencies as choices "EUR - Euro (€)", in the store's order.
	 *
	 * @param int|null $keepId
	 * @return string[] id => label
	 * @see CurrencyChoices::all()
	 */
	public static function getChoices($keepId = null) {
		return Cbx::get(CurrencyChoices::class)->all(($keepId === NULL) ? NULL : (int) $keepId);
	}

	/**
	 * A currency id as a request or an e-mail shows it, or the value itself when the store has no such currency.
	 *
	 * @param mixed $currencyId
	 * @return string
	 * @see CurrencyChoices::describe()
	 */
	public static function describe($currencyId) {
		// TRUE and FALSE are no ids: the value itself, as before
		if (is_bool($currencyId)) {
			return (string) $currencyId;
		}
		return Cbx::get(CurrencyChoices::class)->describe(is_int($currencyId) ? $currencyId : (string) $currencyId);
	}

	/**
	 * @param object $currency code, title, symbol
	 * @return string "EUR - Euro (€)"
	 * @see CurrencyChoices::label()
	 */
	public static function label($currency) {
		return is_object($currency) ? Cbx::get(CurrencyChoices::class)->label($currency) : '';
	}

	/**
	 * The property definition of a `preferred_currency_id` (company, party, shop account).
	 *
	 * @param int    $positionForm
	 * @param string $tooltip
	 * @param string $apiDescription
	 * @return array
	 * @see CurrencyChoices::preferenceProperty()
	 */
	public static function getPreferenceProperty($positionForm, $tooltip, $apiDescription) {
		return Cbx::get(CurrencyChoices::class)->preferenceProperty((int) $positionForm, (string) $tooltip, (string) $apiDescription);
	}

	/**
	 * Whether forms offer a preferred currency at all: only where the store has more than one enabled.
	 *
	 * @return bool
	 * @see CurrencyChoices::storeHasChoice()
	 */
	public static function storeHasChoice() {
		return Cbx::get(CurrencyChoices::class)->storeHasChoice();
	}

	/**
	 * A storefront `<select>` of the enabled currencies with "Store default (EUR)" first.
	 *
	 * @param string   $name     The field's name
	 * @param string   $cssId
	 * @param int|null $currentId
	 * @param string   $cssClass
	 * @return string HTML
	 * @see CurrencyChoices::renderPreferenceSelect()
	 */
	public static function renderPreferenceSelect($name, $cssId, $currentId, $cssClass = '') {
		return Cbx::get(CurrencyChoices::class)->renderPreferenceSelect((string) $name, (string) $cssId, $currentId ? (int) $currentId : NULL, (string) $cssClass);
	}

	/**
	 * @return string The ISO code of the currency the storefront shows when nobody prefers one.
	 * @see CurrencyChoices::defaultCode()
	 */
	public static function getDefaultCode() {
		return Cbx::get(CurrencyChoices::class)->defaultCode();
	}

	/**
	 * What the "Currency" card of the customer and the partner area shows for a signed-in account.
	 *
	 * @param int $cbUserId
	 * @return array target (company|account), canEdit, currentId (int|null), companyName
	 * @see AccountCurrencyPreference::stateFor()
	 */
	public static function getPreferenceState($cbUserId) {
		return Cbx::get(AccountCurrencyPreference::class)->stateFor((int) $cbUserId)->toRecord();
	}

	/**
	 * The preferred currency as the overview of the customer and the partner area shows it.
	 *
	 * @param int $cbUserId
	 * @return array|null code, name, isDefault, canEdit, forCompany; null where the store has only one currency
	 * @see AccountCurrencyPreference::tileFor()
	 */
	public static function getTileState($cbUserId) {
		$tile = Cbx::get(AccountCurrencyPreference::class)->tileFor((int) $cbUserId);
		return $tile ? $tile->toRecord() : NULL;
	}

	/**
	 * Saves the preferred currency from the "Currency" card and shows it in the storefront from now on.
	 *
	 * @param int   $cbUserId
	 * @param mixed $value An enabled currency's id or ISO code; empty for the store's default
	 * @throws KenedoValidationException
	 * @see AccountCurrencyPreference::save()
	 */
	public static function savePreference($cbUserId, $value) {
		// No number and no text: refused as normalizePreference() refuses it
		if (is_bool($value) || is_array($value) || is_object($value)) {
			$value = self::normalizePreference($value);
		}
		Cbx::get(AccountCurrencyPreference::class)->save((int) $cbUserId, $value);
	}

	/**
	 * A party's preferred currency, if it is enabled.
	 *
	 * @param int $partyId
	 * @return object|null
	 * @see CurrencyPreferences::forParty()
	 */
	public static function getPreferredForParty($partyId) {
		$currency = Cbx::get(CurrencyPreferences::class)->forParty((int) $partyId);
		return $currency ? $currency->record : NULL;
	}

	/**
	 * A shop account's preferred currency, if enabled: its company's, else its own.
	 *
	 * @param int $cbUserId
	 * @return object|null
	 * @see CurrencyPreferences::forUser()
	 */
	public static function getPreferredForCbUser($cbUserId) {
		$currency = Cbx::get(CurrencyPreferences::class)->forUser((int) $cbUserId);
		return $currency ? $currency->record : NULL;
	}

	/**
	 * A preferred currency from a form or an API call: an enabled currency's id, or null for the store's default.
	 *
	 * @param mixed $value
	 * @return int|null
	 * @throws KenedoValidationException for a currency that is not enabled
	 * @see CurrencyPreferences::normalize()
	 */
	public static function normalizePreference($value) {
		// No number and no text (TRUE, a list): never "no preference" - looked up as the text PHP makes of it
		if (is_bool($value) || is_array($value) || is_object($value)) {
			return (int) self::requireEnabled((string) $value)->id;
		}
		return Cbx::get(CurrencyPreferences::class)->normalize($value);
	}

	/**
	 * normalizePreference() for a form that shows a stored preference: a currency disabled since may stay.
	 *
	 * @param mixed  $value
	 * @param string $table #__cbx_company | #__cbx_party | #__cbx_users
	 * @param int    $id    The record's id (0 for a new one)
	 * @return int|null
	 * @throws KenedoValidationException
	 * @see CurrencyPreferences::normalizeKept()
	 */
	public static function normalizeKeptPreference($value, $table, $id) {
		if (is_bool($value) || is_array($value) || is_object($value)) {
			return self::normalizePreference($value);
		}
		return Cbx::get(CurrencyPreferences::class)->normalizeKept($value, (string) $table, (int) $id);
	}

	/**
	 * Gives documents without a currency id the id of their ISO code.
	 *
	 * @return array mapped (rows given an id), unmapped (table => [code => rows])
	 * @see DocumentCurrencyColumns::backfill()
	 */
	public static function backfill() {
		return Cbx::get(DocumentCurrencyColumns::class)->backfill()->toRecord();
	}

	/**
	 * How many quotes, orders and payments are in a currency.
	 *
	 * @param int $currencyId
	 * @return int
	 * @see DocumentCurrencyColumns::countDocumentsIn()
	 */
	public static function countDocumentsIn($currencyId) {
		return Cbx::get(DocumentCurrencyColumns::class)->countDocumentsIn((int) $currencyId);
	}

	/**
	 * Preferences that name a currency the store has disabled since.
	 *
	 * @return array[] kind (company|customer|account), id, name, currency
	 * @see CurrencyPreferences::disabled()
	 */
	public static function getDisabledPreferences() {
		$out = array();
		foreach (Cbx::get(CurrencyPreferences::class)->disabled() as $preference) {
			$out[] = $preference->toRecord();
		}
		return $out;
	}

	/**
	 * @param object $currency
	 * @return float The currency's rate against the base currency (1 for the base currency)
	 * @see DocumentCurrencyConversion::rateOf()
	 */
	public static function rateOf($currency) {
		return Cbx::get(DocumentCurrencyConversion::class)->rateOf(Currency::fromRecord(is_object($currency) ? $currency : new stdClass()));
	}

}
