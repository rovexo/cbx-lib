<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Pricing\Tax\DocumentTaxTreatments;
use Rovexo\CbxCore\Pricing\Tax\TaxTreatment;
use Rovexo\CbxCore\Pricing\Tax\TaxTreatmentRules;
use Rovexo\CbxCore\Pricing\Tax\TaxTreatments;
use Rovexo\CbxCore\Pricing\Tax\VatIdFormat;

/**
 * ConfigboxTaxTreatment - the name from before the namespaces. Every method forwards to a service of
 * Rovexo\CbxCore\Pricing\Tax; new code asks for that:
 *
 *   TaxTreatments          whether a customer pays VAT and why, as things are now (forCustomer(), forPlace(),
 *                          storeAppliesEuRules(), kindLabels())
 *   DocumentTaxTreatments  how a document was taxed, and the recording (forClassicOrder(), forQuote(), forSalesOrder(),
 *                          recordForClassicOrder(), getDocumentColumns(), writeDocumentColumns(), getCustomerVatId())
 *   TaxTreatmentRules      the EU rules themselves, nothing looked up (isEuCountry(), decide())
 *   VatIdFormat            how a VAT ID is written (normalize(), isWellFormed(), prefixForCountry())
 *
 * What callers always passed (numbers as text, NULL) is cast here, and a treatment goes out as the plain record it
 * always was - {kind, exempt, label, noteKey, note, buyerVatId, sellerVatId, deliveryCountryCode, storeCountryCode,
 * euRules, vatIdCheck, exemption, exemptTaxes, taxationCountryCode, oss} - a new one for each call, which the caller
 * may add to. New code gets a TaxTreatment, which keeps that record.
 *
 * @see docs/technical/com_configbox_tax_treatment.md
 * @see docs/internal/modernization/old-and-new-names.md
 */
class ConfigboxTaxTreatment {

	/** Marks a class that only forwards */
	const CBX_FACADE = true;

	const DOMESTIC        = TaxTreatment::DOMESTIC;
	const INTRA_EU_EXEMPT = TaxTreatment::INTRA_EU_EXEMPT;
	const EXPORT_EXEMPT   = TaxTreatment::EXPORT_EXEMPT;
	const STANDARD        = TaxTreatment::STANDARD;
	/** Store outside the EU (or a classic order from before 3.8.180): VAT-free by the countries' flags. */
	const EXEMPT          = TaxTreatment::EXEMPT;
	/** The customer (or their group) holds a tax exemption for all taxes (ConfigboxTaxExemption) - since 3.8.407. */
	const CUSTOMER_EXEMPT = TaxTreatment::CUSTOMER_EXEMPT;

	/** The EU member states (ISO 3166 alpha-2), plus XI - Northern Ireland, inside the EU's VAT rules for goods. */
	const EU_COUNTRIES = TaxTreatmentRules::EU_COUNTRIES;

	/** The shape of a VAT ID after its prefix, per prefix (as published for VIES). */
	const VAT_ID_PATTERNS = VatIdFormat::PATTERNS;

	/**
	 * A customer or order address record as it is now.
	 *
	 * @param object   $userRecord shipping_country_id, billing_country_id, vat_number, shipping_postal_code
	 * @param int|null $storeId    The store whose company country is the seller's (the current one if null)
	 * @param int|null $orderId    Read the order's frozen copies of the countries (classic orders)
	 * @return object The record
	 * @see TaxTreatments::forCustomer()
	 */
	public static function forCustomer($userRecord, $storeId = null, $orderId = null) {
		// What is no record (NULL, FALSE) has no fields to read: nobody, as before
		return Cbx::get(TaxTreatments::class)->forCustomer(is_object($userRecord) ? $userRecord : NULL, $storeId ? (int) $storeId : NULL, $orderId ? (int) $orderId : NULL)->record;
	}

	/**
	 * @param int    $countryId
	 * @param string $vatId
	 * @return object The record
	 * @see TaxTreatments::forPlace()
	 */
	public static function forPlace($countryId, $vatId) {
		return Cbx::get(TaxTreatments::class)->forPlace((int) $countryId, (string) $vatId)->record;
	}

	/**
	 * A classic order as it was placed.
	 *
	 * @param int $orderId
	 * @return object The record
	 * @see DocumentTaxTreatments::forClassicOrder()
	 */
	public static function forOrder($orderId) {
		return Cbx::get(DocumentTaxTreatments::class)->forClassicOrder((int) $orderId)->record;
	}

	/**
	 * Decides a classic order's treatment from its address and records it.
	 *
	 * @param int    $orderId
	 * @param object $orderAddress
	 * @return object The record
	 * @see DocumentTaxTreatments::recordForClassicOrder()
	 */
	public static function recordForOrder($orderId, $orderAddress) {
		return Cbx::get(DocumentTaxTreatments::class)->recordForClassicOrder((int) $orderId, is_object($orderAddress) ? $orderAddress : NULL)->record;
	}

	/**
	 * A Commerce 2 quote as it was frozen.
	 * @param int $quoteId
	 * @return object The record
	 * @see DocumentTaxTreatments::forQuote()
	 */
	public static function forQuote($quoteId) {
		return Cbx::get(DocumentTaxTreatments::class)->forQuote((int) $quoteId)->record;
	}

	/**
	 * A Commerce 2 order as it was frozen.
	 * @param int $orderId
	 * @return object The record
	 * @see DocumentTaxTreatments::forSalesOrder()
	 */
	public static function forSalesOrder($orderId) {
		return Cbx::get(DocumentTaxTreatments::class)->forSalesOrder((int) $orderId)->record;
	}

	/**
	 * @param int|null $storeId
	 * @return bool
	 * @see TaxTreatments::storeAppliesEuRules()
	 */
	public static function storeAppliesEuRules($storeId = null) {
		return Cbx::get(TaxTreatments::class)->storeAppliesEuRules($storeId ? (int) $storeId : NULL);
	}

	/**
	 * @param string $vatId
	 * @return bool
	 * @see VatIdFormat::isWellFormed()
	 */
	public static function isWellFormedVatId($vatId) {
		return Cbx::get(VatIdFormat::class)->isWellFormed((string) $vatId);
	}

	/**
	 * @param string $vatId
	 * @return string
	 * @see VatIdFormat::normalize()
	 */
	public static function normalizeVatId($vatId) {
		return Cbx::get(VatIdFormat::class)->normalize((string) $vatId);
	}

	/**
	 * @param string $countryCode
	 * @return string
	 * @see VatIdFormat::prefixForCountry()
	 */
	public static function vatPrefixForCountry($countryCode) {
		// Greece is the text GR alone; anything else went out as text, as it came
		return is_string($countryCode) ? Cbx::get(VatIdFormat::class)->prefixForCountry($countryCode) : (string) $countryCode;
	}

	/**
	 * @param string $countryCode ISO alpha-2 (XI for Northern Ireland)
	 * @return bool
	 * @see TaxTreatmentRules::isEuCountry()
	 */
	public static function isEuCountry($countryCode) {
		// A code is a text: what is none was never a member state
		return is_string($countryCode) && Cbx::get(TaxTreatmentRules::class)->isEuCountry($countryCode);
	}

	/**
	 * @return string[]
	 * @see TaxTreatments::kindLabels()
	 */
	public static function kindLabels() {
		return Cbx::get(TaxTreatments::class)->kindLabels();
	}

	/**
	 * @param object $treatment The record
	 * @param string $table #__cbx_quote, #__cbx_order or #__cbx_classic_order_records
	 * @return array column => value
	 * @see DocumentTaxTreatments::getDocumentColumns()
	 */
	public static function getDocumentColumns($treatment, $table) {
		// Read anew from the record: callers change it after it was made
		return Cbx::get(DocumentTaxTreatments::class)->getDocumentColumns(TaxTreatment::fromRecord(is_object($treatment) ? $treatment : new stdClass()), (string) $table);
	}

	/**
	 * @param object $treatment The record
	 * @param string $table
	 * @param int    $docId
	 * @see DocumentTaxTreatments::writeDocumentColumns()
	 */
	public static function writeDocumentColumns($treatment, $table, $docId) {
		Cbx::get(DocumentTaxTreatments::class)->writeDocumentColumns(TaxTreatment::fromRecord(is_object($treatment) ? $treatment : new stdClass()), (string) $table, (int) $docId);
	}

	/**
	 * @param int $partyId #__cbx_party id of the document's customer
	 * @return string '' when there is none
	 * @see DocumentTaxTreatments::getCustomerVatId()
	 */
	public static function getCustomerVatId($partyId) {
		return Cbx::get(DocumentTaxTreatments::class)->getCustomerVatId((int) $partyId);
	}

	/**
	 * The order rule before 3.8.180.
	 *
	 * @param object   $userRecord
	 * @param int|null $orderId
	 * @return bool
	 * @see TaxTreatments::isVatFreeByOldOrderRule()
	 */
	public static function legacyIsVatFree($userRecord, $orderId = null) {
		return Cbx::get(TaxTreatments::class)->isVatFreeByOldOrderRule(is_object($userRecord) ? $userRecord : NULL, $orderId ? (int) $orderId : NULL);
	}

}
