<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxCommerceEnums — the single source of truth for the Commerce 2 enum-like columns.
 *
 * Kenedo has no SQL-ENUM property type; enums are modelled as `dropdown` properties whose allowed values
 * live in a PHP `choices` map, and `KenedoProperty::check()` does NOT validate membership. So every
 * enum-style column in the `cbx_*` schema keeps its value list here, once, and:
 *   - the models feed the list into a `dropdown` property's `choices` (labels are translatable via KText),
 *   - the models reject out-of-set values in `prepareForStorage()` (a bad POST would otherwise store a
 *     garbage string; the columns are plain VARCHAR, not SQL ENUM, so it wouldn't even fatal),
 *   - list filters use exact match, not the default `LIKE '%value%'`.
 *
 * Each getter returns an ordered [value => label] map. `keys()` gives just the valid values for validation.
 *
 * @see docs/cb4-specs/com_configbox_commerce2_spec.md §0 (rule 5), §8
 */
class ConfigboxCommerceEnums {

	/** @return string[] the bare valid values for a given enum getter name */
	public static function keys($enumName) {
		$map = self::$enumName();
		return array_keys($map);
	}

	/** @return bool whether $value is a permitted member of the given enum */
	public static function isValid($enumName, $value) {
		return in_array($value, self::keys($enumName), true);
	}

	// --- Party --------------------------------------------------------------------------------------

	/** cbx_party.kind — a party is a person or an organization (Salesforce: Contact vs. Account). */
	public static function partyKind() {
		return array(
			'person'       => KText::_('COMMERCE2_PARTY_KIND_PERSON'),
			'organization' => KText::_('COMMERCE2_PARTY_KIND_ORGANIZATION'),
		);
	}

	/** cbx_party_relationship.relation — how a person relates to an organization. */
	public static function partyRelation() {
		return array(
			'works_at'   => KText::_('COMMERCE2_RELATION_WORKS_AT'),
			'contact_of' => KText::_('COMMERCE2_RELATION_CONTACT_OF'),
			'parent_of'  => KText::_('COMMERCE2_RELATION_PARENT_OF'),
		);
	}

	/** cbx_company.status - a sales partner company is active (`approved`) or paused. */
	public static function companyStatus() {
		return array(
			'approved'  => KText::_('COMMERCE2_PARTNER_STATUS_ACTIVE', 'Active'),
			'suspended' => KText::_('COMMERCE2_PARTNER_STATUS_SUSPENDED', 'Suspended'),
		);
	}

	/** cbx_company_user.status - where a person's request for a sales partner account stands. */
	public static function salesPartnerEmployeeStatus() {
		return array(
			'pending'  => KText::_('COMMERCE2_PARTNER_STATUS_PENDING', 'Waiting for approval'),
			'approved' => KText::_('COMMERCE2_PARTNER_STATUS_APPROVED', 'Approved'),
			'rejected' => KText::_('COMMERCE2_PARTNER_STATUS_REJECTED', 'Rejected'),
		);
	}

	/** cbx_company.pricing_mode - how this partner's quotes are priced. */
	public static function salesPartnerPricingMode() {
		return array(
			'inherit'    => self::globalSetting(self::quotePricingMode(), ConfigboxCommerce2Settings::get('quote_pricing_mode', 'auto')),
			'auto'       => KText::_('COMMERCE2_PRICING_MODE_AUTO', 'Automatic pricing'),
			'on_request' => KText::_('COMMERCE2_PRICING_MODE_ON_REQUEST', 'Manual pricing'),
		);
	}

	/**
	 * The choice that leaves a record on the store's setting, saying what that setting currently is -
	 * 'Global setting (Automatic pricing)'. Without the current value the choice sends its reader
	 * to Settings to find out what they are choosing.
	 *
	 * @param string[] $choices The setting's choices, by value
	 * @param string $current The store's current value
	 * @return string
	 */
	protected static function globalSetting($choices, $current) {
		if (!isset($choices[$current])) {
			return KText::_('COMMERCE2_GLOBAL_SETTING_PLAIN', 'Global setting');
		}
		return sprintf(KText::_('COMMERCE2_GLOBAL_SETTING', 'Global setting (%s)'), $choices[$current]);
	}

	/** The store setting - whether a sales partner's documents must name the customer they are for. */
	public static function customerDisclosure() {
		return array(
			'required' => KText::_('COMMERCE2_DISCLOSURE_REQUIRED', 'Must name the customer'),
			'optional' => KText::_('COMMERCE2_DISCLOSURE_OPTIONAL', 'May keep the customer to itself'),
		);
	}

	/** cbx_company.customer_disclosure - the same choice for one partner, or the store's. */
	public static function salesPartnerCustomerDisclosure() {
		$inherit = self::globalSetting(self::customerDisclosure(), ConfigboxCommerce2Settings::get('partner_customer_disclosure', 'required'));
		return array('inherit' => $inherit) + self::customerDisclosure();
	}

	/**
	 * cbx_quote.pricing_mode / the store setting - how a quote got (or gets) its prices: automatic pricing
	 * (calculated, the customer sees them at once) or manual pricing (the customer sees none until staff set
	 * and release them; the quote is a price request until then).
	 */
	public static function quotePricingMode() {
		return array(
			'auto'       => KText::_('COMMERCE2_PRICING_MODE_AUTO', 'Automatic pricing'),
			'on_request' => KText::_('COMMERCE2_PRICING_MODE_ON_REQUEST', 'Manual pricing'),
		);
	}

	/**
	 * cbx groups.quote_pricing_mode - how the quotes of a customer group get their prices: as the store
	 * setting says, calculated at once, or named by the store. A sales partner's own pricing_mode comes first
	 * (Commerce2QuoteService::pickPricingMode()).
	 *
	 * @return string[]
	 */
	public static function groupQuotePricingMode() {

		$modes = array(
			'auto'       => KText::_('GROUP_QUOTE_PRICING_AUTO', 'Automatic'),
			'on_request' => KText::_('GROUP_QUOTE_PRICING_ON_REQUEST', 'On request'),
		);
		$store = Commerce2QuoteService::getStorePricingMode();

		return array(
			'inherit' => sprintf(KText::_('GROUP_QUOTE_PRICING_STORE', 'Use the store\'s setting (%s)'), $modes[$store]),
		) + $modes;
	}

	// --- Address / tax ------------------------------------------------------------------------------

	/** cbx_address.tax_id_type / cbx_party.tax_id_type — Stripe-style tax id types (extend as markets grow). */
	public static function taxIdType() {
		return array(
			'eu_vat'  => KText::_('COMMERCE2_TAXID_EU_VAT'),
			'gb_vat'  => KText::_('COMMERCE2_TAXID_GB_VAT'),
			'ch_vat'  => KText::_('COMMERCE2_TAXID_CH_VAT'),
			'au_abn'  => KText::_('COMMERCE2_TAXID_AU_ABN'),
			'ca_gst'  => KText::_('COMMERCE2_TAXID_CA_GST'),
			'us_ein'  => KText::_('COMMERCE2_TAXID_US_EIN'),
		);
	}

	/** cbx_address.tax_id_validation_status — result of a VIES/AVS check (unchecked until a provider runs). */
	public static function taxIdValidationStatus() {
		return array(
			'unchecked'   => KText::_('COMMERCE2_TAXVAL_UNCHECKED'),
			'valid'       => KText::_('COMMERCE2_TAXVAL_VALID'),
			'invalid'     => KText::_('COMMERCE2_TAXVAL_INVALID'),
			'unsupported' => KText::_('COMMERCE2_TAXVAL_UNSUPPORTED'),
		);
	}

	// --- Documents ----------------------------------------------------------------------------------

	/** cbx_quote.status — the quote lifecycle. */
	public static function quoteStatus() {
		return array(
			'requested' => KText::_('COMMERCE2_QUOTE_STATUS_REQUESTED', 'Price requested'),
			'draft'     => KText::_('COMMERCE2_QUOTE_STATUS_DRAFT'),
			'sent'      => KText::_('COMMERCE2_QUOTE_STATUS_SENT', 'Awaiting acceptance'),
			'accepted'  => KText::_('COMMERCE2_QUOTE_STATUS_ACCEPTED'),
			'declined'  => KText::_('COMMERCE2_QUOTE_STATUS_DECLINED'),
			'returned'  => KText::_('COMMERCE2_QUOTE_STATUS_RETURNED', 'Returned for changes'),
			'expired'   => KText::_('COMMERCE2_QUOTE_STATUS_EXPIRED'),
			'converted' => KText::_('COMMERCE2_QUOTE_STATUS_CONVERTED'),
		);
	}

	/**
	 * The badge colour of each quote status: amber = somebody at the store acts, blue = under way,
	 * green = it went through, red = it ended without an order, grey = not out yet.
	 *
	 * @return string[] status => kind (KenedoViewHelper::getBadgeHtml())
	 */
	public static function quoteStatusBadges() {
		return array(
			'requested' => 'warning',
			'draft'     => 'secondary',
			'sent'      => 'primary',
			'accepted'  => 'success',
			'declined'  => 'danger',
			'returned'  => 'warning',
			'expired'   => 'danger',
			'converted' => 'success',
		);
	}

	/** cbx_order.status — the order/fulfilment lifecycle (payment is the separate `paid` flag). */
	public static function orderStatus() {
		return array(
			'pending'   => KText::_('COMMERCE2_ORDER_STATUS_PENDING'),
			'confirmed' => KText::_('COMMERCE2_ORDER_STATUS_CONFIRMED'),
			// Some parcels are gone, something is still to be sent (Rovexo\CbxCore\Sales\Shipping\Dispatch)
			'partly_shipped' => KText::_('CBX_ORDER_STATUS_PARTLY_SHIPPED', 'Partly shipped'),
			'shipped'   => KText::_('COMMERCE2_ORDER_STATUS_SHIPPED'),
			'completed' => KText::_('COMMERCE2_ORDER_STATUS_COMPLETED'),
			'cancelled' => KText::_('COMMERCE2_ORDER_STATUS_CANCELLED'),
		);
	}

	/** @return string[] status => kind, as quoteStatusBadges() */
	public static function orderStatusBadges() {
		return array(
			'pending'   => 'warning',
			'confirmed' => 'primary',
			'partly_shipped' => 'primary',
			'shipped'   => 'primary',
			'completed' => 'success',
			'cancelled' => 'danger',
		);
	}

	/** cbx_{quote,order}.source — native (created in the new system), legacy_import (from the wizard), punchout
	 *  (a purchasing system's PunchOut cart or purchase order, helpers/punchout*.php). */
	public static function documentSource() {
		return array(
			'native'        => KText::_('COMMERCE2_SOURCE_NATIVE'),
			'legacy_import' => KText::_('COMMERCE2_SOURCE_LEGACY_IMPORT'),
			'punchout'      => KText::_('COMMERCE2_SOURCE_PUNCHOUT', 'From a purchasing system'),
		);
	}

	// --- Payment ------------------------------------------------------------------------------------

	/** cbx_payment.status — the lifecycle of one payment attempt against an order (see the payment plan). */
	public static function paymentStatus() {
		return array(
			'initiated' => KText::_('COMMERCE2_PAYMENT_STATUS_INITIATED'),
			'pending'   => KText::_('COMMERCE2_PAYMENT_STATUS_PENDING'),
			'paid'      => KText::_('COMMERCE2_PAYMENT_STATUS_PAID'),
			'failed'    => KText::_('COMMERCE2_PAYMENT_STATUS_FAILED'),
			'cancelled' => KText::_('COMMERCE2_PAYMENT_STATUS_CANCELLED'),
			// A settled payment given back (delegated payments of AI agents: Commerce2PaymentService::refundDelegated()).
			'refunded'  => KText::_('COMMERCE2_PAYMENT_STATUS_REFUNDED', 'Refunded'),
		);
	}

	/** The badge colour of each payment status in the back office's list (ConfigboxModelCommercePayment) */
	public static function paymentStatusBadges() {
		return array(
			'initiated' => 'secondary',
			'pending'   => 'warning',
			'paid'      => 'success',
			'failed'    => 'danger',
			'cancelled' => 'secondary',
			'refunded'  => 'info',
		);
	}

	// --- Line tax -----------------------------------------------------------------------------------

	/** cbx_*_line.tax_status — the per-line tax determination frozen at document creation. */
	public static function lineTaxStatus() {
		return array(
			'taxable'    => KText::_('COMMERCE2_LINETAX_TAXABLE'),
			'exempt'     => KText::_('COMMERCE2_LINETAX_EXEMPT'),
			'reverse'    => KText::_('COMMERCE2_LINETAX_REVERSE'),
			'zero'       => KText::_('COMMERCE2_LINETAX_ZERO'),
			'nontaxable' => KText::_('COMMERCE2_LINETAX_NONTAXABLE'),
		);
	}

	/** cbx_*_line.tax_behavior — inclusive vs exclusive display, per line (Stripe models it per price). */
	public static function taxBehavior() {
		return array(
			'inclusive' => KText::_('COMMERCE2_TAXBEHAVIOR_INCLUSIVE'),
			'exclusive' => KText::_('COMMERCE2_TAXBEHAVIOR_EXCLUSIVE'),
		);
	}

	// --- Lifecycle ----------------------------------------------------------------------------------

	/** cbx_commerce2_sysvar 'mode' — the eval→switch lifecycle state. */
	public static function commerceMode() {
		return array(
			'off'  => KText::_('COMMERCE2_MODE_OFF'),
			'eval' => KText::_('COMMERCE2_MODE_EVAL'),
			'live' => KText::_('COMMERCE2_MODE_LIVE'),
		);
	}

}
