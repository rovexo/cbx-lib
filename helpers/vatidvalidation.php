<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Pricing\Tax\AddressVatIdChecks;
use Rovexo\CbxCore\Pricing\Tax\DocumentVatIdChecks;
use Rovexo\CbxCore\Pricing\Tax\TaxTreatment;
use Rovexo\CbxCore\Pricing\Tax\VatIdCheck;
use Rovexo\CbxCore\Pricing\Tax\VatIdCheckLog;
use Rovexo\CbxCore\Pricing\Tax\VatIdCheckPolicy;
use Rovexo\CbxCore\Pricing\Tax\VatIdCheckResult;
use Rovexo\CbxCore\Pricing\Tax\VatIdChecks;
use Rovexo\CbxCore\Pricing\Tax\VatIdCheckTexts;
use Rovexo\CbxCore\Pricing\Tax\VatIdFormat;
use Rovexo\CbxCore\Pricing\Tax\VatIdProviders;
use Rovexo\CbxCore\Pricing\Tax\VatIdRechecks;

/**
 * ConfigboxVatIdValidation - the name from before the namespaces. Every method forwards to a service of
 * Rovexo\CbxCore\Pricing\Tax; new code asks for that:
 *
 *   VatIdChecks          the check itself: the answer for a VAT ID - a stored one while it is young enough, else asked
 *                        of a provider (check(), forExemption(), describe(), newResult(), forget())
 *   VatIdProviders       the services that are asked: VIES and a store's own (getAll(), getFor())
 *   VatIdCheckLog        the stored answers, the proof (getFresh(), getLatest(), get(), serviceLooksUnreachable())
 *   VatIdCheckPolicy     the store's settings: how long an answer is used again, what happens without one
 *                        (getCacheDays(), getUnverifiedPolicy(), getChoices())
 *   DocumentVatIdChecks  what a document keeps of its check (get(), getColumns(), record(), getPropertyDefinitions(),
 *                        getPending(), countUnverified())
 *   AddressVatIdChecks   the answer on a Commerce address, and before a document is frozen (refresh(),
 *                        prepareForDocument())
 *   VatIdRechecks        asking again: the admin's button and the scheduled job (recheckDocument(), recheckPending(),
 *                        getDocumentVatId())
 *   VatIdCheckTexts      the words (getStatusLabels(), getStatusLabel(), getCustomerMessage(), nameMatches())
 *   VatIdFormat          how a VAT ID is written (normalize(), split(), isViesPrefix(), completeWithCountry())
 *
 * What callers always passed (numbers as text, NULL) is cast here, and what goes out is the plain record it always
 * was: an answer {id, vatId, countryCode, number, provider, status, errorCode, requestIdentifier, requesterVatId,
 * traderName, traderAddress, checkedAt, context, fromCache} (the same one for the whole request from check()), a
 * check as the treatment and the screens read it {vatId, status, ref, checkedAt, name, address, checkId, provider,
 * accepted, notVerified}. New code gets a VatIdCheckResult and a VatIdCheck, which keep those records.
 *
 * The statuses, the events (onConfigboxBeforeVatIdCheck, onConfigboxAfterVatIdCheck,
 * onConfigboxVatIdDocumentRechecked) and the providers (ConfigboxVatIdProvider) are as they were.
 *
 * @see docs/technical/com_configbox_tax_treatment.md
 * @see docs/customization/com_configbox_vat_id_check.md
 * @see docs/internal/modernization/old-and-new-names.md
 */
class ConfigboxVatIdValidation {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	const STATUS_VALID       = VatIdCheckResult::VALID;
	const STATUS_INVALID     = VatIdCheckResult::INVALID;
	const STATUS_UNAVAILABLE = VatIdCheckResult::UNAVAILABLE;
	const STATUS_BAD_INPUT   = VatIdCheckResult::BAD_INPUT;
	const STATUS_UNSUPPORTED = VatIdCheckResult::UNSUPPORTED;
	const STATUS_UNCHECKED   = VatIdCheckResult::UNCHECKED;

	/** What the store does when a VAT ID cannot be verified (vat_id_unverified_policy). */
	const POLICY_CHARGE = VatIdCheckPolicy::CHARGE;
	const POLICY_ACCEPT = VatIdCheckPolicy::ACCEPT;

	const DEFAULT_DAYS = VatIdCheckPolicy::DEFAULT_DAYS;

	/** How long an answer other than valid is used again, in seconds. */
	const INVALID_KEEP_SECONDS = VatIdCheckPolicy::INVALID_KEEP_SECONDS;
	const UNAVAILABLE_KEEP_SECONDS = VatIdCheckPolicy::UNAVAILABLE_KEEP_SECONDS;

	/** How far back the scheduled job looks for documents whose check found no answer. */
	const RECHECK_DAYS = VatIdRechecks::RECHECK_DAYS;

	/** The VIES member state prefixes: the EU's, with EL for Greece, and XI for Northern Ireland. */
	const VIES_PREFIXES = VatIdFormat::VIES_PREFIXES;

	// --- The ID ---------------------------------------------------------------------------------------

	/**
	 * @param string $vatId
	 * @return string
	 * @see VatIdFormat::normalize()
	 */
	public static function normalize($vatId) {
		return Cbx::get(VatIdFormat::class)->normalize((string) $vatId);
	}

	/**
	 * @param string $vatId
	 * @return string[] prefix (two letters, '' when the ID starts with none), number (the rest)
	 * @see VatIdFormat::split()
	 */
	public static function split($vatId) {
		return Cbx::get(VatIdFormat::class)->split((string) $vatId);
	}

	/**
	 * @param string $prefix
	 * @return bool Whether VIES checks IDs with this prefix
	 * @see VatIdFormat::isViesPrefix()
	 */
	public static function isViesPrefix($prefix) {
		return Cbx::get(VatIdFormat::class)->isViesPrefix((string) $prefix);
	}

	/**
	 * @param string $vatId       As typed
	 * @param string $countryCode ISO alpha-2 of the customer's (billing) country; XI for Northern Ireland
	 * @return string
	 * @see VatIdFormat::completeWithCountry()
	 */
	public static function completeWithCountry($vatId, $countryCode) {
		return Cbx::get(VatIdFormat::class)->completeWithCountry((string) $vatId, (string) $countryCode);
	}

	// --- Settings -------------------------------------------------------------------------------------

	/**
	 * @return int How many days a valid answer is used again (Settings: vat_id_check_days)
	 * @see VatIdCheckPolicy::getCacheDays()
	 */
	public static function getCacheDays() {
		return Cbx::get(VatIdCheckPolicy::class)->getCacheDays();
	}

	/**
	 * @return string charge | accept
	 * @see VatIdCheckPolicy::getUnverifiedPolicy()
	 */
	public static function getUnverifiedPolicy() {
		return Cbx::get(VatIdCheckPolicy::class)->getUnverifiedPolicy();
	}

	/**
	 * @return string[] The policies with their labels, for the setting
	 * @see VatIdCheckPolicy::getChoices()
	 */
	public static function getPolicyChoices() {
		return Cbx::get(VatIdCheckPolicy::class)->getChoices();
	}

	// --- Checking -------------------------------------------------------------------------------------

	/**
	 * @param string $vatId
	 * @param string $context What asked (address, customer, order, quote, price, recheck, admin) - stored with it
	 * @param bool   $force   Ask again even when a young enough answer is there
	 * @return object|null The record of the answer; null for an empty ID
	 * @see VatIdChecks::check()
	 */
	public static function check($vatId, $context = '', $force = false) {
		$result = Cbx::get(VatIdChecks::class)->check((string) $vatId, (string) $context, (bool) $force);
		return $result ? $result->record : null;
	}

	/**
	 * @param string $vatId
	 * @return object|null The record of the answer
	 * @see VatIdCheckLog::getFresh()
	 */
	public static function getFreshResult($vatId) {
		$result = Cbx::get(VatIdCheckLog::class)->getFresh((string) $vatId);
		return $result ? $result->record : null;
	}

	/**
	 * @param string $vatId
	 * @return object|null The record of the answer
	 * @see VatIdCheckLog::getLatest()
	 */
	public static function getLatestResult($vatId) {
		$result = Cbx::get(VatIdCheckLog::class)->getLatest((string) $vatId);
		return $result ? $result->record : null;
	}

	/**
	 * @param int $checkId #__cbx_vat_id_check id
	 * @return object|null The record of the answer
	 * @see VatIdCheckLog::get()
	 */
	public static function getResult($checkId) {
		$result = Cbx::get(VatIdCheckLog::class)->get((int) $checkId);
		return $result ? $result->record : null;
	}

	/**
	 * @param string $vatId
	 * @return object The record of an answer that says nothing yet
	 * @see VatIdChecks::newResult()
	 */
	public static function newResult($vatId) {
		return Cbx::get(VatIdChecks::class)->newResult((string) $vatId)->record;
	}

	// --- Providers ------------------------------------------------------------------------------------

	/**
	 * @return ConfigboxVatIdProvider[] keyed by provider key
	 * @see VatIdProviders::getAll()
	 */
	public static function getProviders() {
		return Cbx::get(VatIdProviders::class)->getAll();
	}

	/**
	 * @param string $prefix
	 * @return ConfigboxVatIdProvider|null The first provider that serves the prefix
	 * @see VatIdProviders::getFor()
	 */
	public static function getProviderFor($prefix) {
		return Cbx::get(VatIdProviders::class)->getFor((string) $prefix);
	}

	/**
	 * Forgets the answers of this request and the providers found (tests, the CLI after a change).
	 * @see VatIdChecks::forget()
	 */
	public static function reset() {
		Cbx::get(VatIdChecks::class)->forget();
	}

	// --- The tax treatment ----------------------------------------------------------------------------

	/**
	 * @param string $vatId
	 * @return object The record of the check
	 * @see VatIdChecks::forExemption()
	 */
	public static function forExemption($vatId) {
		return Cbx::get(VatIdChecks::class)->forExemption((string) $vatId)->record;
	}

	/**
	 * @param object|null $result The record of an answer
	 * @return object The record of the check
	 * @see VatIdChecks::describe()
	 */
	public static function describe($result) {
		// What is no record (NULL, FALSE) is no answer: unchecked, as before
		return Cbx::get(VatIdChecks::class)->describe(is_object($result) ? VatIdCheckResult::fromRecord($result) : NULL)->record;
	}

	/**
	 * @param string $docType quote | order (Commerce) | classic (#__cbx_classic_order_records)
	 * @param int    $docId
	 * @return object|null The record of the check
	 * @see DocumentVatIdChecks::get()
	 */
	public static function getDocumentCheck($docType, $docId) {
		$check = Cbx::get(DocumentVatIdChecks::class)->get((string) $docType, (int) $docId);
		return $check ? $check->record : null;
	}

	/**
	 * @param object $treatment ConfigboxTaxTreatment's answer, the record
	 * @return array column => value
	 * @see DocumentVatIdChecks::getColumns()
	 */
	public static function getDocumentColumns($treatment) {
		// Read anew from the record: callers change it after it was made
		return Cbx::get(DocumentVatIdChecks::class)->getColumns(TaxTreatment::fromRecord(is_object($treatment) ? $treatment : new stdClass()));
	}

	/**
	 * @param string $docType quote | order | classic
	 * @param int    $docId
	 * @param object $treatment The record
	 * @see DocumentVatIdChecks::record()
	 */
	public static function recordOnDocument($docType, $docId, $treatment) {
		Cbx::get(DocumentVatIdChecks::class)->record((string) $docType, (int) $docId, TaxTreatment::fromRecord(is_object($treatment) ? $treatment : new stdClass()));
	}

	/**
	 * @param string $docWord quote | order - for the API descriptions
	 * @param int    $position The first form position (five are used, one apart)
	 * @return array[] property definitions keyed by name
	 * @see DocumentVatIdChecks::getPropertyDefinitions()
	 */
	public static function getDocumentPropertyDefinitions($docWord, $position) {
		return Cbx::get(DocumentVatIdChecks::class)->getPropertyDefinitions((string) $docWord, (int) $position);
	}

	// --- Addresses and documents ----------------------------------------------------------------------

	/**
	 * @param int  $addressId
	 * @param bool $force Ask again even when a young enough answer is there
	 * @return object|null The record of the answer, null when there was nothing to check
	 * @see AddressVatIdChecks::refresh()
	 */
	public static function refreshAddress($addressId, $force = false) {
		$result = Cbx::get(AddressVatIdChecks::class)->refresh((int) $addressId, (bool) $force);
		return $result ? $result->record : null;
	}

	/**
	 * @param object $spec Commerce2FreezeService::freeze()'s spec (billingAddressId, shippingAddressId, customerPartyId)
	 * @see AddressVatIdChecks::prepareForDocument()
	 */
	public static function prepareForDocument($spec) {
		// What is no spec has no addresses and no customer: nothing to check, as before
		Cbx::get(AddressVatIdChecks::class)->prepareForDocument(is_object($spec) ? $spec : new stdClass());
	}

	/**
	 * @param string $docType quote | order | classic
	 * @param int    $docId
	 * @param string $context
	 * @return object|null The record of the check; null when the document has no VAT ID
	 * @see VatIdRechecks::recheckDocument()
	 */
	public static function recheckDocument($docType, $docId, $context = 'admin') {
		$check = Cbx::get(VatIdRechecks::class)->recheckDocument((string) $docType, (int) $docId, (string) $context);
		return $check ? $check->record : null;
	}

	/**
	 * @param string $docType quote | order | classic
	 * @param int    $docId
	 * @return string normalised, '' for none
	 * @see VatIdRechecks::getDocumentVatId()
	 */
	public static function getDocumentVatId($docType, $docId) {
		return Cbx::get(VatIdRechecks::class)->getDocumentVatId((string) $docType, (int) $docId);
	}

	/**
	 * @param int         $limit   At most this many VAT IDs per run
	 * @param string|null $trigger see ConfigboxScheduledJobsHelper
	 * @return array checked (VAT IDs asked), documents (updated), valid, invalid, unavailable
	 * @see VatIdRechecks::recheckPending()
	 */
	public static function recheckPending($limit = 50, $trigger = null) {
		return Cbx::get(VatIdRechecks::class)->recheckPending((int) $limit, ($trigger === null) ? NULL : (string) $trigger);
	}

	/**
	 * @param string $since UTC
	 * @return array[] type, id
	 * @see DocumentVatIdChecks::getPending()
	 */
	public static function getPendingDocuments($since) {
		return Cbx::get(DocumentVatIdChecks::class)->getPending((string) $since);
	}

	/**
	 * @return int[] quote, order, classic
	 * @see DocumentVatIdChecks::countUnverified()
	 */
	public static function countUnverifiedDocuments() {
		return Cbx::get(DocumentVatIdChecks::class)->countUnverified();
	}

	/**
	 * @param int $inARow
	 * @return bool
	 * @see VatIdCheckLog::serviceLooksUnreachable()
	 */
	public static function serviceLooksUnreachable($inARow = 3) {
		return Cbx::get(VatIdCheckLog::class)->serviceLooksUnreachable((int) $inARow);
	}

	// --- Words ----------------------------------------------------------------------------------------

	/**
	 * @param string $viesName
	 * @param string $companyName
	 * @return bool
	 * @see VatIdCheckTexts::nameMatches()
	 */
	public static function nameMatches($viesName, $companyName) {
		return Cbx::get(VatIdCheckTexts::class)->nameMatches((string) $viesName, (string) $companyName);
	}

	/**
	 * @return string[] status => label in the store owner's words
	 * @see VatIdCheckTexts::getStatusLabels()
	 */
	public static function getStatusLabels() {
		return Cbx::get(VatIdCheckTexts::class)->getStatusLabels();
	}

	/**
	 * @param string $status
	 * @return string
	 * @see VatIdCheckTexts::getStatusLabel()
	 */
	public static function getStatusLabel($status) {
		return Cbx::get(VatIdCheckTexts::class)->getStatusLabel((string) $status);
	}

	/**
	 * @param object|null $check The record of a check
	 * @return string
	 * @see VatIdCheckTexts::getCustomerMessage()
	 */
	public static function getCustomerMessage($check) {
		return Cbx::get(VatIdCheckTexts::class)->getCustomerMessage(is_object($check) ? VatIdCheck::fromRecord($check) : NULL);
	}

}
