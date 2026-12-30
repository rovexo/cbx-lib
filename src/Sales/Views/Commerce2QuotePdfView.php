<?php

namespace Rovexo\CbxCore\Sales\Views;

use CbSettings;
use Commerce2QuoteService;
use ConfigboxAddressStoreFields;
use ConfigboxBuyerType;
use ConfigboxCommerceEnums;
use ConfigboxCountryHelper;
use ConfigboxCurrencyHelper;
use ConfigboxDomPdfHelper;
use ConfigboxOrderData;
use ConfigboxPdfPage;
use ConfigboxPspHelper;
use ConfigboxSelectionList;
use ConfigboxStoreHelper;
use ConfigboxTaxTreatment;
use ConfigboxTimeZoneHelper;
use ConfigboxUpdateHelper;
use ConfigboxUserHelper;
use ConfigboxVatIdValidation;
use KenedoPlatform;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Framework\Time\Times as KenedoTimeHelper;
use Rovexo\CbxCore\Sales\Views\Commerce2QuotePdfView as ConfigboxViewCommerce2Quotepdf;
use Rovexo\CbxCore\Sales\Views\PdfDocumentView as ConfigboxViewPdfdocument;

use function array_filter;
use function array_merge;
use function array_unshift;
use function array_values;
use function count;
use function in_array;
use function is_array;
use function is_file;
use function krsort;
use function number_format;
use function ob_get_clean;
use function ob_start;
use function round;
use function sprintf;
use function trim;
use function usort;

/**
 * ConfigboxViewCommerce2Quotepdf — the HTML a Commerce 2 quote PDF is rendered from.
 *
 * Fed by Commerce2QuoteDocument: `quote` is the projection (Commerce2QuoteService::projectQuote), so a
 * quote whose prices are not released arrives here WITHOUT its money and the templates simply print
 * what is there.
 *
 * Templates:
 *   default.php  a quote somebody raised for themselves
 *   partner.php  a quote a sales partner raised for one of its customers
 *   customer.php the partner's copy for its customer
 *   order.php    an order confirmation
 *   invoice.php  the invoice of a classic-checkout order (fed by ConfigboxInvoiceDocument) or of a Commerce order
 *                (fed by ConfigboxCommerceInvoice - `invoice.kind` is 'commerce')
 *   head.php, meta.php, lines.php  the parts they share (styles and letterhead; the base data; the lines)
 *
 * Override any of them in the customization folder as templates/commerce2quotepdf/<name>.php.
 */
#[LegacyName('ConfigboxViewCommerce2Quotepdf')]
class Commerce2QuotePdfView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'commerce2quotepdf';

	public $component = 'com_configbox';
	public $controllerName = 'commerce2quotes';

	/** @var array The quote, as Commerce2QuoteService::projectQuote() returns it. SET BEFORE prepareTemplateVars(). */
	public $quote;

	/**
	 * @var ConfigboxPdfPage|null The page being decorated, while the `header_footer` template runs
	 * @see ConfigboxDomPdfHelper::addPageDecoration()
	 */
	public $pdfPage;

	/** @var string The zone the document's times are in - the customer's (see prepareTemplateVars()) */
	public $documentTimeZone = 'UTC';

	/** @var string 'default' | 'partner' | 'customer' (the partner's copy for its customer) | 'order' | 'invoice' */
	public $layout = 'default';

	/** @var string[] The lines of the "offered by" block (customer layout only): the sales company */
	public $offeredByLines = array();

	/** @var object The store's identity (ConfigboxStoreHelper::getStoreRecord) */
	public $shopData;

	/** @var string */
	public $shopCountryName = '';

	/** @var string Absolute file path of the store logo, '' when there is none */
	public $shopLogoPath = '';

	/**
	 * @var ConfigboxViewPdfdocument What every store PDF shares: the styles and the letterhead
	 */
	public $pdfDocument;

	/**
	 * @var bool Whether each line shows its configuration code (made by the product's generator for
	 * the selections, frozen with the line) - the store setting `show_configuration_code`
	 */
	public $showConfigurationCode = false;

	/**
	 * @var array[] line id => the line's selections by the product's pages, in the reader's language
	 *              (ConfigboxSelectionList::groupByPage()); the quote and order layouts - an invoice lists its
	 *              order's selections as the order record has them
	 */
	public $selectionGroups = array();

	/** @var bool Whether the money may be printed */
	public $showPrices = true;

	/** @var string[] The lines of the recipient block: who the document is addressed to */
	public $recipientLines = array();

	/** @var string[] The lines of the "for customer" block (partner layout only) */
	public $customerLines = array();

	/** @var string[] The delivery address, when it differs from the recipient's */
	public $deliveryLines = array();

	/** @var string[] status key => label */
	public $statusLabels = array();

	/**
	 * @var bool B2B: lines and totals net, tax added per rate. B2C: lines and total gross, the tax they
	 * include stated per rate. The customer's group decides (`b2b_mode`), as on the legacy documents.
	 */
	public $b2b = true;

	/**
	 * @var array[] The tax per rate, highest rate first: ['rate' => float, 'taxable' => float,
	 * 'tax' => float, 'name' => string, 'kind' => primary|secondary, and on an invoice maybe 'registration' => "GST no. …"].
	 * From the lines' frozen rates and amounts, never from the current tax settings.
	 */
	public $taxRates = array();

	/**
	 * @var object|null How the document is taxed (ConfigboxTaxTreatment) - its note is printed under the
	 * totals of a VAT-free quote or order, with both VAT IDs.
	 */
	public $taxTreatment = null;

	/**
	 * @var ConfigboxOrderData|null The classic order an invoice is for (invoice layout only) - also what a
	 * payment method's `invoice.php` template reads as `$this->orderRecord`
	 */
	public $orderRecord;

	/**
	 * @var array What only an invoice has (invoice layout only): kind ('commerce' for a Commerce order), number, date,
	 * deliveryDate, orderId, orderNumber (Commerce), buyerReference (Commerce),
	 * orderDate, customerNumber, paymentMethod, paidOn, dueDate, taxExempt ('' | 'intra-eu' | 'export'),
	 * taxNote (ConfigboxTaxTreatment's note, '' for none), customerVatId, sellerVatId, vatIdCheck (status,
	 * checkedAt, ref of the VIES check - null for none). See
	 * ConfigboxInvoiceDocument::asDocument().
	 */
	public $invoice = array();

	/** @var string The host shop's number of the order (order layout, Magento), '' where the order is ConfigBox's own */
	public $hostOrderRef = '';
	/** @var array|null What the host shop charges (ConfigboxStorefrontCommerceHelper::hostOrderCharges), null: as the order says */
	public $hostCharges = null;

	function getDefaultModel() {
		return NULL;
	}

	function prepareTemplateVars() {

		// An invoice is the order's store's; everything else is the current store's
		$storeId = ($this->layout === 'invoice' && $this->orderRecord) ? (int) $this->orderRecord->store_id : null;

		$this->shopData = ConfigboxStoreHelper::getStoreRecord($storeId);
		$this->shopCountryName = !empty($this->shopData->country_id) ? (string) ConfigboxCountryHelper::getCountryName($this->shopData->country_id) : '';

		$logo = !empty($this->shopData->shoplogo) ? KenedoPlatform::p()->getDirDataStore().'/public/shoplogos/'.$this->shopData->shoplogo : '';
		$this->shopLogoPath = ($logo !== '' && is_file($logo)) ? $logo : '';
		$this->pdfDocument = KenedoView::getView('ConfigboxViewPdfdocument')->setStore($storeId);

		$this->showPrices = isset($this->quote['totals']);
		$this->invoice = isset($this->quote['invoice']) ? $this->quote['invoice'] : array();
		$this->selectionGroups = $this->getSelectionGroups();

		// Times on the document are the customer's (the partner's own copy: the partner reading it), with the zone named
		$customerEmail = !empty($this->quote['customer']['email']) ? (string) $this->quote['customer']['email'] : '';
		if ($this->layout === 'invoice' && $this->orderRecord) {
			$this->documentTimeZone = ConfigboxTimeZoneHelper::getCustomerZoneName((int) $this->orderRecord->user_id);
		}
		else {
			$this->documentTimeZone = ($this->layout === 'partner' || $customerEmail === '')
				? KenedoTimeHelper::getOutputTimeZoneName()
				: ConfigboxTimeZoneHelper::getZoneForEmail($customerEmail);
		}
		$this->showConfigurationCode = (CbSettings::getInstance()->get('show_configuration_code') == '1');
		$this->statusLabels = ConfigboxCommerceEnums::quoteStatus();
		$this->b2b = $this->isB2b();
		// A tax-exempt invoice states why instead of a 0% tax row
		$this->taxRates = ($this->showPrices && empty($this->invoice['taxExempt'])) ? $this->getTaxRates() : array();
		$this->addTaxRegistration();
		if (!empty($this->quote['quoteId']) && in_array($this->layout, array('default', 'partner', 'order'), true)) {
			$this->taxTreatment = ($this->layout === 'order')
				? ConfigboxTaxTreatment::forSalesOrder((int) $this->quote['quoteId'])
				: ConfigboxTaxTreatment::forQuote((int) $this->quote['quoteId']);
		}

		$billing = $this->addressLines($this->quote['billingAddress']);
		$shipping = $this->addressLines($this->quote['shippingAddress']);

		if ($this->layout === 'customer') {

			// The partner's copy for its customer: addressed to the customer, offered by the partner.
			$customer = $this->quote['customer'];
			$raisedBy = $this->quote['raisedBy'];

			if (!empty($this->quote['customerUndisclosed'])) {
				$this->recipientLines = array();
			}
			else {
				$this->recipientLines = $billing ? $billing : array_values(array_filter(array($customer ? $customer['name'] : '')));
				if ($billing && $customer && !in_array($customer['name'], $billing, true)) {
					array_unshift($this->recipientLines, $customer['name']);
				}
			}

			$this->offeredByLines = array_values(array_filter(array(
				isset($raisedBy['company']) ? $raisedBy['company'] : '',
				$raisedBy ? $raisedBy['name'] : '',
				$raisedBy ? (string) $raisedBy['email'] : '',
			)));

		}
		elseif ($this->layout === 'partner' || ($this->layout === 'order' && !empty($this->quote['isForACustomer']))) {

			// Addressed to the sales company (its person, when the company is not on record yet).
			$raisedBy = $this->quote['raisedBy'];
			$this->recipientLines = array_values(array_filter(array(
				isset($raisedBy['company']) ? $raisedBy['company'] : '',
				$raisedBy ? $raisedBy['name'] : '',
				$raisedBy ? (string) $raisedBy['email'] : '',
			)));

			// The customer the quote is for: the billing address chosen for it, or just the name.
			$customer = $this->quote['customer'];
			$this->customerLines = $billing ? $billing : array_values(array_filter(array(
				$customer ? $customer['name'] : '',
				$customer ? (string) $customer['email'] : '',
			)));

			if ($billing && $customer && !in_array($customer['name'], $billing, true)) {
				array_unshift($this->customerLines, $customer['name']);
			}

			// The partner keeps its customer to itself: the block says so instead of repeating the partner.
			if (!empty($this->quote['customerUndisclosed'])) {
				$this->customerLines = array(KText::_('COMMERCE2_PDF_CUSTOMER_UNDISCLOSED', 'Not disclosed'));
				if ($billing) {
					$this->recipientLines = $billing;
					if (isset($raisedBy['company']) && !in_array($raisedBy['company'], $billing, true)) {
						array_unshift($this->recipientLines, $raisedBy['company']);
					}
				}
			}

		}
		else {

			$customer = $this->quote['customer'];
			$this->recipientLines = $billing ? $billing : array_values(array_filter(array(
				$customer ? $customer['name'] : '',
				$customer ? (string) $customer['email'] : '',
			)));

		}

		if ($shipping && $shipping !== $billing) {
			$this->deliveryLines = $shipping;
		}
	}

	/**
	 * Whether the document shows net prices: the B2B setting of the group of the customer it is for. A
	 * sales partner's own copy is a business document and always net. No customer account (a guest
	 * quote) means the store's default customer group.
	 *
	 * @return bool
	 */
	/**
	 * The lines' selections as the quote and order pages list them: by the product's pages, in the reader's
	 * language where the question and the answer still exist, else as frozen (ConfigboxSelectionList).
	 *
	 * @return array[] line id => groups
	 */
	protected function getSelectionGroups() {
		// A classic order's invoice lists the selections as its order record has them; a Commerce order's invoice reads
		// the order's lines like the order confirmation
		$commerceInvoice = ($this->layout === 'invoice' && isset($this->invoice['kind']) && $this->invoice['kind'] === 'commerce');
		if (($this->layout === 'invoice' && !$commerceInvoice) || empty($this->quote['lines'])) {
			return array();
		}
		$lineIds = array();
		foreach ($this->quote['lines'] as $line) {
			if (!empty($line['lineId'])) {
				$lineIds[] = (int) $line['lineId'];
			}
		}
		if (!$lineIds) {
			return array();
		}
		$table = ($this->layout === 'order' || $commerceInvoice) ? '#__cbx_order_line_config' : '#__cbx_quote_line_config';
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `".$table."` WHERE `line_id` IN (:ids) ORDER BY `line_id`, `ordering`, `id`", array('ids' => $lineIds));
		$configsByLine = array();
		foreach ((array) $db->loadObjectList() as $config) {
			$configsByLine[(int) $config->line_id][] = $config;
		}
		$groups = array();
		foreach (ConfigboxSelectionList::resolveLineConfigs($configsByLine) as $lineId => $items) {
			$groups[$lineId] = ConfigboxSelectionList::groupByPage($items);
		}
		return $groups;
	}

	protected function isB2b() {

		// The invoice brings the order's frozen group setting along
		if (isset($this->quote['b2b'])) {
			return (bool) $this->quote['b2b'];
		}

		if ($this->layout === 'partner') {
			return true;
		}

		$customer = $this->quote['customer'];
		$groupId = null;

		if ($customer) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT u.`group_id` FROM `#__cbx_party` AS p
				JOIN `#__cbx_users` AS u ON u.`platform_user_id` = p.`platform_user_id` AND u.`is_temporary` = 0
				WHERE p.`id` = :partyId ORDER BY u.`id` LIMIT 1", array('partyId' => (int) $customer['partyId']));
			$groupId = $db->loadResult();
		}

		if (!$groupId) {
			$groupId = CbSettings::getInstance()->get('default_customer_group_id');
		}

		$group = $groupId ? ConfigboxUserHelper::getGroupData((int) $groupId) : null;

		// "I'm buying as": a private person saw prices with VAT at the checkout, in any group - their documents say the same
		if ($this->getDocumentBuyerType() === ConfigboxBuyerType::TYPE_PRIVATE) {
			return false;
		}

		return $group ? (bool) $group->b2b_mode : true;
	}

	/**
	 * The buyer type recorded on this document (ConfigboxBuyerType): the order's for an order or a Commerce invoice, the
	 * quote's otherwise.
	 *
	 * @return string private | company | '' (not recorded)
	 */
	protected function getDocumentBuyerType() {

		$commerceInvoice = ($this->layout === 'invoice' && isset($this->quote['invoice']['kind']) && $this->quote['invoice']['kind'] === 'commerce');
		if ($commerceInvoice) {
			$table = '#__cbx_order';
			$id = (int) ($this->quote['invoice']['orderId'] ?? 0);
		}
		else {
			$table = ($this->layout === 'order') ? '#__cbx_order' : '#__cbx_quote';
			$id = ($this->layout === 'invoice') ? 0 : (int) ($this->quote['quoteId'] ?? 0);
		}

		if (!$id || !ConfigboxUpdateHelper::tableFieldExists($table, 'buyer_type')) {
			return '';
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `buyer_type` FROM `".$table."` WHERE `id` = :id", array('id' => $id));
		return ConfigboxBuyerType::normalize($db->loadResult());
	}

	/**
	 * An invoice names the store's registration number for a tax other than EU VAT (Store information, shoptaxregno)
	 * beside the first tax with a name of its own: "GST 5 % on 2,380.00 (GST no. 123456789 RT0001)" - in
	 * $this->taxRates[]['registration'], which part 'lines' prints. Nothing when the store has no number, on other
	 * documents, and where the taxes carry no name (EU VAT: the VAT ID is in the footer).
	 */
	protected function addTaxRegistration() {

		$number = trim((string) ($this->shopData->shoptaxregno ?? ''));
		if ($number === '' || $this->layout !== 'invoice') {
			return;
		}

		foreach ($this->taxRates as $index => $taxRate) {
			if (!empty($taxRate['name']) && (!isset($taxRate['kind']) || $taxRate['kind'] !== 'secondary')) {
				// %1$s the tax's name (GST, HST ...), %2$s the number
				$this->taxRates[$index]['registration'] = sprintf(KText::_('COMMERCE2_PDF_TAX_REGISTRATION', '%1$s no. %2$s'), $taxRate['name'], $number);
				return;
			}
		}
	}

	/**
	 * The tax per rate, from the lines' frozen rate and tax amount. A single rate takes the document's
	 * stored tax total, so the row and the total can never differ by a rounding cent.
	 *
	 * @return array[]
	 */
	protected function getTaxRates() {

		$rates = array();

		// A quote or an order: the tax per rate it carries - the frozen rate rows, the figures its page
		// and the API show. The invoice (from a classic order) adds its lines up below.
		if (isset($this->quote['totals']['taxes']) && is_array($this->quote['totals']['taxes'])) {
			$named = false;
			foreach ($this->quote['totals']['taxes'] as $tax) {
				// A tax with a name of its own (GST, PST ...: ConfigboxTaxRates) prints it; '' for the usual one
				$name = (isset($tax['name']) && !Commerce2QuoteService::isDefaultTaxName($tax['name'])) ? (string) $tax['name'] : '';
				$named = $named || ($name !== '') || isset($tax['kind']) && $tax['kind'] === 'secondary';
				$rates[] = array('rate' => (float) $tax['rate'], 'taxable' => (float) $tax['taxable'], 'tax' => (float) $tax['amount'], 'name' => $name, 'kind' => isset($tax['kind']) ? (string) $tax['kind'] : 'primary');
			}
			// Two taxes of one place stay in their order (GST, then PST)
			if (!$named) {
				usort($rates, function ($a, $b) { return ($b['rate'] <=> $a['rate']); });
			}
			return $rates;
		}

		foreach ($this->quote['lines'] as $line) {
			if (!isset($line['taxRate'])) {
				continue;
			}
			$key = number_format((float) $line['taxRate'], 4, '.', '');
			if (!isset($rates[$key])) {
				$rates[$key] = array('rate' => (float) $line['taxRate'], 'taxable' => 0.0, 'tax' => 0.0);
			}
			$rates[$key]['taxable'] += (float) $line['lineTotalNet'];
			$rates[$key]['tax'] += (float) $line['taxAmount'];
		}

		krsort($rates, SORT_NUMERIC);
		$rates = array_values($rates);

		if (count($rates) === 1) {
			$rates[0]['tax'] = (float) $this->quote['totals']['tax'];
		}

		return $rates;
	}

	/**
	 * A line's unit price and line total as the document shows them: net in B2B, with the line's frozen
	 * tax in B2C.
	 *
	 * @param array $line
	 * @return float[] [unit, total]
	 */
	function linePrices(array $line) {

		$unit = (float) $line['unitPriceNet'];
		$total = (float) $line['lineTotalNet'];

		if (!$this->b2b) {
			$unit = round($unit * (1 + (float) $line['taxRate'] / 100), 4);
			$total = $total + (float) $line['taxAmount'];
		}

		return array($unit, $total);
	}

	/**
	 * A frozen address snapshot as printable lines.
	 *
	 * @param array|null $address
	 * @return string[]
	 */
	protected function addressLines($address) {

		if (!is_array($address)) {
			return array();
		}

		// The recipient, then the company - each once (a company address often names the company as its
		// recipient too).
		$lines = ConfigboxCountryHelper::getAddressNameLines(
			isset($address['recipient_name']) ? $address['recipient_name'] : '',
			isset($address['organization']) ? $address['organization'] : ''
		);

		foreach (array('line1', 'line2') as $key) {
			if (!empty($address[$key])) {
				$lines[] = (string) $address[$key];
			}
		}

		$city = trim((isset($address['postal_code']) ? $address['postal_code'] : '').' '.(isset($address['city']) ? $address['city'] : ''));
		if ($city !== '') {
			$lines[] = $city;
		}

		$region = ConfigboxCountryHelper::getRegionLine(isset($address['country_code']) ? $address['country_code'] : '', isset($address['subdivision_code']) ? $address['subdivision_code'] : '');
		if ($region !== '') {
			$lines[] = $region;
		}

		if (!empty($address['tax_id'])) {
			$lines[] = KText::_('COMMERCE2_PARTNER_FIELD_TAX_ID', 'VAT ID').': '.$address['tax_id'];
		}

		// The fields the store added to the address
		return array_merge($lines, ConfigboxAddressStoreFields::getSnapshotLines($address));
	}

	/**
	 * The HTML a classic order's payment method adds to its invoice (the method's `invoice.php` in its
	 * PSP connector folder - bank details of a payment service, say). Included with this view as `$this`,
	 * so it reads `$this->orderRecord`. '' when there is none.
	 *
	 * @return string
	 */
	function getPaymentMethodInvoiceHtml() {

		$connectorName = isset($this->orderRecord->payment->connector_name) ? (string) $this->orderRecord->payment->connector_name : '';
		$folder = ($connectorName !== '') ? ConfigboxPspHelper::getPspConnectorFolder($connectorName) : '';

		if ($folder === '' || !is_file($folder.'/invoice.php')) {
			return '';
		}

		ob_start();
		include($folder.'/invoice.php');
		return (string) ob_get_clean();
	}

	/**
	 * When this document was issued (stored UTC time) - the date it prints, the same on every render.
	 * A quote is issued when its prices are released (a quote priced at once: when it was made), an
	 * order when it was placed, an invoice when it was released.
	 *
	 * @return string
	 */
	function issuedAt() {
		if ($this->layout === 'invoice') {
			return (string) $this->invoice['date'];
		}
		if ($this->layout !== 'order' && !empty($this->quote['releasedAt'])) {
			return (string) $this->quote['releasedAt'];
		}
		return (string) $this->quote['createdAt'];
	}

	/**
	 * A stored (UTC) time as a date on this document, in the zone of the reader it is for.
	 *
	 * @param string $time
	 * @return string
	 */
	/**
	 * The line a VAT-free document prints under the buyer's VAT ID: that VIES confirmed it, when, and the consultation
	 * number - '' when the ID was not confirmed or no check was recorded (ConfigboxVatIdValidation).
	 *
	 * @param string $status    The check's status (valid, ...)
	 * @param string $checkedAt UTC
	 * @param string $ref       The consultation number, '' for none
	 * @return string
	 */
	function vatIdProofLine($status, $checkedAt, $ref) {
		if ($status !== ConfigboxVatIdValidation::STATUS_VALID || (string) $checkedAt === '') {
			return '';
		}
		return ((string) $ref !== '')
			? sprintf(KText::_('VAT_ID_DOCUMENT_CONFIRMED_REF', 'VAT ID confirmed by VIES on %1$s, consultation number %2$s'), $this->documentDate($checkedAt), $ref)
			: sprintf(KText::_('VAT_ID_DOCUMENT_CONFIRMED', 'VAT ID confirmed by VIES on %s'), $this->documentDate($checkedAt));
	}

	function documentDate($time) {
		return ($time === '' || $time === null) ? '' : KenedoTimeHelper::getFormattedIn($time, 'date', $this->documentTimeZone);
	}

	/**
	 * What a discount on the whole document takes off its tax (positive) - for the lines of a B2C
	 * document, which show the discount with its tax.
	 *
	 * @return float
	 */
	function getDiscountTax() {
		$tax = 0.0;
		foreach (isset($this->quote['totals']['discountByRate']) ? $this->quote['totals']['discountByRate'] : array() as $row) {
			$tax += (float) $row['tax'];
		}
		return $tax;
	}

	/**
	 * A decimal string from the projection, formatted for the page in the quote's currency.
	 *
	 * @param string $amount
	 * @return string
	 */
	function money($amount) {
		return hsc(ConfigboxCurrencyHelper::getFormatted((float) $amount, false).' '.$this->quote['currency']);
	}

}
