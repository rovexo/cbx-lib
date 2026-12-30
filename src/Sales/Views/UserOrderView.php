<?php

namespace Rovexo\CbxCore\Sales\Views;

use ConfigboxBuyingOptions;
use ConfigboxConfiguratorApiHelper;
use ConfigboxOrderData;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Models\OrderRecordModel as ConfigboxModelOrderRecord;
use Rovexo\CbxCore\Sales\Views\RecordView as ConfigboxViewRecord;
use Rovexo\CbxCore\Sales\Views\UserOrderView as ConfigboxViewUserorder;

use function intval;

#[LegacyName('ConfigboxViewUserorder')]
class UserOrderView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'userorder';

	public $component = 'com_configbox';
	public $controllerName = '';

	/**
	 * @var ConfigboxOrderData $orderRecord
	 * @see ConfigboxModelOrderrecord::getOrderRecord
	 */
	public $orderRecord;

	/**
	 * @var string $urlBackToAccount
	 */
	public $urlBackToAccount;

	/**
	 * @var string $urlCheckoutOrder
	 */
	public $urlCheckoutOrder;

	/**
	 * @var bool $canCheckout Indicates if the customer can checkout. Depends on customer group settings.
	 */
	public $canCheckout;

	/**
	 * @var string $orderRecordHtml
	 * @see ConfigboxViewRecord
	 */
	public $orderRecordHtml;

	/**
	 * @var string $orderStatusString The readable title of the status ('Ordered', 'In Checkout' etc)
	 */
	public $orderStatusString;

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/storefront.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/checkout.css'; // the order's table
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/userorder.css';
		return $urls;
	}

	function display() {

		$this->prepareTemplateVars();

		// Show not found if no order record
		if (empty($this->orderRecord)) {
			$this->renderView('notfound');
			return;
		}

		// Check if order belongs to user
		$orderModel = KenedoModel::getModel('ConfigboxModelOrderrecord');
		$orderId = KRequest::getInt('order_id');
		$doesBelong = $orderModel->orderBelongsToUser($orderId);

		// Show not found if order does not belong to the user
		if ($doesBelong == false) {
			$this->renderView('notfound');
			return;
		}

		$this->renderView();

	}

	/**
	 * @return string "Order 123" - the heading and the browser's title; '' for an order that is not the visitor's
	 */
	function getPageTitle() {
		return $this->orderRecord ? KText::sprintf('COMMERCE2_PAYMENT_STRIPE_LINE_NAME', (int) $this->orderRecord->id) : '';
	}

	function prepareTemplateVars() {

		// Get the order id
		$orderId = KRequest::getInt('order_id');

		// Get the model
		$orderModel = KenedoModel::getModel('ConfigboxModelOrderrecord');

		// Check if order belongs to user
		$doesBelong = $orderModel->orderBelongsToUser($orderId);

		// Abort if order does not belong
		if ($doesBelong == false) {
			return;
		}

		// Get the order record
		$orderRecord = $orderModel->getOrderRecord($orderId);

		// Abort if there's no order record
		if (!$orderRecord) {
			return;
		}

		// Put order record display into view
		$view = KenedoView::getView('ConfigboxViewRecord');
		$view->orderRecord = $orderRecord;
		$view->showIn = 'confirmation';
		$view->showChangeLinks = false;
		$view->showProductDetails = true;
		$view->prepareTemplateVars();

		$this->orderRecordHtml = $view->getViewOutput(ConfigboxConfiguratorApiHelper::mayShowRecordPrices($orderRecord) ? NULL : 'withoutprices');

		// Add the order record status string
		$orderStatuses = $orderModel->getOrderStatuses();

		// Legacy thing, remove in CB 4.0
		$orderRecord->statusString = $orderStatuses[$orderRecord->status]->title;

		$this->orderStatusString = $orderStatuses[$orderRecord->status]->title;

		// Add the order record data
		$this->orderRecord = $orderRecord;

		KenedoPlatform::p()->setDocumentTitle($this->getPageTitle());

		// Add permissions
		$this->canCheckout = ($orderRecord->status == 11 || $orderRecord->status == 14) && ConfigboxBuyingOptions::needsStorePrice($orderRecord) == false;

		// Add urls to checkout and account
		$this->urlCheckoutOrder = KLink::getRoute('index.php?option=com_configbox&view=cart&cart_id='.intval($orderRecord->cart_id), true);

		// A quotation the store sent for a cart without shown prices: the price is settled in its record, not in the cart
		$cart = KenedoModel::getModel('ConfigboxModelCart')->getCartData($orderRecord->cart_id);
		if ($this->canCheckout && $cart && ConfigboxBuyingOptions::needsStorePrice($cart)) {
			$this->urlCheckoutOrder = KLink::getRoute('index.php?option=com_configbox&view=checkout&order_id='.intval($orderRecord->id), true);
		}
		$this->urlBackToAccount = KLink::getRoute('index.php?option=com_configbox&view=user', true);

	}
	
}