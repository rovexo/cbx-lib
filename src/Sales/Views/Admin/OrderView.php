<?php

namespace Rovexo\CbxCore\Sales\Views\Admin;

use CbSettings;
use ConfigboxBomHelper;
use ConfigboxBomPushHelper;
use ConfigboxOrderData;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Models\InvoiceModel as ConfigboxModelInvoice;
use Rovexo\CbxCore\Sales\Models\OrderRecordModel as ConfigboxModelOrderRecord;
use Rovexo\CbxCore\Sales\Views\Admin\OrderView as ConfigboxViewAdminorder;
use Rovexo\CbxCore\Sales\Views\RecordView as ConfigboxViewRecord;

use function array_filter;
use function array_values;
use function trim;

#[LegacyName('ConfigboxViewAdminorder')]
class OrderView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminorder';

	public $component = 'com_configbox';
	public $controllerName = 'adminorders';

	/** @var array The frozen materials of the order, see ConfigboxBomHelper::getFrozenMaterialsOfOrder() */
	public $materials;

	/** @var int The order the materials belong to: an order record's id, or a Commerce order's when read-only */
	public $materialsOrderId = 0;

	/** @var bool Show the materials without corrections, downloads and hand-over (Commerce orders) */
	public $materialsReadOnly = false;

	/** @var string The remote picker's search URL for the add-a-part select when the catalogue is large, else '' */
	public $materialsPartsSearchUrl;

	/** @var object[] The hand-overs of the order's materials to an ERP, newest first */
	public $materialsPushes;

	/** @var array[] The sources that can take the order: [{id, title}] */
	public $materialsPushSources;

	/** @var bool */
	public $materialsShowCosts;

	/** @var array<int, string> part id => label, for adding a line by hand */
	public $materialsParts;

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/bom.css';
		return $urls;
	}

	/**
	 * The order screen's three mutations (status, release invoice, upload invoice) are driven from
	 * JS now - they call the endpoint, read the answer and then decide what to show, rather than
	 * posting a form that mutates and redirects.
	 *
	 * @return string[]
	 */
	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/adminOrders::initOrderOnce';
		return $calls;
	}

	/**
	 * @var ConfigboxOrderData $orderRecord as from ConfigboxModelOrderrecord::getOrderRecord()
	 * @see ConfigboxModelOrderrecord::getOrderRecord()
	 */
	public $orderRecord;

	/** @var string The VAT ID check panel (ConfigboxViewAdminvatidcheck), '' for an order without a VAT ID */
	public $vatIdCheckHtml = '';

	/**
	 * @var string HTML for the order record
	 * @see ConfigboxViewRecord
	 */
	public $orderRecordHtml;

	/** @var array[] Who and where it is billed to, see ConfigboxCommerceHelper::getFactListHtml() */
	public $billingFacts = array();

	/** @var array[] Where it is delivered to; empty when that is the billing address */
	public $shippingFacts = array();

	/** @var array[] The order's other facts: language, VAT, the buyer's comment */
	public $otherFacts = array();

	/** @var array[] The values a customization stored with the order (custom_1 to custom_4) */
	public $customFacts = array();

	/**
	 * @var string HTML for the order status dropdown
	 */
	public $statusSelect;

	/**
	 * @var object Data about the invoice.
	 * @see ConfigboxModelInvoice::getInvoiceData
	 */
	public $invoiceData;

	/**
	 * @var string Invoice prefix
	 * @see ConfigboxModelInvoice::getInvoicePrefix
	 */
	public $invoicePrefix;

	/**
	 * @var string The next possible invoice serial
	 * @see ConfigboxModelInvoice::getNextInvoiceSerial
	 */
	public $nextInvoiceSerial;

	/**
	 * @var boolean Indicates if the link to the platform user page should be shown. Depends on if customers get linked on the platform and if it's possible to link there directly.
	 */
	public $showPlatformUserEditLink;

	/**
	 * @var string Complete URL to the platform user's edit page.
	 */
	public $urlPlatformUserEditForm;

	/**
	 * @var boolean Indicates if invoicing features should show
	 * @see CbSettings::$enable_invoicing
	 */
	public $showInvoicingBox;

	/**
	 * @var int Shows the mode
	 * @see CbSettings::$invoice_generation
	 */
	public $invoiceGenerationMode;

	/**
	 * @var boolean Indicates if the platform user edit screen can be navigated to directly (works on Joomla 2.5, not on 3)
	 */
	public $platformUserEditFormIsReachable;

	/**
	 * @var boolean Indicates if the current user can edit platform users
	 */
	public $userCanEditPlatformUsers;

	/**
	 * @return ConfigboxModelOrderrecord
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelOrderrecord');
	}

	function display() {

		$this->prepareTemplateVars();

		if (!$this->orderRecord) {
			$this->renderView('notfound');
		}
		else {
			$this->renderView();
		}

	}

	function prepareTemplateVars() {

		// Get the requested record record ID
		$cid = KRequest::getArray('cid');
		if ($cid) {
			$orderRecordId = $cid[0];
		}
		else {
			$orderRecordId = KRequest::getInt('id');
		}

		// And the view CSS classes
		$this->addViewCssClasses();

		// Get the order record
		$orderModel = KenedoModel::getModel('ConfigboxModelOrderrecord');
		$this->orderRecord = $orderModel->getOrderRecord($orderRecordId);

		if (!$this->orderRecord) {
			return;
		}

		// The frozen materials list, with what a production planner needs to correct it.
		$this->materials = ConfigboxBomHelper::isAvailable() ? ConfigboxBomHelper::getFrozenMaterialsOfOrder($orderRecordId) : array('hasLines' => false);
		$this->materialsOrderId = (int) $this->orderRecord->id;
		$this->materialsShowCosts = ConfigboxBomHelper::currentUserMaySeeCosts();
		$this->materialsParts = array();
		$this->materialsPartsSearchUrl = '';
		$this->materialsPushes = array();
		$this->materialsPushSources = array();
		if ($this->materials['hasLines']) {
			// The add-a-part select: every part while the catalogue is small, a server-side search
			// once it is large - the row form's part picker decides, so both behave the same.
			$partPicker = KenedoModel::getModel('ConfigboxModelBomItems')->getProperties()['part_id'];
			if ($partPicker->usesRemotePicker()) {
				$this->materialsPartsSearchUrl = $partPicker->getPickerSearchUrl();
			}
			else {
				foreach (KenedoModel::getModel('ConfigboxModelParts')->getRecordsForPicker() as $part) {
					$this->materialsParts[(int) $part->id] = $part->part_number.' - '.$part->title;
				}
			}
			$this->materialsPushes = ConfigboxBomPushHelper::getPushesOfOrder($orderRecordId);
			foreach (ConfigboxBomPushHelper::getPushableSources() as $source) {
				$this->materialsPushSources[] = array('id' => $source['id'], 'title' => $source['title']);
			}
		}

		// The VAT ID check the order was taxed with (part vatidcheck)
		$this->vatIdCheckHtml = KenedoView::getView('ConfigboxViewAdminvatidcheck')->setDocument('classic', (int) $this->orderRecord->id)->getViewOutput('default');

		$this->showInvoicingBox = CbSettings::getInstance()->get('enable_invoicing');
		$this->invoiceGenerationMode = CbSettings::getInstance()->get('invoice_generation');

		$invoiceModel = KenedoModel::getModel('ConfigboxModelInvoice');

		// Get invoice data in there
		$this->invoiceData = $invoiceModel->getInvoiceData($orderRecordId);

		// Info about the next invoice serial
		$this->nextInvoiceSerial = $invoiceModel->getNextInvoiceSerial();

		// The invoice prefix
		$this->invoicePrefix = $invoiceModel->getInvoicePrefix();

		// Get the HTML for the order record
		if ($this->orderRecord) {
			// Get the order record view HTML
			$orderRecordView = KenedoView::getView('ConfigboxViewRecord');
			$orderRecordView->orderRecord = $this->orderRecord;
			$orderRecordView->showIn = 'shopmanager';
			$orderRecordView->showChangeLinks = false;
			$orderRecordView->showProductDetails = true;
			$orderRecordHtml = $orderRecordView->getHtml();
			$this->orderRecordHtml = $orderRecordHtml;
		}
		else {
			$this->orderRecordHtml = '';
		}

		// In some platforms, we can bring the user to the customer's platform user account page
		$userEditFormReachable = KenedoPlatform::p()->platformUserEditFormIsReachable();
		$userCanEditUsers = KenedoPlatform::p()->userCanEditPlatformUsers();

		$this->platformUserEditFormIsReachable = $userEditFormReachable;
		$this->userCanEditPlatformUsers = $userCanEditUsers;

		// Get the link in
		if ($userEditFormReachable && $userCanEditUsers && !empty($this->orderRecord->orderAddress->platform_user_id)) {
			$this->showPlatformUserEditLink = true;
			$this->urlPlatformUserEditForm = KenedoPlatform::p()->getPlatformUserEditUrl($this->orderRecord->orderAddress->platform_user_id);
		}
		else {
			$this->showPlatformUserEditLink = false;
		}

		// Status drop-down, used for changing order status
		$statusSelect = $orderModel->getStatusDropDown($this->orderRecord->status);
		$this->statusSelect = $statusSelect;

		$this->billingFacts = $this->getAddressFacts('billing');
		$this->shippingFacts = ($this->orderRecord->orderAddress->shipping_same_as_billing == 0) ? $this->getAddressFacts('shipping') : array();
		$this->otherFacts = $this->getOtherFacts();

		for ($i = 1; $i <= 4; $i++) {
			if (!empty($this->orderRecord->{'custom_'.$i})) {
				$this->customFacts[] = array('label' => KText::sprintf('Custom Field %s', $i), 'text' => $this->orderRecord->{'custom_'.$i});
			}
		}

	}

	/**
	 * The filled-in fields of one of the order's addresses.
	 *
	 * @param string $type 'billing' or 'shipping'
	 * @return array[] See ConfigboxCommerceHelper::getFactListHtml()
	 */
	protected function getAddressFacts($type) {

		$address = $this->orderRecord->orderAddress;
		// The gender comes with the salutation; a person without one has the default, which says nothing.
		$gender = ($address->{$type.'_salutation'}) ? (string) $address->{$type.'_gender'} : '';
		$email = (string) $address->{$type.'_email'};

		$facts = array(
			array('label' => KText::_('Company'), 'text' => $address->{$type.'_company_name'}),
			array('label' => KText::_('Gender'), 'text' => ($gender === '') ? '' : (($gender === '1') ? KText::_('Male') : KText::_('Female'))),
			array('label' => KText::_('Salutation'), 'text' => $address->{$type.'_salutation'}),
			array('label' => KText::_('First Name'), 'text' => $address->{$type.'_first_name'}),
			array('label' => KText::_('Last Name'), 'text' => $address->{$type.'_last_name'}),
			array('label' => KText::_('Address 1'), 'text' => $address->{$type.'_address_line_1'}),
			array('label' => KText::_('Address 2'), 'text' => $address->{$type.'_address_line_2'}),
			array('label' => KText::_('ZIP Code'), 'text' => $address->{$type.'_postal_code'}),
			array('label' => KText::_('City'), 'text' => $address->{$type.'_city'}),
			array('label' => KText::_('County'), 'text' => $address->{$type.'_county'}),
			array('label' => KText::_('Country'), 'text' => $address->{$type.'_country_name'}),
			array('label' => KText::_('State'), 'text' => $address->{$type.'_state_name'}),
			array('label' => KText::_('Email'), 'text' => $email, 'url' => 'mailto:'.$email),
			array('label' => KText::_('Phone'), 'text' => $address->{$type.'_phone'}),
		);

		return array_values(array_filter($facts, function($fact) {
			return trim((string) $fact['text']) !== '';
		}));

	}

	/**
	 * @return array[] See ConfigboxCommerceHelper::getFactListHtml()
	 */
	protected function getOtherFacts() {

		$address = $this->orderRecord->orderAddress;
		$orNone = function($text) {
			return (trim((string) $text) !== '') ? $text : '—';
		};

		$facts = array(
			array('label' => KText::_('Billing address same as delivery'), 'text' => ($address->shipping_same_as_billing == 1) ? KText::_('CBYES') : KText::_('CBNO')),
			array('label' => KText::_('Newsletter'), 'text' => ($address->newsletter == 1) ? KText::_('CBYES') : KText::_('CBNO')),
			array('label' => KText::_('Preferred Language'), 'text' => $orNone($address->language_name)),
			array('label' => KText::_('VAT IN'), 'text' => $orNone($address->vat_number)),
			array('label' => KText::_('TAX_TREATMENT_LABEL', 'VAT'), 'text' => $orNone($this->orderRecord->taxTreatment->label), 'class' => 'order-tax-treatment'),
			array('label' => KText::_('Platform User ID'), 'text' => $orNone($address->platform_user_id)),
		);

		if ($this->orderRecord->transaction_id) {
			$facts[] = array('label' => KText::_('Transaction ID'), 'text' => $this->orderRecord->transaction_id);
		}

		$facts[] = array('label' => KText::_('Comment'), 'text' => $orNone($this->orderRecord->comment));

		return $facts;

	}

}