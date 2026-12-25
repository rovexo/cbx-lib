<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxTaxTreatment - the ONE place that decides whether a customer pays VAT, and why.
 *
 * Every channel asks it: the product and cart prices (ConfigboxPrices::getTaxRateForPlace()), the classic
 * order (ConfigboxUserHelper::isVatFree(), ConfigboxModelOrderrecord), delivery and payment fees
 * (ConfigboxUserHelper::getTaxRate()), Commerce 2 quotes and orders (Commerce2FreezeService) and the
 * documents that print the exemption note.
 *
 * Rules for a store whose company country (Store Information) is an EU member state - goods, which is
 * what a configurator sells:
 *
 *   domestic         The goods are delivered in the seller's own country: VAT, VAT ID or not.
 *   intra_eu_exempt  Delivered to ANOTHER member state, to a buyer with a VAT ID of a member state other
 *                    than the seller's, matching the buyer's country (Greece: EL; Northern Ireland: XI).
 *                    VAT-free intra-Community supply, Article 138 Directive 2006/112/EC. The invoice
 *                    carries both VAT IDs and the exemption note.
 *   export_exempt    Delivered outside the EU (Switzerland, Norway, Great Britain ...): VAT-free export,
 *                    Article 146 Directive 2006/112/EC, VAT ID or not.
 *   standard         Delivered to another member state without a usable VAT ID (a consumer, or an ID
 *                    whose prefix does not match the buyer's country): VAT. The rate is the tax class's
 *                    rate for the delivery country where the class has one, its default rate otherwise.
 *
 * The DELIVERY country decides (billing country when there is no delivery address). EU membership comes
 * from the ISO codes below, not from the countries' "In EU VAT area" / "VAT free" flags - the shipped
 * country list has those wrong for several countries (Germany outside, Switzerland inside ...).
 *
 * A store outside the EU, or one without a company country, keeps the rules it had before 3.8.180,
 * which read those two flags (kind 'exempt' or 'standard') - but a VAT ID never exempts a delivery in the
 * store's own country (isVatFreeByFlags()). Classic orders placed before 3.8.180 keep the treatment they
 * were placed with (cbcheckout_order_records.tax_treatment is NULL for them).
 *
 * The VAT ID is checked for its country prefix and its shape here. An intra-Community exemption needs more: a VIES
 * answer that the ID is valid (ConfigboxVatIdValidation::forExemption() - a stored answer while it is young enough,
 * else a check now). decide() is told whether the answer allows the exemption and stays free of lookups; the
 * answer goes with the result as vatIdCheck. Only a delivery that would be VAT-free with a valid ID is checked.
 *
 * API - each returns the same object (see build()):
 *   forCustomer($userRecord, $storeId = null)  a customer or order address record, as it is now
 *   forPlace($countryId, $vatId)               the price path: delivery country and VAT ID only
 *   forOrder($orderId)                          a classic order, as it was placed
 *   forQuote($quoteId) / forSalesOrder($orderId) a Commerce 2 document, as it was frozen
 *
 * @see docs/technical/com_configbox_tax_treatment.md
 */
class ConfigboxTaxTreatment {

	const DOMESTIC        = 'domestic';
	const INTRA_EU_EXEMPT = 'intra_eu_exempt';
	const EXPORT_EXEMPT   = 'export_exempt';
	const STANDARD        = 'standard';
	/** Store outside the EU (or a classic order from before 3.8.180): VAT-free by the countries' flags. */
	const EXEMPT          = 'exempt';
	/** The customer (or their group) holds a tax exemption for all taxes (ConfigboxTaxExemption) - since 3.8.407. */
	const CUSTOMER_EXEMPT = 'customer_exempt';

	/** The EU member states (ISO 3166 alpha-2), plus XI - Northern Ireland, inside the EU's VAT rules for goods. */
	const EU_COUNTRIES = array(
		'AT', 'BE', 'BG', 'HR', 'CY', 'CZ', 'DK', 'EE', 'FI', 'FR', 'DE', 'GR', 'HU', 'IE', 'IT', 'LV', 'LT',
		'LU', 'MT', 'NL', 'PL', 'PT', 'RO', 'SK', 'SI', 'ES', 'SE', 'XI',
	);

	/** The shape of a VAT ID after its prefix, per prefix (as published for VIES). */
	const VAT_ID_PATTERNS = array(
		'AT' => 'U\d{8}', 'BE' => '[01]\d{9}', 'BG' => '\d{9,10}', 'HR' => '\d{11}', 'CY' => '\d{8}[A-Z]',
		'CZ' => '\d{8,10}', 'DK' => '\d{8}', 'EE' => '\d{9}', 'FI' => '\d{8}', 'FR' => '[0-9A-HJ-NP-Z]{2}\d{9}',
		'DE' => '\d{9}', 'EL' => '\d{9}', 'HU' => '\d{8}', 'IE' => '(\d{7}[A-W][A-IW]?|\d[A-Z+*]\d{5}[A-W])',
		'IT' => '\d{11}', 'LV' => '\d{11}', 'LT' => '(\d{9}|\d{12})', 'LU' => '\d{8}', 'MT' => '\d{8}',
		'NL' => '\d{9}B\d{2}', 'PL' => '\d{10}', 'PT' => '\d{9}', 'RO' => '\d{2,10}', 'SK' => '\d{10}',
		'SI' => '\d{8}', 'ES' => '[0-9A-Z]\d{7}[0-9A-Z]', 'SE' => '\d{12}', 'XI' => '(\d{9}|\d{12}|GD\d{3}|HA\d{3})',
	);

	/**
	 * A customer or order address record as it is now.
	 *
	 * @param object   $userRecord shipping_country_id, billing_country_id, vat_number, shipping_postal_code
	 * @param int|null $storeId    The store whose company country is the seller's (the current one if null)
	 * @param int|null $orderId    Read the order's frozen copies of the countries (classic orders)
	 * @return object see build()
	 */
	public static function forCustomer($userRecord, $storeId = null, $orderId = null) {

		$vatId = isset($userRecord->vat_number) ? (string) $userRecord->vat_number : '';
		$deliveryCountryId = !empty($userRecord->shipping_country_id) ? (int) $userRecord->shipping_country_id : 0;
		$billingCountryId = !empty($userRecord->billing_country_id) ? (int) $userRecord->billing_country_id : 0;

		$delivery = self::country($deliveryCountryId ?: $billingCountryId, $orderId);
		$billing = self::country($billingCountryId ?: $deliveryCountryId, $orderId);

		$deliveryCode = self::countryCode($delivery, isset($userRecord->shipping_postal_code) ? $userRecord->shipping_postal_code : '');
		$billingCode = self::countryCode($billing, isset($userRecord->billing_postal_code) ? $userRecord->billing_postal_code : '');

		$store = self::store($storeId);
		$storeCode = self::countryCode(self::country($store ? (int) $store->country_id : 0, null), $store ? (string) $store->shopzipcode : '');

		$vatIdCheck = null;
		if (!self::isEuCountry($storeCode)) {
			$kind = self::isVatFreeByFlags($userRecord, $store, $orderId) ? self::EXEMPT : self::STANDARD;
		}
		else {
			$kind = self::decideWithVatIdCheck($storeCode, $deliveryCode, $billingCode, $vatId, $vatIdCheck);
		}

		// A customer with a tax exemption (resale certificate ...) for this place - their own, else their group's
		$exemption = null;
		if (!in_array($kind, array(self::INTRA_EU_EXEMPT, self::EXPORT_EXEMPT, self::EXEMPT), true)) {
			$deliveryStateId = !empty($userRecord->shipping_country_id) ? (int) (isset($userRecord->shipping_state_id) ? $userRecord->shipping_state_id : 0) : (int) (isset($userRecord->billing_state_id) ? $userRecord->billing_state_id : 0);
			$exemption = ConfigboxTaxExemption::find(isset($userRecord->id) ? (int) $userRecord->id : 0, isset($userRecord->group_id) ? (int) $userRecord->group_id : 0, $deliveryCode, $deliveryStateId);
			if ($exemption && $exemption->scopeTaxes === ConfigboxTaxExemption::SCOPE_ALL) {
				$kind = self::CUSTOMER_EXEMPT;
			}
		}

		$result = self::build($kind, $vatId, $store, $deliveryCode, $storeCode, $exemption);
		$result->vatIdCheck = $vatIdCheck;

		KenedoObserver::triggerEvent('onConfigboxDecideTaxTreatment', array(&$result, $userRecord, $store));
		return $result;
	}

	/**
	 * The price path's question: the delivery country and the VAT ID, nothing else known. The buyer is
	 * taken to be established in the delivery country.
	 *
	 * @param int    $countryId
	 * @param string $vatId
	 * @return object see build()
	 */
	public static function forPlace($countryId, $vatId) {

		$store = self::store(null);
		$storeCode = self::countryCode(self::country($store ? (int) $store->country_id : 0, null), $store ? (string) $store->shopzipcode : '');
		$countryCode = self::countryCode(self::country((int) $countryId, null), '');

		if (!self::isEuCountry($storeCode)) {
			$kind = self::legacyPriceIsVatFree((int) $countryId, (string) $vatId, $store) ? self::EXEMPT : self::STANDARD;
			return self::build($kind, (string) $vatId, $store, $countryCode, $storeCode);
		}
		$vatIdCheck = null;

		$kind = self::decideWithVatIdCheck($storeCode, $countryCode, $countryCode, (string) $vatId, $vatIdCheck);
		$result = self::build($kind, (string) $vatId, $store, $countryCode, $storeCode);
		$result->vatIdCheck = $vatIdCheck;
		return $result;
	}

	/**
	 * A classic order as it was placed: the treatment recorded with its address. Orders from before
	 * 3.8.180 have none recorded and keep the old rule, so their totals never change.
	 *
	 * @param int $orderId
	 * @return object see build()
	 */
	public static function forOrder($orderId) {

		$orderId = (int) $orderId;
		$address = ConfigboxUserHelper::getOrderAddress($orderId, false, false);
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `store_id`, `tax_treatment` FROM `#__cbcheckout_order_records` WHERE `id` = :id", array('id' => $orderId));
		$row = $db->loadObject();

		$storeId = ($row && $row->store_id) ? (int) $row->store_id : null;
		$store = self::store($storeId);
		$vatId = ($address && isset($address->vat_number)) ? (string) $address->vat_number : '';
		$storeCode = $store ? self::countryCode(self::country((int) $store->country_id, null), (string) $store->shopzipcode) : '';
		$deliveryCode = '';
		if ($address) {
			$deliveryCountryId = !empty($address->shipping_country_id) ? (int) $address->shipping_country_id : (int) $address->billing_country_id;
			$deliveryCode = self::countryCode(self::country($deliveryCountryId, $orderId), isset($address->shipping_postal_code) ? $address->shipping_postal_code : '');
		}

		if ($row && $row->tax_treatment !== null && $row->tax_treatment !== '') {
			$result = self::build((string) $row->tax_treatment, $vatId, $store, $deliveryCode, $storeCode);
			$result->vatIdCheck = ConfigboxVatIdValidation::getDocumentCheck('classic', $orderId);
			self::applyRecorded($result, '#__cbcheckout_order_records', $orderId);
			return $result;
		}

		if (!$address) {
			return self::build(self::STANDARD, '', $store, '', $storeCode);
		}

		$kind = self::legacyIsVatFree($address, $orderId) ? self::EXEMPT : self::STANDARD;
		return self::build($kind, $vatId, $store, $deliveryCode, $storeCode);
	}

	/**
	 * Decides a classic order's treatment from its address and records it (called whenever the order's
	 * address is stored - at checkout, and when a customer signs in with an order in the session).
	 *
	 * An order that has left the checkout as 'exempt' keeps the rule it was placed with, so storing its
	 * address again does not change its total.
	 *
	 * @param int    $orderId
	 * @param object $orderAddress
	 * @return object see build()
	 */
	public static function recordForOrder($orderId, $orderAddress) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `store_id`, `status`, `tax_treatment` FROM `#__cbcheckout_order_records` WHERE `id` = :id", array('id' => (int) $orderId));
		$row = $db->loadObject();
		$treatment = self::forCustomer($orderAddress, ($row && $row->store_id) ? (int) $row->store_id : null, (int) $orderId);

		// 'exempt' is only ever recorded for a store outside the EU
		if ($row && $row->tax_treatment === self::EXEMPT && !$treatment->euRules && !$treatment->exempt
			&& !self::isOpenCheckout($row->status) && self::legacyIsVatFree($orderAddress, (int) $orderId)) {
			return self::forOrder($orderId);
		}

		$db->setPreparedQuery("UPDATE `#__cbcheckout_order_records` SET `tax_treatment` = :kind WHERE `id` = :id",
			array('kind' => $treatment->kind, 'id' => (int) $orderId));
		$db->query();
		// Where it is taxed, the One-Stop Shop, the exemption (3.8.406 / 3.8.407)
		self::writeDocumentColumns($treatment, '#__cbcheckout_order_records', (int) $orderId);
		// The VAT ID check the treatment was decided with, kept with the order (ConfigboxVatIdValidation)
		ConfigboxVatIdValidation::recordOnDocument('classic', (int) $orderId, $treatment);
		return $treatment;
	}

	/**
	 * A Commerce 2 quote as it was frozen.
	 * @param int $quoteId
	 * @return object see build()
	 */
	public static function forQuote($quoteId) {
		return self::forDocument('#__cbx_quote', (int) $quoteId);
	}

	/**
	 * A Commerce 2 order as it was frozen.
	 * @param int $orderId
	 * @return object see build()
	 */
	public static function forSalesOrder($orderId) {
		return self::forDocument('#__cbx_order', (int) $orderId);
	}

	/**
	 * Whether the store's company country is an EU member state - the EU rules apply only then.
	 * @param int|null $storeId
	 * @return bool
	 */
	public static function storeAppliesEuRules($storeId = null) {
		$store = self::store($storeId);
		return $store ? self::isEuCountry(self::countryCode(self::country((int) $store->country_id, null), (string) $store->shopzipcode)) : false;
	}

	/**
	 * Whether a VAT ID is shaped right for its prefix (EL for Greece, XI for Northern Ireland).
	 * @param string $vatId
	 * @return bool
	 */
	public static function isWellFormedVatId($vatId) {
		$vatId = self::normalizeVatId($vatId);
		$prefix = substr($vatId, 0, 2);
		if (!isset(self::VAT_ID_PATTERNS[$prefix])) {
			return false;
		}
		return (bool) preg_match('/^'.self::VAT_ID_PATTERNS[$prefix].'$/', substr($vatId, 2));
	}

	/**
	 * Spaces, dots and dashes out, upper case.
	 * @param string $vatId
	 * @return string
	 */
	public static function normalizeVatId($vatId) {
		return strtoupper(preg_replace('/[\s.\-]/', '', (string) $vatId));
	}

	/**
	 * The VAT ID prefix a country's IDs carry: the ISO code, except Greece (EL).
	 * @param string $countryCode
	 * @return string
	 */
	public static function vatPrefixForCountry($countryCode) {
		return ($countryCode === 'GR') ? 'EL' : (string) $countryCode;
	}

	/**
	 * @param string $countryCode ISO alpha-2 (XI for Northern Ireland)
	 * @return bool
	 */
	public static function isEuCountry($countryCode) {
		return ($countryCode !== '' && in_array($countryCode, self::EU_COUNTRIES, true));
	}

	/**
	 * The kinds with their admin labels.
	 * @return string[]
	 */
	public static function kindLabels() {
		return array(
			self::DOMESTIC        => KText::_('TAX_TREATMENT_DOMESTIC', 'Domestic sale - VAT charged'),
			self::INTRA_EU_EXEMPT => KText::_('TAX_TREATMENT_INTRA_EU_EXEMPT', 'Intra-Community supply - VAT-free'),
			self::EXPORT_EXEMPT   => KText::_('TAX_TREATMENT_EXPORT_EXEMPT', 'Export outside the EU - VAT-free'),
			self::STANDARD        => KText::_('TAX_TREATMENT_STANDARD', 'VAT charged'),
			self::EXEMPT          => KText::_('TAX_TREATMENT_EXEMPT', 'VAT-free by the country settings'),
			self::CUSTOMER_EXEMPT => KText::_('TAX_TREATMENT_CUSTOMER_EXEMPT', 'Tax-exempt customer - no tax'),
		);
	}

	// ------------------------------------------------------------------------------------------------

	/**
	 * decide(), and for a delivery that would be an intra-Community supply the VIES answer for the VAT ID - checked
	 * now when there is no young enough one (ConfigboxVatIdValidation::forExemption()).
	 *
	 * @param string      $storeCode
	 * @param string      $deliveryCode
	 * @param string      $billingCode
	 * @param string      $vatId
	 * @param object|null $vatIdCheck  Set to the check (ConfigboxVatIdValidation::describe()), null when none was needed
	 * @return string the kind
	 */
	protected static function decideWithVatIdCheck($storeCode, $deliveryCode, $billingCode, $vatId, &$vatIdCheck) {
		$vatIdCheck = null;
		$kind = self::decide($storeCode, $deliveryCode, $billingCode, $vatId, true);
		if ($kind !== self::INTRA_EU_EXEMPT) {
			return $kind;
		}
		// Switched off (Settings, Legal and tax: "VAT-free sales to businesses in other EU countries"): every EU
		// business pays VAT like a consumer, and no VIES check is made
		if (!ConfigboxComplianceRules::isFeatureOn('eu_b2b_exemption')) {
			return self::STANDARD;
		}
		$vatIdCheck = ConfigboxVatIdValidation::forExemption($vatId);
		return self::decide($storeCode, $deliveryCode, $billingCode, $vatId, $vatIdCheck->accepted);
	}

	/**
	 * The EU rules, for a seller in an EU member state.
	 *
	 * @param bool $vatIdAccepted Whether the VAT ID's check allows an intra-Community exemption (valid, or not
	 *                            verified under the policy "accept and flag") - the caller asks, this stays pure
	 */
	protected static function decide($storeCode, $deliveryCode, $billingCode, $vatId, $vatIdAccepted) {

		if ($deliveryCode === '') {
			return self::STANDARD;
		}
		if ($deliveryCode === $storeCode) {
			return self::DOMESTIC;
		}
		if (!self::isEuCountry($deliveryCode)) {
			return self::EXPORT_EXEMPT;
		}

		$vatId = self::normalizeVatId($vatId);
		if ($vatId === '' || !self::isWellFormedVatId($vatId)) {
			return self::STANDARD;
		}

		$prefix = substr($vatId, 0, 2);
		// The buyer's VAT ID must be of the buyer's country - and that must not be the seller's.
		$buyerCode = ($billingCode !== '') ? $billingCode : $deliveryCode;
		if ($prefix !== self::vatPrefixForCountry($buyerCode) || $prefix === self::vatPrefixForCountry($storeCode) || !self::isEuCountry($buyerCode)) {
			return self::STANDARD;
		}

		// Not confirmed by VIES: VAT is charged
		if (!$vatIdAccepted) {
			return self::STANDARD;
		}

		return self::INTRA_EU_EXEMPT;
	}

	/**
	 * The answer every API returns.
	 *
	 * kind          domestic | intra_eu_exempt | export_exempt | standard | exempt
	 * exempt        true for the VAT-free kinds
	 * label         the kind in words, for the back office
	 * noteKey/note  the exemption note documents print ('' where none is due)
	 * buyerVatId    the customer's VAT ID, normalized ('' if none)
	 * sellerVatId   the store's VAT ID (Store Information)
	 * deliveryCountryCode, storeCountryCode  ISO alpha-2 (XI for Northern Ireland), '' if unknown
	 * euRules       whether the EU rules applied (false: store outside the EU, or an older order)
	 * vatIdCheck    the VIES check of the VAT ID (ConfigboxVatIdValidation::describe()) where the decision needed one,
	 *               or the one a document was made with; null otherwise
	 */
	protected static function build($kind, $vatId, $store, $deliveryCode, $storeCode, $exemption = null) {

		$labels = self::kindLabels();
		$labels[''] = '';
		if (!isset($labels[$kind])) {
			$kind = self::STANDARD;
		}

		$noteKey = '';
		$note = '';
		if ($kind === self::INTRA_EU_EXEMPT) {
			$noteKey = 'TAX_TREATMENT_NOTE_INTRA_EU';
			$note = KText::_($noteKey, 'VAT-free intra-Community supply of goods according to Article 138 of Directive 2006/112/EC. The customer accounts for the VAT on the acquisition.');
		}
		elseif ($kind === self::EXPORT_EXEMPT) {
			$noteKey = 'TAX_TREATMENT_NOTE_EXPORT';
			$note = KText::_($noteKey, 'VAT-free export delivery according to Article 146 of Directive 2006/112/EC.');
		}
		elseif ($exemption) {
			$noteKey = ($exemption->scopeTaxes === ConfigboxTaxExemption::SCOPE_SECONDARY) ? 'TAX_EXEMPTION_NOTE_SECONDARY' : 'TAX_EXEMPTION_NOTE_ALL';
			$note = $exemption->note;
		}

		$result = new stdClass();
		$result->kind = $kind;
		$result->exempt = in_array($kind, array(self::INTRA_EU_EXEMPT, self::EXPORT_EXEMPT, self::EXEMPT, self::CUSTOMER_EXEMPT), true);
		$result->label = $labels[$kind];
		$result->noteKey = $noteKey;
		$result->note = $note;
		$result->buyerVatId = self::normalizeVatId($vatId);
		$result->sellerVatId = $store ? trim((string) $store->shopuid) : '';
		$result->deliveryCountryCode = (string) $deliveryCode;
		$result->storeCountryCode = (string) $storeCode;
		$result->euRules = in_array($kind, array(self::DOMESTIC, self::INTRA_EU_EXEMPT, self::EXPORT_EXEMPT), true) || (in_array($kind, array(self::STANDARD, self::CUSTOMER_EXEMPT), true) && self::isEuCountry($storeCode));
		$result->vatIdCheck = null;
		// The customer's tax exemption (ConfigboxTaxExemption::describe()), and the taxes it spares them when not all
		$result->exemption = $exemption;
		$result->exemptTaxes = ($exemption && $exemption->scopeTaxes === ConfigboxTaxExemption::SCOPE_SECONDARY && !$result->exempt) ? array(ConfigboxTaxRates::SECONDARY) : array();
		// Whose rate it pays (ConfigboxOss): the seller's country, the delivery country - '' where no tax is due
		$result->taxationCountryCode = ConfigboxOss::taxationCountry($kind, (string) $storeCode, (string) $deliveryCode, $result->euRules);
		// Taxed at another member state's rate under the One-Stop Shop (declared in the OSS return)
		$result->oss = ($kind === self::STANDARD && $result->euRules && $result->taxationCountryCode !== ''
			&& $result->taxationCountryCode !== (string) $storeCode && ConfigboxOss::isDistanceSale((string) $storeCode, (string) $deliveryCode)
			&& ConfigboxOss::getMode() !== ConfigboxOss::MODE_OFF);
		return $result;
	}

	/**
	 * The columns a document records the treatment's place of taxation and exemption in (3.8.406 / 3.8.407):
	 * taxation_country, delivery_country, oss_scheme, tax_exemption_id, tax_exemption_ref. Only the ones the table has.
	 *
	 * @param object $treatment
	 * @param string $table #__cbx_quote, #__cbx_order or #__cbcheckout_order_records
	 * @return array column => value
	 */
	public static function getDocumentColumns($treatment, $table) {

		$columns = array();

		if (ConfigboxUpdateHelper::tableFieldExists($table, 'taxation_country')) {
			$columns['taxation_country'] = !empty($treatment->taxationCountryCode) ? (string) $treatment->taxationCountryCode : null;
			$columns['delivery_country'] = !empty($treatment->deliveryCountryCode) ? (string) $treatment->deliveryCountryCode : null;
			$columns['oss_scheme'] = !empty($treatment->oss) ? 1 : 0;
		}

		if (ConfigboxUpdateHelper::tableFieldExists($table, 'tax_exemption_id')) {
			$columns['tax_exemption_id'] = !empty($treatment->exemption) ? (int) $treatment->exemption->id : null;
			$columns['tax_exemption_ref'] = !empty($treatment->exemption) ? mb_substr((string) $treatment->exemption->certificateNumber, 0, 255) : null;
		}

		return $columns;
	}

	/**
	 * Writes getDocumentColumns() to a document - NULLs included (an exemption that no longer applies is cleared).
	 *
	 * @param object $treatment
	 * @param string $table
	 * @param int    $docId
	 */
	public static function writeDocumentColumns($treatment, $table, $docId) {
		$columns = self::getDocumentColumns($treatment, $table);
		if (!$columns) {
			return;
		}
		$sets = array();
		$params = array('docId' => (int) $docId);
		foreach ($columns as $column => $value) {
			$sets[] = '`'.$column.'` = :'.$column;
			$params[$column] = $value;
		}
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `".$table."` SET ".implode(', ', $sets)." WHERE `id` = :docId", $params);
		$db->query();
	}

	/**
	 * A treatment read back from a document: the place of taxation and the exemption as they were recorded.
	 *
	 * @param object $result build()'s answer
	 * @param string $table
	 * @param int    $docId
	 */
	protected static function applyRecorded($result, $table, $docId) {

		if (!ConfigboxUpdateHelper::tableFieldExists($table, 'taxation_country')) {
			return;
		}

		$withExemption = ConfigboxUpdateHelper::tableFieldExists($table, 'tax_exemption_id');
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `taxation_country`, `oss_scheme`".($withExemption ? ", `tax_exemption_id`, `tax_exemption_ref`" : "")." FROM `".$table."` WHERE `id` = :id", array('id' => (int) $docId));
		$row = $db->loadObject();

		if (!$row) {
			return;
		}

		if ($row->taxation_country !== null) {
			$result->taxationCountryCode = (string) $row->taxation_country;
			$result->oss = (bool) $row->oss_scheme;
		}
		elseif (!$result->exempt) {
			// A document from before 3.8.406 was taxed at its delivery country's rate, whatever the One-Stop Shop
			// setting is today
			$result->taxationCountryCode = (string) $result->deliveryCountryCode;
			$result->oss = false;
		}

		if ($withExemption && !empty($row->tax_exemption_ref)) {
			$exemption = ConfigboxTaxExemption::get((int) $row->tax_exemption_id);
			if (!$exemption) {
				$exemption = (object) array('id' => (int) $row->tax_exemption_id, 'certificateNumber' => (string) $row->tax_exemption_ref, 'type' => '', 'typeLabel' => '',
					'reason' => '', 'region' => '', 'validFrom' => null, 'expiresOn' => null, 'scopeTaxes' => ($result->kind === self::CUSTOMER_EXEMPT) ? ConfigboxTaxExemption::SCOPE_ALL : ConfigboxTaxExemption::SCOPE_SECONDARY);
			}
			// The certificate number as it was when the document was made
			$exemption->certificateNumber = (string) $row->tax_exemption_ref;
			$exemption->note = ConfigboxTaxExemption::noteFor($exemption->certificateNumber, $exemption->typeLabel, $exemption->region, $exemption->scopeTaxes);
			$result->exemption = $exemption;
			$result->exemptTaxes = ($exemption->scopeTaxes === ConfigboxTaxExemption::SCOPE_SECONDARY && !$result->exempt) ? array(ConfigboxTaxRates::SECONDARY) : array();
			if ($result->note === '') {
				$result->noteKey = ($exemption->scopeTaxes === ConfigboxTaxExemption::SCOPE_SECONDARY) ? 'TAX_EXEMPTION_NOTE_SECONDARY' : 'TAX_EXEMPTION_NOTE_ALL';
				$result->note = $exemption->note;
			}
		}
	}

	protected static function forDocument($table, $docId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `tax_treatment`, `shipping_address_snapshot`, `billing_address_snapshot`, `customer_party_id` FROM `".$table."` WHERE `id` = :id",
			array('id' => $docId));
		$row = $db->loadObject();

		$store = self::store(null);
		$storeCode = $store ? self::countryCode(self::country((int) $store->country_id, null), (string) $store->shopzipcode) : '';
		// Documents frozen before 3.8.180 have nothing recorded: kind '' (label empty), never a guess
		$kind = ($row && $row->tax_treatment) ? (string) $row->tax_treatment : '';

		$vatId = '';
		$deliveryCode = '';
		foreach (array('shipping_address_snapshot', 'billing_address_snapshot') as $column) {
			$snapshot = ($row && $row->{$column}) ? json_decode($row->{$column}, true) : null;
			if (!is_array($snapshot)) {
				continue;
			}
			if ($vatId === '' && !empty($snapshot['tax_id'])) {
				$vatId = (string) $snapshot['tax_id'];
			}
			if ($deliveryCode === '' && !empty($snapshot['country_code'])) {
				$deliveryCode = strtoupper((string) $snapshot['country_code']);
				if ($deliveryCode === 'GB' && preg_match('/^\s*BT\d/i', (string) $snapshot['postal_code'])) {
					$deliveryCode = 'XI';
				}
			}
		}

		// No VAT ID on the addresses: the customer's own, else that of the company they buy for
		if ($vatId === '' && $row && $row->customer_party_id) {
			$vatId = self::getCustomerVatId((int) $row->customer_party_id);
		}

		$result = self::build($kind, $vatId, $store, $deliveryCode, $storeCode);
		$result->vatIdCheck = ConfigboxVatIdValidation::getDocumentCheck(($table === '#__cbx_quote') ? 'quote' : 'order', $docId);
		self::applyRecorded($result, $table, $docId);
		return $result;
	}

	/**
	 * The VAT ID a customer buys with, for a document whose addresses name none: their own, else the one of
	 * the company account they belong to. A company's order is placed by a person, and the VAT ID is kept on
	 * the company's record.
	 *
	 * @param int $partyId #__cbx_party id of the document's customer
	 * @return string '' when there is none
	 */
	public static function getCustomerVatId($partyId) {

		$membership = ConfigboxCommerce2Mandate::getMembership($partyId);
		$partyIds = array((int) $partyId, $membership ? (int) $membership->to_party_id : 0);

		$db = KenedoPlatform::getDb();
		foreach (array_filter($partyIds) as $id) {
			$db->setPreparedQuery("SELECT `tax_id` FROM `#__cbx_party` WHERE `id` = :id", array('id' => $id));
			$vatId = trim((string) $db->loadResult());
			if ($vatId !== '') {
				return $vatId;
			}
		}

		return '';
	}

	/**
	 * A country's ISO code for these rules: Great Britain with a BT postcode is Northern Ireland (XI).
	 */
	protected static function countryCode($country, $postalCode) {
		if (!$country || empty($country->country_2_code)) {
			return '';
		}
		$code = strtoupper(trim((string) $country->country_2_code));
		if ($code === 'GB' && preg_match('/^\s*BT\d/i', (string) $postalCode)) {
			return 'XI';
		}
		return $code;
	}

	protected static function country($countryId, $orderId) {
		if (!$countryId) {
			return null;
		}
		if ($orderId) {
			$country = ConfigboxCountryHelper::getOrderCountry($countryId, $orderId);
			if ($country) {
				return $country;
			}
		}
		return ConfigboxCountryHelper::getCountry($countryId);
	}

	protected static function store($storeId) {
		$store = ConfigboxStoreHelper::getStoreRecord($storeId ?: null);
		return $store ?: null;
	}

	/** Whether an order record of this status is still in the classic checkout, not placed yet. */
	protected static function isOpenCheckout($status) {
		$openStatus = KenedoObserver::triggerEvent('onConfigBoxGetStatusCodeForType', array('checked out'), true);
		return ($openStatus !== null && (int) $status === (int) $openStatus);
	}

	/**
	 * The rule for a store outside the EU: the countries' flags, as before 3.8.180 - except that a VAT ID
	 * exempts nobody whose goods are delivered in the store's own country. The price rule
	 * (legacyPriceIsVatFree()) always said so, the order rule did not: a customer saw the price with tax
	 * and got the order without. A store country flagged "VAT free" itself stays VAT-free.
	 *
	 * @param object      $userRecord as forCustomer()
	 * @param object|null $store
	 * @param int|null    $orderId
	 * @return bool
	 */
	protected static function isVatFreeByFlags($userRecord, $store, $orderId = null) {

		$deliveryCountryId = !empty($userRecord->shipping_country_id) ? (int) $userRecord->shipping_country_id : (int) $userRecord->billing_country_id;

		if ($store && (int) $store->country_id !== 0 && $deliveryCountryId === (int) $store->country_id) {
			$country = self::country($deliveryCountryId, $orderId);
			if ($country && !$country->vat_free) {
				return false;
			}
		}

		return self::legacyIsVatFree($userRecord, $orderId);
	}

	/**
	 * The order rule before 3.8.180, verbatim - for older classic orders, and what isVatFreeByFlags() asks for
	 * a store outside the EU. It exempts any customer with a VAT ID in the countries flagged as EU VAT area,
	 * the store's own country included - the bug 3.8.180 fixed for EU stores.
	 */
	public static function legacyIsVatFree($userRecord, $orderId = null) {

		if ($orderId) {
			$deliveryCountry = ConfigboxCountryHelper::getOrderCountry($userRecord->shipping_country_id, $orderId);
			$billingCountry = ConfigboxCountryHelper::getOrderCountry($userRecord->billing_country_id, $orderId);
		}
		else {
			$deliveryCountry = ConfigboxCountryHelper::getCountry($userRecord->shipping_country_id);
			$billingCountry = ConfigboxCountryHelper::getCountry($userRecord->billing_country_id);
		}

		$isVatFree = false;

		if ($billingCountry && $deliveryCountry) {
			if ($billingCountry->vat_free && $deliveryCountry->vat_free) {
				$isVatFree = true;
			}
			if ($billingCountry->in_eu_vat_area && $deliveryCountry->in_eu_vat_area && $userRecord->vat_number) {
				$isVatFree = true;
			}
			if ($billingCountry->in_eu_vat_area && $deliveryCountry->vat_free && $userRecord->vat_number) {
				$isVatFree = true;
			}
		}
		elseif ($billingCountry) {
			if ($billingCountry->vat_free) {
				$isVatFree = true;
			}
			if ($billingCountry->in_eu_vat_area && $userRecord->vat_number) {
				$isVatFree = true;
			}
		}

		return $isVatFree;
	}

	/**
	 * The price rule before 3.8.180 - for stores outside the EU. Its store-country exclusion missed a
	 * store country that came first in the list (array_search() returning 0); that is fixed.
	 */
	protected static function legacyPriceIsVatFree($countryId, $vatId, $store) {

		if (in_array($countryId, ConfigboxCacheHelper::getCountryIdsVatFree())) {
			return true;
		}

		if ($vatId) {
			$ids = ConfigboxCacheHelper::getCountryIdsEuVatArea();
			if ($store && $store->country_id) {
				$key = array_search($store->country_id, $ids);
				if ($key !== false) {
					unset($ids[$key]);
				}
			}
			if (in_array($countryId, $ids)) {
				return true;
			}
		}

		return false;
	}

}
