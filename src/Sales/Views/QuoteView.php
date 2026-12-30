<?php

namespace Rovexo\CbxCore\Sales\Views;

use Commerce2CommissionService;
use Commerce2DealService;
use Commerce2QuoteService;
use ConfigboxAgentAccess;
use ConfigboxAgentLogHelper;
use ConfigboxCommerce2Company;
use ConfigboxCommerce2ManagerScope;
use ConfigboxCommerce2Mandate;
use ConfigboxCommerce2Provisional;
use ConfigboxCommerceHelper;
use ConfigboxCurrencyHelper;
use ConfigboxLinePrices;
use ConfigboxPermissionHelper;
use ConfigboxQuotePricing;
use ConfigboxSelectionList;
use ConfigboxUpdateHelper;
use KenedoPlatform;
use Rovexo\CbxCore\Configurator\Views\ConfigurationCodeLineView as ConfigboxViewConfigurationcodeline;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;
use Rovexo\CbxCore\Sales\Models\QuoteModel as ConfigboxModelQuote;
use Rovexo\CbxCore\Sales\Views\QuoteView as ConfigboxViewQuote;

use function array_filter;
use function array_keys;
use function count;
use function date;
use function implode;
use function in_array;
use function reset;
use function strtotime;
use function substr;
use function trim;

#[LegacyName('ConfigboxViewQuote')]
class QuoteView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'quote';

	public $usesAdminFrame = true;

	public $component = 'com_configbox';
	public $controllerName = 'quotes';

	/** @var array|null The quote as the store sees it (Commerce2QuoteService::projectQuote, prices included) */
	public $quote;

	/** @var string The VAT ID check panel (ConfigboxViewAdminvatidcheck), '' for a quote without a VAT ID */
	public $vatIdCheckHtml = '';

	/** @var string "Bought as" / "Requested as" (ConfigboxViewAdminbuyertype) - part buyertype */
	public $buyerTypeHtml = '';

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

	/** @var array[] line id => the line's selections as the reader reads them (ConfigboxSelectionList::resolveLineConfigs()) */
	public $selectionsByLine = array();

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/adminbuyertype::initOnce';
		$calls[] = 'configbox/quotelineprices::init';
		$calls[] = 'configbox/quoteRecord::initOnce';
		$calls[] = 'configbox/adminConfigurationCode::initLinesOnce';
		$calls[] = 'configbox/adminQuoteDelivery::initOnce';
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

	/**
	 * @var string The key of the deal's stage, '' for none - for scripts and tests, the page shows the name
	 */
	public $dealStageKey = '';

	/** @var array[] class, label, text: the quote's dates, in the reader's time zone */
	public $dateFacts = array();

	/** @var string What the store wrote to the customer when it declined or returned the request */
	public $storeMessage = '';

	/** @var string Label above it: declined or returned */
	public $storeMessageLabel = '';

	/** @var int How much AI assistants did that led to this quote or changed it (entries of the agent log) */
	public $agentEntries = 0;

	/** @var string[] class => text: the approvals the quote waits for, since when and for whom */
	public $approvalWaits = array();

	/** @var bool Whether the prices are in a form: to release them, or to save the store's own */
	public $showsPriceForm = false;

	/**
	 * @var \Rovexo\CbxCore\Sales\Delivery\DeliveryOption|null The quote's delivery as it stands (its delivery line), null for none -
	 *      part 'delivery'
	 */
	public $quoteDelivery = null;
	/** @var string[] The store's delivery methods for the quote's address and weight: key => "Pallet freight, kerbside - € 89.00 net" */
	public $deliveryChoices = array();
	/** @var string Where the quote goes, for the part's hint ("Graz, Austria · 68 kg"); '' while it has no delivery address */
	public $deliveryPlace = '';
	/** @var string Where the part 'delivery' posts to (quotes::setDelivery) */
	public $urlSetDelivery = '';

	/** @var bool Whether the unit prices are fields */
	public $hasPriceFields = false;

	/** @var string The order the quote became: its number, '' for none */
	public $orderNumber = '';

	/** @var string The order's page in the back office, '' for none */
	public $urlOrder = '';

	/** @var string[] The lines the store itself put below the list price, a sentence each */
	public $belowListSentences = array();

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
		// The VAT ID check the quote was taxed with (part vatidcheck)
		$this->vatIdCheckHtml = KenedoView::getView('ConfigboxViewAdminvatidcheck')->setDocument('quote', (int) $this->record->id)->getViewOutput('default');
		// Who bought / asked: a private person or a company, frozen when it was made (part buyertype)
		$this->buyerTypeHtml = KenedoView::getView('ConfigboxViewAdminbuyertype')->setDocument('quote', (int) $this->record->id)->getViewOutput('default');
		$this->awaitsRelease = ($this->quote['status'] === 'requested');

		// Whoever may not price quotes sees the quote and no form.
		if ($this->awaitsRelease && ConfigboxQuotePricing::mayPrice() == false) {
			$this->awaitsRelease = false;
			$this->releaseLocked = true;
		}
		$this->suggestedValidUntil = date('Y-m-d', strtotime('+'.Commerce2QuoteService::getValidityDays().' days'));

		$this->urlRelease = KLink::getRoute('index.php?option=com_configbox&controller=quotes&task=releasePrices', false);
		$this->urlDecline = KLink::getRoute('index.php?option=com_configbox&controller=quotes&task=declineQuote', false);
		$this->urlInternalNote = KLink::getRoute('index.php?option=com_configbox&controller=quotes&task=saveInternalNote', false);
		$this->urlPdf = KLink::getRoute('index.php?option=com_configbox&controller=quotes&task=downloadPdf&output_mode=view_only&id='.(int) $this->record->id, false);

		// The order it became, both ways: the order's page links back here
		if (!empty($this->quote['orderId'])) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `order_number` FROM `#__cbx_order` WHERE `id` = :id AND ".ConfigboxCommerce2Provisional::sqlVisible(), array('id' => (int) $this->quote['orderId']));
			$this->orderNumber = (string) $db->loadResult();
			if ($this->orderNumber !== '') {
				$this->urlOrder = KLink::getRoute('index.php?option=com_configbox&controller=salesorders&task=edit&id='.(int) $this->quote['orderId'], false);
			}
		}

		$this->agentEntries = (int) ConfigboxAgentLogHelper::countLedTo('quote', (int) $this->record->id);
		$this->approvalWaits = $this->getApprovalWaits();
		$this->showsPriceForm = $this->awaitsRelease;
		$this->hasPriceFields = ($this->awaitsRelease && ConfigboxLinePrices::staffMaySetPrices());
		$this->belowListSentences = ConfigboxLinePrices::describeBelowList(ConfigboxLinePrices::getBelowListLines((int) $this->record->id), (string) $this->quote['currency']);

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
		$this->showsPriceForm = ($this->awaitsRelease || $this->maySetPrices);
		$this->hasPriceFields = ($this->showsPriceForm && ConfigboxLinePrices::staffMaySetPrices());
		$this->urlSetPrices = KLink::getRoute('index.php?option=com_configbox&controller=quotes&task=setLinePrices', false);
		$this->prepareDelivery((int) $row->id);

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_quote_line` WHERE `quote_id` = :id", array('id' => (int) $row->id));
		$lineRows = $db->loadObjectList('id');
		$this->lineRows = $lineRows ? $lineRows : array();
		$this->selectionsByLine = $this->lineRows ? ConfigboxSelectionList::resolveLineConfigs(KenedoModel::getModel('ConfigboxModelQuote')->getQuoteLineConfigs(array_keys($this->lineRows))) : array();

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
	 * The quote's delivery and the store's methods for it (part 'delivery' - Rovexo\CbxCore\Sales\Delivery\QuoteDelivery):
	 * a buyer who asks for a quote chooses no delivery, the person who prices the quote adds it.
	 *
	 * @param int $quoteId
	 */
	protected function prepareDelivery($quoteId) {

		$delivery = \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Sales\Delivery\QuoteDelivery::class);
		$this->quoteDelivery = $delivery->find($quoteId);
		$this->urlSetDelivery = KLink::getRoute('index.php?option=com_configbox&controller=quotes&task=setDelivery', false);
		$this->deliveryChoices = array();
		$this->deliveryPlace = '';

		if (!$this->showsPriceForm) {
			return;
		}

		$context = $delivery->getContext($quoteId);
		if ($context->hasAddress()) {
			$this->deliveryPlace = (($context->city !== '') ? $context->city.', ' : '').$context->countryName;
			if ($context->weight >= 1) {
				$this->deliveryPlace .= ' · '.rtrim(rtrim(number_format($context->weight, 2, '.', ''), '0'), '.').' '.\Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Sales\Delivery\DeliverySettings::class)->getWeightUnit();
			}
		}

		foreach ($delivery->getOptions($quoteId) as $key => $option) {
			$price = $option->isFree()
				? KText::_('CBX_DELIVERY_FREE', 'Free')
				: sprintf(KText::_('CBX_DELIVERY_COST_NET', '%s net'), ConfigboxCurrencyHelper::getFormatted($option->net));
			$this->deliveryChoices[$key] = $option->title.' - '.$price;
		}
	}

	/**
	 * Since when the quote waits for an approval - the customer's company's or the store's own.
	 *
	 * @return string[] class => text
	 */
	protected function getApprovalWaits() {

		$waits = array();
		$approval = !empty($this->quote['approval']) ? $this->quote['approval'] : null;
		$storeApproval = !empty($this->quote['storeApproval']) ? $this->quote['storeApproval'] : null;

		if ($approval && $approval['status'] === 'pending' && $this->quote['status'] !== 'converted') {
			$waits['cb-quote-company-approval-requested'] = KText::_('COMMERCE2_QUOTE_WAITS_FOR_COMPANY_APPROVAL', 'Waits for an approval in the customer\'s company').'. '
				.ConfigboxCommerce2Mandate::describeRequest($approval['requestedAt'], $approval['requestedBy'] ? $approval['requestedBy']['name'] : '');
		}

		if ($storeApproval && $storeApproval['status'] === ConfigboxAgentAccess::STORE_PENDING && !empty($storeApproval['requestedAt'])) {
			$waits['cb-quote-store-approval-requested'] = KText::_('AGENT_ORDER_STATUS_WAITING', 'Waiting for your approval').'. '
				.ConfigboxCommerce2Mandate::describeRequest($storeApproval['requestedAt']);
		}

		return $waits;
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
			$db->setPreparedQuery("SELECT `id`, `group_id`, `vat_number` FROM `#__cbx_users` WHERE `platform_user_id` = :uid AND `is_temporary` = 0 ORDER BY `id` LIMIT 1", array('uid' => (int) $party->platform_user_id));
			$account = $db->loadObject();
		}

		if ($company && (string) $company->company_name !== '' && (string) $company->company_name !== (string) $party->display_name) {
			$facts[KText::_('QUOTE_FACT_COMPANY', 'Company')] = (string) $company->company_name;
		}
		$facts[KText::_('QUOTE_FACT_NAME', 'Name')] = (string) $party->display_name;

		$lines = ConfigboxCommerceHelper::getAddressLines(Commerce2QuoteService::decode($row->billing_address_snapshot));
		if ($lines) {
			$facts[KText::_('QUOTE_FACT_BILLING_ADDRESS', 'Billing address')] = implode("\n", $lines);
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

		// The rates frozen with the quote - not the partner's rates of today, which the amounts below do not use.
		if ($this->row && $this->row->commission_pct !== null && $this->row->commission_pct !== '') {
			$facts[KText::_('QUOTE_FACT_COMMISSION', 'Commission')] = ConfigboxCommerceHelper::getFormattedPercent($this->row->commission_pct);
		}
		$overages = array();
		foreach ($this->lineRows as $lineRow) {
			if ($lineRow->overage_pct !== null && $lineRow->overage_pct !== '') {
				$overages[(string) (float) $lineRow->overage_pct] = $lineRow->overage_pct;
			}
		}
		if (count($overages) === 1) {
			$facts[KText::_('QUOTE_FACT_OVERAGE', 'Overage share')] = ConfigboxCommerceHelper::getFormattedPercent(reset($overages));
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

		// Who raised it - where that is not the customer and not the sales partner the box beside names already.
		$raisedBy = !empty($this->quote['raisedBy']) ? $this->quote['raisedBy'] : null;
		$partnerName = ($this->isPartnerQuote && !empty($this->detail['partner'])) ? (string) $this->detail['partner']->company_name : '';
		if ($raisedBy && (int) $row->author_party_id !== (int) $row->customer_party_id && (string) $raisedBy['name'] !== $partnerName) {
			$add('cb-quote-raised-by', KText::_('COMMERCE2_DOC_LABEL_AUTHOR'), (string) $raisedBy['name']);
		}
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
		$db->setPreparedQuery("SELECT `title` FROM `#__cbx_groups` WHERE `id` = :id", array('id' => (int) $groupId));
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
		$this->dealStageKey = ($deal['stageKey'] !== null) ? (string) $deal['stageKey'] : '';
		$labels = Commerce2DealService::statusLabels();
		$date = function($value) {
			return $value ? KenedoTimeHelper::getFormattedOnly($value, 'date') : '';
		};

		$facts = array(
			KText::_('DEAL_LABEL_STATUS', 'Deal') => $labels[$deal['status']],
			KText::_('DEAL_LABEL_STAGE', 'Stage') => ($deal['stageName'] !== null) ? $deal['stageName'] : '—',
			KText::_('DEAL_LABEL_PROBABILITY', 'Win probability') => ($deal['probability'] !== null) ? $deal['probability'].' %' : '—',
			KText::_('DEAL_LABEL_VALUE', 'Value to the customer, net') => ConfigboxCurrencyHelper::getFormattedIn($deal['value'], $deal['currency']),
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


	/**
	 * A line's selections as the customer's pages show them - the one-line summary and "Selections", every
	 * question with its answer by the product's pages, each answer's price
	 * (ConfigboxSelectionList::renderLineDetails(), view selectionlist, template line). Staff see the prices.
	 *
	 * @param int    $lineId
	 * @return string HTML ('' for a line without selections)
	 */
	public function getLineSelectionsHtml($lineId) {
		$items = isset($this->selectionsByLine[(int) $lineId]) ? $this->selectionsByLine[(int) $lineId] : array();
		if (count($items) === 0) {
			return '';
		}
		return ConfigboxSelectionList::renderLineDetails($items, array(
			'showPrices' => true,
			'doc' => $this->row,
			'listClass' => 'small text-body-secondary cb-quote-line-selections',
			'heading' => KText::_('BACKOFFICE_LINE_SELECTIONS', 'Selections'),
		));
	}

	/**
	 * The line's configuration code, or why there is none with "Generate the code again" (view configurationcodeline).
	 *
	 * @param int $lineId
	 * @return string HTML ('' for a line whose product has no code)
	 */
	public function getLineCodeHtml($lineId) {
		$lineRow = isset($this->lineRows[(int) $lineId]) ? $this->lineRows[(int) $lineId] : null;
		if (!$lineRow || ((string) $lineRow->configuration_code === '' && (string) $lineRow->configuration_code_problem === '')) {
			return '';
		}
		return ConfigboxViewConfigurationcodeline::render('quote', $lineRow, ConfigboxPermissionHelper::canMakeConfigurationCodes());
	}

}
