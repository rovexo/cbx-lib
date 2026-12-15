<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewQuote extends KenedoView {

	public $usesAdminFrame = true;

	public $component = 'com_configbox';
	public $controllerName = 'quotes';

	/** @var array|null The quote as the store sees it (Commerce2QuoteService::projectQuote, prices included) */
	public $quote;

	/** @var array|null What the sales partner earns on this quote (Commerce2CommissionService::getEarnings) */
	public $partnerEarnings;

	/** @var bool Whether the quote waits for the store to release its prices */
	public $awaitsRelease = false;

	/** @var bool The quote waits for its prices, and the store does not let this user release them */
	public $releaseLocked = false;

	/** @var string Suggested "valid until" date for a release (Y-m-d) */
	public $suggestedValidUntil = '';

	public $urlRelease = '';
	public $urlPdf = '';

	/** @var string The sales partner's copy for its customer (at the partner's customer prices), '' for a direct customer's quote */
	public $urlPdfCustomer = '';

	public $urlDecline = '';
	public $urlInternalNote = '';

	/** @var bool Whether this user may set the store's own line prices and the discount (ConfigboxLinePrices::getStaffBlocker) */
	public $maySetPrices = false;

	/** @var string Why not, '' when they may */
	public $setPricesBlocker = '';

	/** @var string Where the line prices are saved */
	public $urlSetPrices = '';

	/** @var object|null The quote row */
	public $row;

	/** @var object[] line id => the line row, for the list price beside the store's own */
	public $lineRows = array();

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/quotelineprices::init';
		return $calls;
	}

	/** @var array|null ConfigboxQuotePricing::getDetail() - the store's view, internal note included */
	public $detail;

	/** @var bool Raised by a sales partner (for a customer of its own) - else a direct customer's */
	public $isPartnerQuote = false;

	/** @var string[] label => text: who the quote is for */
	public $customerFacts = array();

	/** @var string[] label => text: the sales partner and its terms ('' for a direct customer's quote) */
	public $partnerFacts = array();

	/** @var string[] label => text: the sales partner's deal (Commerce2DealService) - empty for a direct customer's quote */
	public $dealFacts = array();

	/** @var string The deal's status (open, won, lost), '' without a deal */
	public $dealStatus = '';

	/** @var array[] class, label, text: the quote's dates, in the reader's time zone */
	public $dateFacts = array();

	/** @var string What the store wrote to the customer when it declined or returned the request */
	public $storeMessage = '';

	/** @var string Label above it: declined or returned */
	public $storeMessageLabel = '';

	/**
	 * @return ConfigboxModelQuote
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelQuote');
	}

	function getPageTitle() {
		return KText::_('COMMERCE2_TITLE_QUOTE');
	}

	function prepareTemplateVarsForm() {

		// A quote past its validity reads `expired` here as in the list.
		if (ConfigboxUpdateHelper::tableExists('#__cbx_quote')) {
			Commerce2QuoteService::markExpiredQuotes();
		}

		parent::prepareTemplateVarsForm();

		if (empty($this->record->id)) {
			return;
		}

		$this->quote = Commerce2QuoteService::projectQuote((int) $this->record->id, false);
		$this->partnerEarnings = Commerce2CommissionService::getEarnings('quote', (int) $this->record->id);
		$this->awaitsRelease = ($this->quote['status'] === 'requested');

		// A regional sales manager the store does not let release prices sees the quote and no form.
		if ($this->awaitsRelease && ConfigboxCommerce2ManagerScope::may('release_prices') == false) {
			$this->awaitsRelease = false;
			$this->releaseLocked = true;
		}
		$this->suggestedValidUntil = date('Y-m-d', strtotime('+'.Commerce2QuoteService::getValidityDays().' days'));

		$this->urlRelease = KLink::getRoute('index.php?option=com_configbox&controller=quotes&task=releasePrices', false);
		$this->urlDecline = KLink::getRoute('index.php?option=com_configbox&controller=quotes&task=declineQuote', false);
		$this->urlInternalNote = KLink::getRoute('index.php?option=com_configbox&controller=quotes&task=saveInternalNote', false);
		$this->urlPdf = KLink::getRoute('index.php?option=com_configbox&controller=quotes&task=downloadPdf&output_mode=view_only&id='.(int) $this->record->id, false);

		$this->detail = ConfigboxQuotePricing::getDetail((int) $this->record->id);

		if (!$this->detail) {
			return;
		}

		$row = $this->detail['quote'];
		$this->row = $row;
		$this->isPartnerQuote = ((int) $row->sales_partner_id > 0);

		// Prices of the store's own (ConfigboxLinePrices): the store's setting, an open quote, a manager's scope.
		$this->setPricesBlocker = ConfigboxLinePrices::getStaffBlocker($row, true);
		$this->maySetPrices = ($this->setPricesBlocker === '');
		$this->urlSetPrices = KLink::getRoute('index.php?option=com_configbox&controller=quotes&task=setLinePrices', false);

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_quote_line` WHERE `quote_id` = :id", array('id' => (int) $row->id));
		$lineRows = $db->loadObjectList('id');
		$this->lineRows = $lineRows ? $lineRows : array();

		if ($this->isPartnerQuote) {
			$this->urlPdfCustomer = KLink::getRoute('index.php?option=com_configbox&controller=quotes&task=downloadPdf&output_mode=view_only&copy=customer&id='.(int) $this->record->id, false);
		}

		$this->customerFacts = $this->getCustomerFacts($row);
		$this->partnerFacts = $this->isPartnerQuote ? $this->getPartnerFacts($this->detail['partner']) : array();
		$this->dateFacts = $this->getDateFacts($row);
		$this->dealFacts = $this->getDealFacts($row);

		if (in_array((string) $row->status, array(Commerce2QuoteService::DECLINE_FINAL, Commerce2QuoteService::DECLINE_RETURN), true) && isset($row->store_message) && (string) $row->store_message !== '') {
			$this->storeMessage = (string) $row->store_message;
			$this->storeMessageLabel = ($row->status === Commerce2QuoteService::DECLINE_RETURN)
				? KText::_('QUOTE_STORE_MESSAGE_RETURNED', 'Returned for changes - your message to the customer')
				: KText::_('QUOTE_STORE_MESSAGE_DECLINED', 'Declined - your message to the customer');
		}
	}

	/**
	 * @param object $row The quote row
	 * @return string[] label => text
	 */
	protected function getCustomerFacts($row) {

		$facts = array();
		$party = $this->detail['customer'];

		if (!$party || !empty($row->customer_undisclosed)) {
			return $facts;
		}

		$db = KenedoPlatform::getDb();

		// The customer's company: the party is the company itself, or a person who works at one.
		$db->setPreparedQuery("SELECT * FROM `#__cbx_company` WHERE `party_id` = :id LIMIT 1", array('id' => (int) $party->id));
		$company = $db->loadObject();
		if (!$company) {
			$company = ConfigboxCommerce2Company::getCompanyForParty((int) $party->id);
		}

		$account = null;
		if (!empty($party->platform_user_id)) {
			$db->setPreparedQuery("SELECT `id`, `group_id`, `vat_number` FROM `#__configbox_users` WHERE `platform_user_id` = :uid AND `is_temporary` = 0 ORDER BY `id` LIMIT 1", array('uid' => (int) $party->platform_user_id));
			$account = $db->loadObject();
		}

		if ($company && (string) $company->company_name !== '' && (string) $company->company_name !== (string) $party->display_name) {
			$facts[KText::_('QUOTE_FACT_COMPANY', 'Company')] = (string) $company->company_name;
		}
		$facts[KText::_('QUOTE_FACT_NAME', 'Name')] = (string) $party->display_name;

		$address = Commerce2QuoteService::decode($row->billing_address_snapshot);
		if (is_array($address)) {
			$lines = array_filter(array(
				isset($address['organization']) ? $address['organization'] : '',
				isset($address['recipient_name']) ? $address['recipient_name'] : '',
				isset($address['line1']) ? $address['line1'] : '',
				isset($address['line2']) ? $address['line2'] : '',
				trim((isset($address['postal_code']) ? $address['postal_code'] : '').' '.(isset($address['city']) ? $address['city'] : '')),
				isset($address['country_code']) ? $address['country_code'] : '',
			), function($line) { return trim((string) $line) !== ''; });
			if ($lines) {
				$facts[KText::_('QUOTE_FACT_BILLING_ADDRESS', 'Billing address')] = implode("\n", $lines);
			}
		}

		$email = (string) $party->email;
		if ($email === '' && $company) {
			$email = (string) $company->company_email;
		}
		if ($email !== '') {
			$facts[KText::_('QUOTE_FACT_EMAIL', 'E-mail')] = $email;
		}
		$phone = (string) $party->phone;
		if ($phone === '' && $company) {
			$phone = (string) $company->company_phone;
		}
		if ($phone !== '') {
			$facts[KText::_('QUOTE_FACT_PHONE', 'Phone')] = $phone;
		}

		if ($account) {
			$facts[KText::_('QUOTE_FACT_CUSTOMER_NUMBER', 'Customer number')] = (string) (int) $account->id;
		}

		$vat = (string) $party->tax_id;
		if ($vat === '' && $company) {
			$vat = (string) $company->tax_id;
		}
		if ($vat === '' && $account) {
			$vat = (string) $account->vat_number;
		}
		if ($vat !== '') {
			$facts[KText::_('QUOTE_FACT_VAT_ID', 'VAT ID')] = $vat;
		}

		$groupId = ($company && (int) $company->customer_group_id) ? (int) $company->customer_group_id : ($account ? (int) $account->group_id : 0);
		if ($groupId) {
			$facts[KText::_('QUOTE_FACT_CUSTOMER_GROUP', 'Customer group')] = $this->getGroupTitle($groupId);
		}

		return $facts;
	}

	/**
	 * @param object|null $partner ConfigboxCommerce2Partner::getPartner()
	 * @return string[] label => text
	 */
	protected function getPartnerFacts($partner) {

		$facts = array();

		if (!$partner) {
			return $facts;
		}

		$facts[KText::_('QUOTE_FACT_PARTNER', 'Sales partner')] = (string) $partner->company_name;

		if ((string) $partner->partner_code !== '') {
			$facts[KText::_('QUOTE_FACT_PARTNER_CODE', 'Partner code')] = (string) $partner->partner_code;
		}

		$contact = array_filter(array(trim((string) $partner->contact_name), (string) $partner->company_email, (string) $partner->company_phone), function($part) { return $part !== ''; });
		if ($contact) {
			$facts[KText::_('QUOTE_FACT_PARTNER_CONTACT', 'Contact')] = implode("\n", $contact);
		}

		if ((string) $partner->manager_name !== '') {
			$facts[KText::_('QUOTE_FACT_MANAGER', 'Regional sales manager')] = (string) $partner->manager_name;
		}

		if ((int) $partner->customer_group_id) {
			$facts[KText::_('QUOTE_FACT_PRICING_GROUP', 'Pricing group')] = $this->getGroupTitle((int) $partner->customer_group_id);
		}

		$rates = Commerce2CommissionService::resolveRates($partner, 0);
		if (isset($rates['commissionPercent'])) {
			$facts[KText::_('QUOTE_FACT_COMMISSION', 'Commission')] = rtrim(rtrim(number_format((float) $rates['commissionPercent'], 2, '.', ''), '0'), '.').' %';
		}
		if (isset($rates['overagePercent'])) {
			$facts[KText::_('QUOTE_FACT_OVERAGE', 'Overage share')] = rtrim(rtrim(number_format((float) $rates['overagePercent'], 2, '.', ''), '0'), '.').' %';
		}

		return $facts;
	}

	/**
	 * @param object $row The quote row
	 * @return array[] class, label, text
	 */
	protected function getDateFacts($row) {

		$when = function($value) {
			return ($value && substr((string) $value, 0, 4) !== '0000') ? KenedoTimeHelper::getFormatted((string) $value) : '';
		};

		$facts = array();
		$add = function($class, $label, $text) use (&$facts) {
			if ((string) $text !== '') {
				$facts[] = array('class' => $class, 'label' => $label, 'text' => (string) $text);
			}
		};

		$add('cb-quote-date-created', KText::_('QUOTE_DATE_CREATED', 'Created'), $when($row->created_at));
		$add('cb-quote-date-updated', KText::_('QUOTE_DATE_UPDATED', 'Last changed'), $when($row->updated_at));
		$add('cb-quote-date-requested', KText::_('QUOTE_DATE_REQUESTED', 'Prices requested'), ($row->pricing_mode === 'on_request') ? $when($this->detail['requestedAt']) : '');

		if ($row->released_at) {
			$by = $this->detail['releasedBy'];
			$add('cb-quote-date-released', KText::_('QUOTE_DATE_RELEASED', 'Prices released'), $when($row->released_at).($by !== '' ? ' · '.$by : ''));
		}

		if (!empty($row->valid_until) && substr((string) $row->valid_until, 0, 4) !== '0000') {
			$add('cb-quote-date-valid', KText::_('COMMERCE2_QUOTE_LABEL_VALID_UNTIL'), KenedoTimeHelper::getFormattedOnly(substr((string) $row->valid_until, 0, 10), 'date'));
		}

		if (!empty($row->declined_at) && in_array((string) $row->status, array(Commerce2QuoteService::DECLINE_FINAL, Commerce2QuoteService::DECLINE_RETURN), true)) {
			$by = $this->detail['declinedBy'];
			$label = ($row->status === Commerce2QuoteService::DECLINE_RETURN) ? KText::_('QUOTE_DATE_RETURNED', 'Returned for changes') : KText::_('QUOTE_DATE_DECLINED', 'Declined');
			$add('cb-quote-date-declined', $label, $when($row->declined_at).($by !== '' ? ' · '.$by : ''));
		}

		if (isset($row->revision) && (int) $row->revision > 1) {
			$add('cb-quote-revision', KText::_('QUOTE_REVISION', 'Revision'), (string) (int) $row->revision);
		}

		return $facts;
	}

	/**
	 * @param int $groupId
	 * @return string
	 */
	protected function getGroupTitle($groupId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `title` FROM `#__configbox_groups` WHERE `id` = :id", array('id' => (int) $groupId));
		$title = (string) $db->loadResult();
		return ($title !== '') ? $title : '#'.(int) $groupId;
	}


	/**
	 * The sales partner's deal on the quote, for the store's people: where the partner stands with its
	 * customer. Read-only here - the partner moves it in its area, a CRM through the REST action deal.
	 *
	 * @param object $row
	 * @return string[] label => text
	 */
	protected function getDealFacts($row) {

		$deal = Commerce2DealService::project($row);

		if (!$deal) {
			return array();
		}

		$this->dealStatus = $deal['status'];
		$labels = Commerce2DealService::statusLabels();
		$date = function($value) {
			return $value ? KenedoTimeHelper::getFormattedOnly($value, 'date') : '';
		};

		$facts = array(
			KText::_('DEAL_LABEL_STATUS', 'Deal') => $labels[$deal['status']],
			KText::_('DEAL_LABEL_STAGE', 'Stage') => ($deal['stageName'] !== null) ? $deal['stageName'].' ('.$deal['stageKey'].')' : '—',
			KText::_('DEAL_LABEL_PROBABILITY', 'Win probability') => ($deal['probability'] !== null) ? $deal['probability'].' %' : '—',
			KText::_('DEAL_LABEL_VALUE', 'Value to the customer, net') => $deal['value'].' '.$deal['currency'],
			KText::_('DEAL_LABEL_EXPECTED_CLOSE', 'Expected close') => $deal['expectedCloseDate'] ? $date((string) $row->deal_expected_close_date) : '—',
			KText::_('DEAL_LABEL_STAGE_CHANGED', 'In this stage since') => $date((string) $row->deal_stage_changed_at),
		);

		if ($deal['status'] === Commerce2DealService::STATUS_WON) {
			$facts[KText::_('DEAL_LABEL_WON_AT', 'Won on')] = $date((string) $row->deal_won_at);
		}
		elseif ($deal['status'] === Commerce2DealService::STATUS_LOST) {
			$facts[KText::_('DEAL_LABEL_LOST_AT', 'Lost on')] = $date((string) $row->deal_lost_at);
			$facts[KText::_('DEAL_LABEL_LOST_REASON', 'Why it was lost')] = ($deal['lostReason'] !== null) ? $deal['lostReason'] : '—';
		}

		return array_filter($facts, function($text) { return $text !== ''; });
	}

}
