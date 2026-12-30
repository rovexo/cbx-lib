<?php

namespace Rovexo\CbxCore\Sales\Views;

use CbSettings;
use ConfigboxBuyingOptions;
use ConfigboxOrderData;
use ConfigboxPermissionHelper;
use ConfigboxStepAddresses;
use ConfigboxStorefrontCatalogHelper;
use ConfigboxUserHelper;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\NotFoundException as KenedoNotFoundException;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Models\OrderRecordModel as ConfigboxModelOrderRecord;
use Rovexo\CbxCore\Sales\Models\RfqModel as ConfigboxModelRfq;
use Rovexo\CbxCore\Sales\Views\RfqThankYouView as ConfigboxViewRfqthankyou;

#[LegacyName('ConfigboxViewRfqthankyou')]
class RfqThankYouView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'rfqthankyou';

	public $component = 'com_configbox';
	public $controllerName = '';

	/**
	 * @var boolean $showQuotationDownload Indicates if download button should be shown. Depends on customer group settings.
	 */
	public $showQuotationDownload;

	/**
	 * @var boolean $showQuotationEmail Indicates if email dispatch confirmation should be shown. Depends on customer group settings.
	 */
	public $showQuotationEmail;

	/**
	 * @var boolean $showRequestConfirmation Indicates if only confirmation of request should be shown. Depends on customer group settings.
	 */
	public $showRequestConfirmation;

	/**
	 * @var string $urlQuotationDownload URL to the quotation PDF download.
	 */
	public $urlQuotationDownload;

	/**
	 * @var boolean $showContinueButton Indicates if there should be a continue button
	 */
	public $showContinueButton;

	/**
	 * @var string $urlContinueShopping URL to default product list.
	 */
	public $urlContinueShopping;
	/**
	 * @var boolean $showAccountLink Indicates if account link should be shown. Depends on if customer is logged in.
	 */
	public $showAccountLink;

	/**
	 * @var string $urlAccount URL to customer account page.
	 */
	public $urlAccount;

	/**
	 * @var string $trackingCode HTML with tracking. Written to by template tracking_code.
	 */
	public $trackingCode;

	/**
	 * @var ConfigboxOrderData $orderRecord Object holding all order information.
	 * @see ConfigboxModelOrderrecord::getOrderRecord()
	 */
	public $orderRecord;

	/**
	 * @return ConfigboxModelRfq $model
	 */
	public function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelRfq');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/storefront.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/checkout.css';
		return $urls;
	}

	function prepareTemplateVars() {

		$orderModel = KenedoModel::getModel('ConfigboxModelOrderrecord');
		$orderId = KRequest::getInt('order_id');

		// The thanks are for a request the visitor has made (the staff may look at it)
		if ($orderModel->orderBelongsToUser($orderId) == false && ConfigboxPermissionHelper::canSeeOrders() !== true) {
			throw new KenedoNotFoundException(KText::_('Quotation not found.'), 404);
		}

		// Get group info
		$groupId = ConfigboxUserHelper::getGroupId();
		$group = ConfigboxUserHelper::getGroupData($groupId);

		// Check if the user can actually request quotations
		if ($group->enable_request_quotation == false) {
			echo 'Quotation requests are not enabled';
			return;
		}

		// Set defaults
		$this->showQuotationDownload = false;
		$this->showQuotationEmail = false;
		$this->showRequestConfirmation = false;

		// Put the order record in the view (for use in tracking template)
		$this->orderRecord = $orderModel->getOrderRecord($orderId);

		// The store names the price first: no quotation yet, neither to download nor in a mail
		if ($this->orderRecord && ConfigboxBuyingOptions::needsStorePrice($this->orderRecord)) {
			$this->showRequestConfirmation = true;
		}
		// If quote downloads are enabled, generate the download URL and indicate
		elseif ($group->quotation_download == true) {
			$this->urlQuotationDownload = KLink::getRoute('index.php?option=com_configbox&view=quotation&order_id='.$orderId);
			$this->showQuotationDownload = true;
		}
		elseif ($group->quotation_email == true) {
			$this->showQuotationEmail = true;
		}
		else {
			$this->showRequestConfirmation = true;
		}

		// Add the continue shopping URL
		$listId = CbSettings::getInstance()->get('continue_list_id');
		// Where the host has the product pages (Magento) no list is chosen: the link goes to the shop's start page.
		if ($listId || KenedoPlatform::p()->hostOwnsProductPages()) {
			$this->showContinueButton = true;
			$this->urlContinueShopping = ConfigboxStorefrontCatalogHelper::getProductListUrl($listId);
		}
		else {
			$this->showContinueButton = false;
			$this->urlContinueShopping = '';
		}

		// See if we can show the account link
		$loggedIn = KenedoPlatform::p()->isLoggedIn();

		if ($loggedIn) {
			$this->urlAccount = KLink::getRoute('index.php?option=com_configbox&view=user');
			$this->showAccountLink = true;
		}
		else {
			$this->urlAccount = '';
			$this->showAccountLink = false;
		}

		// Get tracking code (comes from overridden templates, empty otherwise)
		$this->trackingCode = $this->getViewOutput('tracking_code');

		ConfigboxStepAddresses::describePage(KText::_('Thank you'));

		$this->addViewCssClasses();

	}
	
}