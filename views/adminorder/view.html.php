<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewAdminorder extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'adminorders';

	/**
	 * The order screen's three mutations (status, release invoice, upload invoice) are driven from
	 * JS now - they call the endpoint, read the answer and then decide what to show, rather than
	 * posting a form that mutates and redirects.
	 *
	 * @return string[]
	 */
	/** @var array The frozen materials of the order, see ConfigboxBomHelper::getFrozenMaterialsOfOrder() */
	public $materials;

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

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/adminOrders::initOrderOnce';
		return $calls;
	}

	/**
	 * @return string[]
	 */
	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/adminOrders::initOrderEach';
		return $calls;
	}

	/**
	 * @var ConfigboxOrderData $orderRecord as from ConfigboxModelOrderrecord::getOrderRecord()
	 * @see ConfigboxModelOrderrecord::getOrderRecord()
	 */
	public $orderRecord;

	/**
	 * @var string HTML for the order record
	 * @see ConfigboxViewRecord
	 */
	public $orderRecordHtml;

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

	}
	
}