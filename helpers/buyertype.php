<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxBuyerType - "I'm buying as: a private person / a company" (compliance wave, package P).
 *
 * The buyer says it in the Commerce checkout and in the quote request. The answer is kept on the customer
 * (#__cbx_party.buyer_type, with the company name and the VAT ID it came with) and frozen into every order and quote
 * (#__cbx_order.buyer_type, #__cbx_quote.buyer_type), so a placed document never changes with the customer. It decides:
 *
 *   - whether an order is a consumer's (ConfigboxWithdrawal::isConsumerOrder()): the withdrawal link and wording, the
 *     made-to-spec notice, the order mail's attachments;
 *   - net or gross display: a private person sees prices with VAT even in a net-price (B2B) customer group
 *     (ConfigboxPrices::groupShowsNet() with the buyer type). The group still decides the price list and discounts.
 *
 * WHEN THERE IS NO CHOICE (getFixed()): an organization, a member of a company account, a sales partner and a PunchOut
 * buyer are always "a company"; a store that sells to one side only ("Who buys from you?", whoBuys()) fixes it to that
 * side. Then the choice is not shown.
 *
 * ORDERS FROM BEFORE: no buyer_type - the old guess (company name or VAT ID on the billing address, an intra-EU
 * exemption, PunchOut, an approved company or partner) stays the answer, labelled "Not recorded · guessed" in the back
 * office (forDocument()). No migration freezes guesses.
 *
 * CUSTOMIZATION (docs/customization/com_configbox_buyer_type.md)
 *   onConfigboxBuyerTypeResolve (&$resolved, $partyId, $context)        set the buyer type yourself: $resolved->type
 *                                                                         (private | company | ''), ->source, ->fixed
 *                                                                         (true hides the choice). $context: checkout,
 *                                                                         quote_request, account, display
 *   onConfigboxBuyerTypeBeforeStore (&$values, $partyId)                 before it is kept on the customer; throw a
 *                                                                         KenedoValidationException to refuse
 *   onConfigboxBuyerTypeAfterStore ($values, $partyId)
 *   onConfigboxBuyerTypeCorrected ($orderId, $from, $to, $reason)       staff corrected an order's value
 * Texts: BUYER_TYPE_* keys. Template parts: commerce2checkout/buyertype, commerce2checkout/pricenote,
 * commerce2exit/buyertype, commerce2customer/buyertype, salesorder/buyertype, quote/buyertype.
 */
class ConfigboxBuyerType {

	const TYPE_PRIVATE = 'private';
	const TYPE_COMPANY = 'company';

	const WHO_BOTH = 'both';
	const WHO_CONSUMERS = 'consumers';
	const WHO_BUSINESSES = 'businesses';

	/** @var string|null The buyer type of this request, as the page in front of the buyer has it (setCurrent()) */
	protected static $current = null;

	/** @var bool Whether $current was set for this request */
	protected static $currentSet = false;

	/** @var array partyId => resolved object, display context */
	protected static $memo = array();

	/**
	 * @return string[] type => label, as the back office and the customer area say it
	 */
	public static function getLabels() {
		return array(
			self::TYPE_PRIVATE => KText::_('BUYER_TYPE_LABEL_PRIVATE', 'Private person'),
			self::TYPE_COMPANY => KText::_('BUYER_TYPE_LABEL_COMPANY', 'Company'),
		);
	}

	/**
	 * @return string[] The choices of the customer's form in the back office, "not chosen yet" as ''
	 */
	public static function getChoices() {
		return self::getLabels() + array('' => KText::_('BUYER_TYPE_LABEL_NOT_CHOSEN', 'Not chosen yet'));
	}

	/**
	 * @return string[] source => where the value came from, in the back office's words
	 */
	public static function getSourceLabels() {
		return array(
			'checkout'        => KText::_('BUYER_TYPE_SOURCE_CHECKOUT', 'chosen at checkout'),
			'quote_request'   => KText::_('BUYER_TYPE_SOURCE_QUOTE_REQUEST', 'chosen when the quote was requested'),
			'quote'           => KText::_('BUYER_TYPE_SOURCE_QUOTE', 'taken from the quote'),
			'account'         => KText::_('BUYER_TYPE_SOURCE_ACCOUNT', 'chosen in the customer area'),
			'company_account' => KText::_('BUYER_TYPE_SOURCE_COMPANY_ACCOUNT', 'a company account'),
			'partner'         => KText::_('BUYER_TYPE_SOURCE_PARTNER', 'a sales partner'),
			'punchout'        => KText::_('BUYER_TYPE_SOURCE_PUNCHOUT', 'a purchasing system'),
			'store_fixed'     => KText::_('BUYER_TYPE_SOURCE_STORE_FIXED', 'the store sells to one side only'),
			'staff'           => KText::_('BUYER_TYPE_SOURCE_STAFF', 'set by staff'),
			'correction'      => KText::_('BUYER_TYPE_SOURCE_CORRECTION', 'corrected by staff'),
			'store'           => KText::_('BUYER_TYPE_SOURCE_STORE', 'set by the store'),
		);
	}

	/**
	 * Who the store sells to - package S's setting "Who buys from you?". Read through ConfigboxComplianceRules::getBuyerTypes()
	 * (the setting buyer_types). Changing it later does not touch stored answers or documents.
	 *
	 * @return string both | consumers | businesses
	 */
	public static function whoBuys() {
		$value = ConfigboxComplianceRules::getBuyerTypes();
		return in_array($value, array(self::WHO_CONSUMERS, self::WHO_BUSINESSES), true) ? $value : self::WHO_BOTH;
	}

	/**
	 * @param mixed $type
	 * @return string private | company | '' for anything else
	 */
	public static function normalize($type) {
		$type = strtolower(trim((string) $type));
		return in_array($type, array(self::TYPE_PRIVATE, self::TYPE_COMPANY), true) ? $type : '';
	}

	/**
	 * When the buyer has no choice: an organization, a company account's member, a sales partner, a PunchOut buyer are
	 * a company; a store that sells to one side only fixes that side.
	 *
	 * @param int $partyId 0 for a visitor
	 * @return object|null {type, source, companyName} - null when the buyer chooses
	 */
	public static function getFixed($partyId) {

		$partyId = (int) $partyId;

		if ($partyId) {

			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `kind`, `display_name`, `platform_user_id` FROM `#__cbx_party` WHERE `id` = :id", array('id' => $partyId));
			$party = $db->loadObject();

			if ($party && (string) $party->kind === 'organization') {
				return (object) array('type' => self::TYPE_COMPANY, 'source' => 'company_account', 'companyName' => (string) $party->display_name);
			}

			$company = ConfigboxCommerce2Company::getCompanyForParty($partyId);
			if ($company && (string) $company->status === 'approved') {
				return (object) array('type' => self::TYPE_COMPANY, 'source' => 'company_account', 'companyName' => self::getPartyName((int) $company->party_id));
			}

			$partner = ConfigboxCommerce2Partner::getApprovedPartnerForParty($partyId);
			if ($partner) {
				return (object) array('type' => self::TYPE_COMPANY, 'source' => 'partner', 'companyName' => self::getPartyName(isset($partner->party_id) ? (int) $partner->party_id : 0));
			}

			if ($party && (int) $party->platform_user_id && self::isPunchoutUser((int) $party->platform_user_id)) {
				return (object) array('type' => self::TYPE_COMPANY, 'source' => 'punchout', 'companyName' => '');
			}
		}

		$who = self::whoBuys();
		if ($who === self::WHO_CONSUMERS) {
			return (object) array('type' => self::TYPE_PRIVATE, 'source' => 'store_fixed', 'companyName' => '');
		}
		if ($who === self::WHO_BUSINESSES) {
			return (object) array('type' => self::TYPE_COMPANY, 'source' => 'store_fixed', 'companyName' => '');
		}

		return null;
	}

	/**
	 * @param int $platformUserId
	 * @return bool Whether a PunchOut account shops as this host user
	 */
	protected static function isPunchoutUser($platformUserId) {
		if (!ConfigboxUpdateHelper::tableExists('#__cbx_punchout_account')) {
			return false;
		}
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT COUNT(*) FROM `#__cbx_punchout_account` AS a JOIN `#__configbox_users` AS u ON u.`id` = a.`cb_user_id` WHERE u.`platform_user_id` = :uid",
			array('uid' => (int) $platformUserId));
		return ((int) $db->loadResult() > 0);
	}

	/**
	 * @param int $partyId
	 * @return string
	 */
	protected static function getPartyName($partyId) {
		if (!$partyId) {
			return '';
		}
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `display_name` FROM `#__cbx_party` WHERE `id` = :id", array('id' => (int) $partyId));
		return trim((string) $db->loadResult());
	}

	/**
	 * What is kept on the customer.
	 *
	 * @param int $partyId
	 * @return object {type ('' not chosen yet), companyName, vatId, source, changedAt}
	 */
	public static function getStored($partyId) {

		$stored = (object) array('type' => '', 'companyName' => '', 'vatId' => '', 'source' => '', 'changedAt' => '');

		if (!(int) $partyId || !ConfigboxUpdateHelper::tableFieldExists('#__cbx_party', 'buyer_type')) {
			return $stored;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `buyer_type`, `buyer_company_name`, `tax_id`, `buyer_type_source`, `buyer_type_changed_at` FROM `#__cbx_party` WHERE `id` = :id", array('id' => (int) $partyId));
		$row = $db->loadObject();

		if ($row) {
			$stored->type = self::normalize($row->buyer_type);
			$stored->companyName = trim((string) $row->buyer_company_name);
			$stored->vatId = trim((string) $row->tax_id);
			$stored->source = (string) $row->buyer_type_source;
			$stored->changedAt = (string) $row->buyer_type_changed_at;
		}

		return $stored;
	}

	/**
	 * The buyer type that holds for a customer: fixed (getFixed()), else what was posted now, else what is kept. A
	 * store's observer has the last word (onConfigboxBuyerTypeResolve).
	 *
	 * @param int        $partyId 0 for a visitor
	 * @param array|null $posted  getPosted(), null when nothing was posted
	 * @param string     $context checkout | quote_request | account | display
	 * @return object {type ('' not chosen), source, fixed (bool: the choice is not shown), companyName, vatId, stored}
	 */
	public static function resolve($partyId, $posted = null, $context = 'display') {

		$partyId = (int) $partyId;
		$stored = self::getStored($partyId);
		$fixed = self::getFixed($partyId);

		$resolved = (object) array(
			'type'        => $stored->type,
			'source'      => $stored->source,
			'fixed'       => false,
			'companyName' => $stored->companyName,
			'vatId'       => $stored->vatId,
			'stored'      => $stored,
		);

		if ($fixed) {
			$resolved->type = $fixed->type;
			$resolved->source = $fixed->source;
			$resolved->fixed = true;
			if ($fixed->companyName !== '') {
				$resolved->companyName = $fixed->companyName;
			}
			// A store that sells to businesses only still asks for the company's name and VAT ID
			elseif ($fixed->source === 'store_fixed' && $fixed->type === self::TYPE_COMPANY && is_array($posted)) {
				$resolved->companyName = (string) $posted['companyName'];
				$resolved->vatId = (string) $posted['vatId'];
			}
		}
		elseif (is_array($posted) && self::normalize($posted['type']) !== '') {
			$resolved->type = self::normalize($posted['type']);
			$resolved->source = ($context === 'quote_request') ? 'quote_request' : (($context === 'account') ? 'account' : 'checkout');
			$resolved->companyName = (string) $posted['companyName'];
			$resolved->vatId = (string) $posted['vatId'];
		}

		if ($resolved->type === self::TYPE_PRIVATE) {
			$resolved->companyName = '';
			$resolved->vatId = '';
		}

		KenedoObserver::triggerEvent('onConfigboxBuyerTypeResolve', array(&$resolved, $partyId, $context));
		$resolved->type = self::normalize($resolved->type);

		return $resolved;
	}

	/**
	 * The choice as the form posts it (buyer_type, buyer_company_name, buyer_vat_id).
	 *
	 * @return array|null type, companyName, vatId - null when the form has no choice in it
	 */
	public static function getPosted() {

		if (KRequest::getVar('buyer_type', null) === null) {
			return null;
		}

		return array(
			'type'        => self::normalize(KRequest::getKeyword('buyer_type', '')),
			'companyName' => mb_substr(trim(KRequest::getString('buyer_company_name', '')), 0, 255),
			'vatId'       => mb_substr(ConfigboxVatIdValidation::normalize(KRequest::getString('buyer_vat_id', '')), 0, 64),
		);
	}

	/**
	 * What keeps a resolved choice from being used: no choice, or "a company" without its name.
	 *
	 * @param object $resolved resolve()
	 * @return array[] field (buyer_type | buyer_company_name), message
	 */
	public static function getIssues($resolved) {

		$issues = array();

		// Fixed: nothing to choose - but a store selling to businesses only asks for the company's name
		if ($resolved->fixed) {
			if ($resolved->source === 'store_fixed' && $resolved->type === self::TYPE_COMPANY && trim((string) $resolved->companyName) === '') {
				$issues[] = array('field' => 'buyer_company_name', 'message' => KText::_('BUYER_TYPE_COMPANY_NAME_MISSING', 'Enter the name of the company.'));
			}
			return $issues;
		}

		if ($resolved->type === '') {
			$issues[] = array('field' => 'buyer_type', 'message' => KText::_('BUYER_TYPE_MISSING', 'Choose whether you buy as a private person or for a company.'));
		}
		elseif ($resolved->type === self::TYPE_COMPANY && trim((string) $resolved->companyName) === '') {
			$issues[] = array('field' => 'buyer_company_name', 'message' => KText::_('BUYER_TYPE_COMPANY_NAME_MISSING', 'Enter the name of the company.'));
		}

		return $issues;
	}

	/**
	 * What the buyer reads when a store's observer refused to keep the answer (onConfigboxBuyerTypeBeforeStore): the
	 * observer's own message, else a general one about "I'm buying as".
	 *
	 * @param KenedoValidationException $e
	 * @return string
	 */
	public static function getRefusalMessage(KenedoValidationException $e) {
		$message = trim((string) $e->getMessage());
		return ($message !== '') ? $message : KText::_('BUYER_TYPE_STORE_REFUSED', 'Your choice of private person or company could not be saved. Please check it and try again.');
	}

	/**
	 * Keeps the choice on the customer (with the company name and the VAT ID). A fixed type is not kept - it follows the
	 * account. Applies to new orders and quotes only.
	 *
	 * @param int    $partyId
	 * @param object $resolved resolve()
	 * @param string $source   checkout | quote_request | account | staff | store
	 * @throws KenedoValidationException when a store's observer refuses
	 */
	public static function storeForParty($partyId, $resolved, $source) {

		// A fixed type follows the account and is not kept - only a store's "businesses only" company details are
		$fixedStore = ($resolved->fixed && $resolved->source === 'store_fixed');
		if (!(int) $partyId || ($resolved->fixed && !$fixedStore) || $resolved->type === '' || !ConfigboxUpdateHelper::tableFieldExists('#__cbx_party', 'buyer_type')) {
			return;
		}

		$values = array(
			'buyer_type'            => $resolved->type,
			'buyer_company_name'    => ($resolved->type === self::TYPE_COMPANY && $resolved->companyName !== '') ? mb_substr($resolved->companyName, 0, 255) : null,
			'tax_id'                => ($resolved->type === self::TYPE_COMPANY) ? (($resolved->vatId !== '') ? $resolved->vatId : null) : false,
			'buyer_type_source'     => mb_substr((string) $source, 0, 24),
			'buyer_type_changed_at' => gmdate('Y-m-d H:i:s'),
		);

		KenedoObserver::triggerEvent('onConfigboxBuyerTypeBeforeStore', array(&$values, (int) $partyId));

		// A private person's VAT ID is left as it is (false): it may be their company's of another time
		$sets = array();
		$params = array('id' => (int) $partyId);
		foreach ($values as $column => $value) {
			if ($value === false) {
				continue;
			}
			$sets[] = '`'.$column.'` = :'.$column;
			$params[$column] = $value;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_party` SET ".implode(', ', $sets).", `updated_at` = UTC_TIMESTAMP() WHERE `id` = :id", $params);
		$db->query();

		unset(self::$memo[(int) $partyId]);
		ConfigboxPrices::forgetShowNetPrices();

		KenedoObserver::triggerEvent('onConfigboxBuyerTypeAfterStore', array($values, (int) $partyId));
	}

	/**
	 * Sets the buyer type the current page is about (the checkout's live choice, before anything is kept): prices
	 * shown in this request follow it.
	 *
	 * @param string|null $type private | company | '' | null (forget)
	 */
	public static function setCurrent($type) {
		self::$current = ($type === null) ? null : self::normalize($type);
		self::$currentSet = ($type !== null);
		ConfigboxPrices::forgetShowNetPrices();
	}

	/**
	 * The buyer type of the person in front of the page: what the page set (setCurrent()), else the signed-in
	 * customer's (fixed or kept). '' for a visitor or somebody who has not chosen.
	 *
	 * @return string
	 */
	public static function getCurrent() {

		if (self::$currentSet) {
			return (string) self::$current;
		}

		try {
			if (!ConfigboxCommerce2Settings::isEnabled()) {
				return '';
			}
			$partyId = (int) ConfigboxCommerce2Party::getCurrentPartyId();
			return $partyId ? self::forParty($partyId) : '';
		}
		catch (Throwable $e) {
			return '';
		}
	}

	/**
	 * The buyer type of a ConfigBox user's customer (showNetPrices() for a given user).
	 *
	 * @param int $cbUserId
	 * @return string
	 */
	public static function forCbUser($cbUserId) {
		try {
			if (!ConfigboxCommerce2Settings::isEnabled()) {
				return '';
			}
			$partyId = (int) ConfigboxCommerce2Party::getPartyIdForCbUser((int) $cbUserId, false);
			return $partyId ? self::forParty($partyId) : '';
		}
		catch (Throwable $e) {
			return '';
		}
	}

	/**
	 * @param int $partyId
	 * @return string The customer's buyer type for showing prices (fixed or kept), '' when not chosen
	 */
	public static function forParty($partyId) {
		$partyId = (int) $partyId;
		if (!isset(self::$memo[$partyId])) {
			self::$memo[$partyId] = self::resolve($partyId, null, 'display');
		}
		return self::$memo[$partyId]->type;
	}

	/**
	 * Forgets what was worked out in this request (tests, a CLI run doing several customers).
	 */
	public static function reset() {
		self::$memo = array();
		self::$current = null;
		self::$currentSet = false;
		ConfigboxPrices::forgetShowNetPrices();
	}

	/**
	 * The buyer type's part of an address snapshot: for "a company" the company name and the VAT ID on the billing
	 * address; for "a private person" no VAT ID (a consumer is never taxed as a business).
	 *
	 * @param string|null $snapshot JSON as Commerce2FreezeService::addressSnapshot() writes it
	 * @param object      $resolved resolve()
	 * @param bool        $isBilling
	 * @return string|null
	 */
	public static function applyToSnapshot($snapshot, $resolved, $isBilling) {

		if ($snapshot === null || $snapshot === '' || !$resolved || $resolved->type === '') {
			return $snapshot;
		}

		$address = json_decode((string) $snapshot, true);
		if (!is_array($address)) {
			return $snapshot;
		}

		if ($resolved->type === self::TYPE_PRIVATE) {
			$address['tax_id'] = null;
			$address['tax_id_validation_status'] = null;
		}
		elseif ($isBilling) {
			if ($resolved->companyName !== '') {
				$address['organization'] = $resolved->companyName;
			}
			if ($resolved->vatId !== '' && trim((string) ($address['tax_id'] ?? '')) !== $resolved->vatId) {
				$address['tax_id'] = $resolved->vatId;
				$address['tax_id_validation_status'] = null;
			}
			elseif ($resolved->vatId === '' && !$resolved->fixed) {
				// No VAT ID given: VAT is charged, the company name stays on the invoice
				$address['tax_id'] = null;
				$address['tax_id_validation_status'] = null;
			}
		}

		return json_encode($address, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
	}

	/**
	 * The same for a new address as the checkout posts it (an array).
	 *
	 * @param array|int $address
	 * @param object    $resolved
	 * @param bool      $isBilling
	 * @return array|int
	 */
	public static function applyToPostedAddress($address, $resolved, $isBilling) {
		if (!is_array($address) || !$resolved || $resolved->type === '') {
			return $address;
		}
		if ($resolved->type === self::TYPE_PRIVATE) {
			$address['tax_id'] = '';
		}
		elseif ($isBilling) {
			if ($resolved->companyName !== '') {
				$address['organization'] = $resolved->companyName;
			}
			$address['tax_id'] = $resolved->vatId;
		}
		return $address;
	}

	/**
	 * Puts a company's name and VAT ID on the saved billing address it goes with, so the address book shows them
	 * ("Addresses only show the company name it put on the billing address").
	 *
	 * @param int    $addressId
	 * @param object $resolved
	 */
	public static function copyToAddress($addressId, $resolved) {
		if (!(int) $addressId || !$resolved || $resolved->type !== self::TYPE_COMPANY || $resolved->fixed || $resolved->companyName === '') {
			return;
		}
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_address` SET `organization` = :org, `tax_id` = :vat WHERE `id` = :id",
			// The address's tax_id is NOT NULL: no VAT ID is ''
			array('org' => $resolved->companyName, 'vat' => (string) $resolved->vatId, 'id' => (int) $addressId));
		$db->query();
	}

	/**
	 * Freezes the buyer type on a document.
	 *
	 * @param string $docType order | quote
	 * @param int    $docId
	 * @param string $type    private | company
	 * @param string $source
	 */
	public static function recordOnDocument($docType, $docId, $type, $source) {
		$table = ($docType === 'quote') ? '#__cbx_quote' : '#__cbx_order';
		$type = self::normalize($type);
		if (!(int) $docId || $type === '' || !ConfigboxUpdateHelper::tableFieldExists($table, 'buyer_type')) {
			return;
		}
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `".$table."` SET `buyer_type` = :type, `buyer_type_source` = :source WHERE `id` = :id",
			array('type' => $type, 'source' => mb_substr((string) $source, 0, 24), 'id' => (int) $docId));
		$db->query();
	}

	/**
	 * An order or quote without a recorded buyer type (made before this feature): the old guess, with its reason.
	 *
	 * @param object $order A #__cbx_order (or #__cbx_quote) row
	 * @return object {consumer (bool), basis (intra_eu | punchout | company_name | vat_id | company_account | partner |
	 *                nothing - what the guess went by, getGuessLabel()), reason (text)}
	 */
	public static function guess($order) {

		$partyId = (int) (!empty($order->customer_party_id) ? $order->customer_party_id : (isset($order->author_party_id) ? $order->author_party_id : 0));

		if ((string) ($order->tax_treatment ?? '') === 'intra_eu_exempt') {
			return (object) array('consumer' => false, 'basis' => 'intra_eu', 'reason' => KText::_('BUYER_TYPE_GUESS_INTRA_EU', 'It was a VAT-free delivery to a business in another EU country.'));
		}
		if ((string) ($order->source ?? '') === 'punchout') {
			return (object) array('consumer' => false, 'basis' => 'punchout', 'reason' => KText::_('BUYER_TYPE_GUESS_PUNCHOUT', 'It came from a purchasing system.'));
		}

		$billing = json_decode((string) ($order->billing_address_snapshot ?? ''), true);
		if (is_array($billing) && trim((string) ($billing['organization'] ?? '')) !== '') {
			return (object) array('consumer' => false, 'basis' => 'company_name', 'reason' => KText::_('BUYER_TYPE_GUESS_COMPANY_NAME', 'The billing address has a company name.'));
		}
		if (is_array($billing) && trim((string) ($billing['tax_id'] ?? '')) !== '') {
			return (object) array('consumer' => false, 'basis' => 'vat_id', 'reason' => KText::_('BUYER_TYPE_GUESS_VAT_ID', 'The billing address has a VAT ID.'));
		}

		if ($partyId) {
			$company = ConfigboxCommerce2Company::getCompanyForParty($partyId);
			if ($company && $company->status === 'approved') {
				return (object) array('consumer' => false, 'basis' => 'company_account', 'reason' => KText::_('BUYER_TYPE_GUESS_COMPANY_ACCOUNT', 'The customer belongs to a company account.'));
			}
			if (ConfigboxCommerce2Partner::getApprovedPartnerForParty($partyId)) {
				return (object) array('consumer' => false, 'basis' => 'partner', 'reason' => KText::_('BUYER_TYPE_GUESS_PARTNER', 'The customer is a sales partner.'));
			}
		}

		return (object) array('consumer' => true, 'basis' => 'nothing', 'reason' => KText::_('BUYER_TYPE_GUESS_NOTHING', 'Nothing points to a business.'));
	}

	/**
	 * The words before a guessed type in the back office ("guessed from the company name:"), after what it went by.
	 *
	 * @param string $basis guess()'s basis
	 * @return string
	 */
	public static function getGuessLabel($basis) {
		switch ((string) $basis) {
			case 'intra_eu':
				return KText::_('BUYER_TYPE_ADMIN_GUESSED_FROM_INTRA_EU', 'guessed from the VAT-free EU delivery:');
			case 'punchout':
				return KText::_('BUYER_TYPE_ADMIN_GUESSED_FROM_PUNCHOUT', 'guessed from the purchasing system:');
			case 'company_name':
				return KText::_('BUYER_TYPE_ADMIN_GUESSED_FROM_COMPANY_NAME', 'guessed from the company name:');
			case 'vat_id':
				return KText::_('BUYER_TYPE_ADMIN_GUESSED_FROM_VAT_ID', 'guessed from the VAT ID:');
			case 'company_account':
				return KText::_('BUYER_TYPE_ADMIN_GUESSED_FROM_COMPANY_ACCOUNT', 'guessed from the company account:');
			case 'partner':
				return KText::_('BUYER_TYPE_ADMIN_GUESSED_FROM_PARTNER', 'guessed from the sales partner:');
			default:
				return KText::_('BUYER_TYPE_ADMIN_GUESSED_NOTHING', 'guessed, nothing points to a business:');
		}
	}

	/**
	 * What a document says about its buyer, for the back office.
	 *
	 * @param object $doc A #__cbx_order or #__cbx_quote row
	 * @return object {type (private | company), recorded (bool), source, sourceLabel, reason (the guess's, '' when
	 *                recorded), guessLabel (the guess's "guessed from ...:", '' when recorded), note (a correction's
	 *                reason)}
	 */
	public static function forDocument($doc) {

		$type = self::normalize(isset($doc->buyer_type) ? $doc->buyer_type : '');
		$sources = self::getSourceLabels();

		if ($type !== '') {
			$source = isset($doc->buyer_type_source) ? (string) $doc->buyer_type_source : '';
			return (object) array(
				'type'        => $type,
				'recorded'    => true,
				'source'      => $source,
				'sourceLabel' => isset($sources[$source]) ? $sources[$source] : $source,
				'reason'      => '',
				'guessLabel'  => '',
				'note'        => isset($doc->buyer_type_note) ? trim((string) $doc->buyer_type_note) : '',
			);
		}

		$guess = self::guess($doc);

		return (object) array(
			'type'        => $guess->consumer ? self::TYPE_PRIVATE : self::TYPE_COMPANY,
			'recorded'    => false,
			'source'      => '',
			'sourceLabel' => '',
			'reason'      => $guess->reason,
			'guessLabel'  => self::getGuessLabel($guess->basis),
			'note'        => '',
		);
	}

	/**
	 * Staff correct an order's buyer type (a consumer who clicked "a company" by mistake): a reason is required, the
	 * change is written to the staff activity, the order's prices stay as they are and nothing is sent.
	 *
	 * @param int    $orderId
	 * @param string $type
	 * @param string $reason
	 * @return object The order row after it
	 * @throws KenedoValidationException
	 */
	public static function correctOrder($orderId, $type, $reason) {

		$type = self::normalize($type);
		$reason = trim((string) $reason);

		if ($type === '') {
			throw new KenedoValidationException(KText::_('BUYER_TYPE_CORRECT_CHOOSE', 'Choose private person or company.'));
		}
		if ($reason === '') {
			throw new KenedoValidationException(KText::_('BUYER_TYPE_CORRECT_REASON_MISSING', 'Please give the reason for the correction.'));
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_order` WHERE `id` = :id", array('id' => (int) $orderId));
		$order = $db->loadObject();
		if (!$order) {
			throw new KenedoValidationException(KText::_('BUYER_TYPE_CORRECT_NO_ORDER', 'The order was not found.'));
		}

		$from = self::forDocument($order)->type;

		$db->setPreparedQuery("UPDATE `#__cbx_order` SET `buyer_type` = :type, `buyer_type_source` = 'correction', `buyer_type_note` = :note WHERE `id` = :id",
			array('type' => $type, 'note' => mb_substr($reason, 0, 500), 'id' => (int) $orderId));
		$db->query();
		ConfigboxCommerceTouch::order((int) $orderId);

		$labels = self::getLabels();
		ConfigboxStaffAudit::record(ConfigboxStaffAudit::ACTION_EDIT, 'salesorder', (int) $orderId, 'backoffice',
			sprintf(KText::_('BUYER_TYPE_AUDIT_NOTE', 'Bought as corrected: %1$s to %2$s. Reason: %3$s'), $labels[$from], $labels[$type], $reason));

		KenedoObserver::triggerEvent('onConfigboxBuyerTypeCorrected', array((int) $orderId, $from, $type, $reason));

		$db->setPreparedQuery("SELECT * FROM `#__cbx_order` WHERE `id` = :id", array('id' => (int) $orderId));
		return $db->loadObject();
	}

	/**
	 * The quiet line under a fixed type's line in the customer area: a company account's member reads who manages the
	 * company's details.
	 *
	 * @param object $resolved resolve()'s
	 * @return string '' for none
	 */
	public static function getFixedNote($resolved) {
		if (!$resolved || !$resolved->fixed || $resolved->source !== 'company_account' || (string) $resolved->companyName === '') {
			return '';
		}
		return KText::_('BUYER_TYPE_FIXED_ADMIN_MANAGES', 'Your company\'s administrator manages its name and VAT ID.');
	}

	/**
	 * The line for a fixed buyer type: "You buy for Musterbau GmbH (company account)", a PunchOut buyer's, a store's that
	 * sells to one side only.
	 *
	 * @param object $resolved   resolve()'s
	 * @param bool   $forAccount The customer area's card (also says when a store sells to one side only)
	 * @return string '' when nothing needs saying (the checkout shows nothing for a store's fixed side)
	 * @see getFixedNote() the quiet line under it
	 */
	public static function getFixedLine($resolved, $forAccount = false) {

		if (!$resolved || !$resolved->fixed) {
			return '';
		}
		switch ($resolved->source) {
			case 'company_account':
			case 'partner':
				if ((string) $resolved->companyName === '') {
					return KText::_('BUYER_TYPE_FIXED_COMPANY', 'You buy as a company.');
				}
				return sprintf(KText::_('BUYER_TYPE_FIXED_COMPANY_ACCOUNT', 'You buy for %s (company account)'), $resolved->companyName);
			case 'punchout':
				return KText::_('BUYER_TYPE_FIXED_COMPANY', 'You buy as a company.');
			case 'store_fixed':
				if (!$forAccount) {
					return '';
				}
				return ($resolved->type === self::TYPE_COMPANY)
					? KText::_('BUYER_TYPE_FIXED_STORE_BUSINESSES', 'This store sells to businesses only.')
					: KText::_('BUYER_TYPE_FIXED_STORE_CONSUMERS', 'This store sells to private persons only.');
		}
		return '';
	}

	/**
	 * A quote's buyer type as resolve() answers (fixed: no switch at acceptance), with the company name and VAT ID kept
	 * on its customer.
	 *
	 * @param object $quote A #__cbx_quote row
	 * @return object
	 */
	public static function forQuote($quote) {
		$stored = self::getStored((int) $quote->customer_party_id);
		$type = self::normalize(isset($quote->buyer_type) ? $quote->buyer_type : '');
		return (object) array(
			'type'        => $type,
			'source'      => 'quote',
			'fixed'       => true,
			'companyName' => ($type === self::TYPE_COMPANY) ? $stored->companyName : '',
			'vatId'       => ($type === self::TYPE_COMPANY) ? $stored->vatId : '',
			'stored'      => $stored,
		);
	}

	/**
	 * The line on a quote's page: "Quote for a company" / "Quote for a private person". '' for a quote without one.
	 *
	 * @param object $quote
	 * @return string
	 */
	public static function getQuoteLine($quote) {
		$type = self::normalize(isset($quote->buyer_type) ? $quote->buyer_type : '');
		if ($type === self::TYPE_PRIVATE) {
			return KText::_('BUYER_TYPE_QUOTE_FOR_PRIVATE', 'Quote for a private person · prices include VAT');
		}
		if ($type === self::TYPE_COMPANY) {
			return KText::_('BUYER_TYPE_QUOTE_FOR_COMPANY', 'Quote for a company');
		}
		return '';
	}

}
