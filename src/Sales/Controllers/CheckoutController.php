<?php

namespace Rovexo\CbxCore\Sales\Controllers;

use CbSettings;
use ConfigboxBuyingOptions;
use ConfigboxJsonResponse;
use ConfigboxLegalAcceptance;
use ConfigboxOrderData;
use ConfigboxOrderTaxRounding;
use ConfigboxPaymentOrderBinding;
use ConfigboxPaymentService;
use ConfigboxPaymentUrls;
use ConfigboxPermissionHelper;
use ConfigboxStepAddresses;
use ConfigboxUserHelper;
use Exception;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\SystemException as KenedoSystemException;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Http\Routes as KenedoRouterHelper;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Controllers\CheckoutController as ConfigboxControllerCheckout;
use Rovexo\CbxCore\Sales\Views\CheckoutView as ConfigboxViewCheckout;
use stdClass;

use function count;
use function header;
use function json_encode;

#[LegacyName('ConfigboxControllerCheckout')]
class CheckoutController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'checkout';

	/**
	 * Request guards that differ from what the task names say (KenedoController::getRequestGuard()).
	 * "Back to the cart" is a link of the checkout page (GUARD_LINK); the analytics client id is a
	 * beacon of the page's script (GUARD_API).
	 *
	 * @return string[]
	 */
	protected function getTaskGuards() {
		return array(
			'backToCart'      => KenedoController::GUARD_LINK,
			'storeGaClientId' => KenedoController::GUARD_API,
		);
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewCheckout
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewCheckout');
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultViewList() {
		return NULL;
	}

	/**
	 * @return NULL
	 */
	protected function getDefaultViewForm() {
		return NULL;
	}

	function display() {

		// The checkout's address (the menu item "Checkout", or .../checkout) on a store with the Commerce checkout:
		// that checkout, for the visitor's cart. A classic checkout names its order, so nothing of it changes.
		if (ConfigboxStepAddresses::opensCommerceCheckout()) {
			$this->openCommerceCheckout();
			return;
		}

		header('Access-Control-Allow-Origin: *', true);

		$orderId = KRequest::getInt('order_id');

		if (!$orderId) {
			echo 'No order ID provided';
			return;
		}

		$orderModel = KenedoModel::getModel('ConfigboxModelOrderrecord');
		$belongs = $orderModel->orderBelongsToUser($orderId);

		if (!$belongs) {
			echo 'This order does not belong to your user account.';
			return;
		}

		$orderRecord = $orderModel->getOrderRecord($orderId);

		if (!$orderRecord) {
			echo 'This order does not belong to your user account.';
			return;
		}

		if ($this->mayCheckOut($orderRecord) == false) {
			echo hsc(ConfigboxBuyingOptions::getNoCheckoutSentence($orderRecord));
			return;
		}

		// Many things still depend on the session order ID, so we set it now - for this request too: the page's parts
		// read it from the model, also where the page is opened by its address
		$orderModel->setId($orderId);

		// Opened before the update that changed how the tax is rounded: the new rule from here on
		ConfigboxOrderTaxRounding::adoptForOpenCheckout($orderId);

		$view = KenedoView::getView('ConfigboxViewCheckout');
		$view->setOrderId($orderId);
		echo $view->getHtml();

	}

	/**
	 * Shows the Commerce checkout at this address (ConfigboxStepAddresses::opensCommerceCheckout()).
	 */
	protected function openCommerceCheckout() {
		KRequest::setVar('view', 'commerce2checkout');
		KenedoController::getController(KenedoController::getControllerClass('com_configbox', 'commerce2checkout', ''))->display();
	}

	/**
	 * Whether the visitor may check this record out. The question the cart's Checkout button asks
	 * (ConfigboxPermissionHelper::isPermittedAction()): a saved cart or a quotation has a record of its own
	 * and would otherwise be ordered here by a customer who may not check out. An order that is placed
	 * already stays open, as its payment may still be due.
	 *
	 * @param ConfigboxOrderData $orderRecord
	 * @return bool
	 */
	protected function mayCheckOut($orderRecord) {
		return ConfigboxPermissionHelper::isPermittedAction('placeOrder', $orderRecord) == false
			|| ConfigboxPermissionHelper::isPermittedAction('checkoutOrder', $orderRecord);
	}

	/**
	 * Takes in gaClientId (Google Analytics Client ID), takes the order ID from session data and stores it in the
	 * order record.
	 *
	 * @throws Exception If the session user does not own the order record
	 */
	function storeGaClientId() {

		$clientId = KRequest::getString('gaClientId');

		// 1: the visitor granted statistics in the store's cookie banner (configbox/consent). 0: the store does
		// not wait for consent - the id came without asking, which is what tracking_consent NULL says.
		$consent = (KRequest::getInt('consent', 0) === 1) ? 1 : null;

		$orderModel = KenedoModel::getModel('ConfigboxModelOrderrecord');
		$orderId = $orderModel->getId();

		if ($orderModel->orderBelongsToUser($orderId) == false) {
			throw new Exception('Trying to set GA client ID for an order that does not belong your account.');
		}

		$orderModel->storeGaClientId($orderId, $clientId, $consent);

		echo ConfigboxJsonResponse::makeOne()->setSuccess(true)->toJson();

	}
	
	function backToCart() {
	
		$orderModel = KenedoModel::getModel('ConfigboxModelOrderrecord');
		$orderId = $orderModel->getId();
		$orderRecord = $orderModel->getOrderRecord($orderId);

		// The checkout is gone already (the link followed a second time, in another tab): the cart is where it leads
		if (!$orderRecord) {
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&view=cart', false));
			return;
		}
		
		// See if the current state of affairs permits going back
		$cartModel = KenedoModel::getModel('ConfigboxModelCart');
		$cartDetails = $cartModel->getCartDetails($orderRecord->cart_id);
		$canGoBack 	= ConfigboxPermissionHelper::isPermittedAction('goBackToCart', $cartDetails);
		
		if ($canGoBack) {
			$adminOrderModel = KenedoModel::getModel('ConfigboxModelOrders');
			$adminOrderModel->delete(array($orderId));
			$orderModel->unsetOrderRecord($orderId);
			$cartModel->setSessionCartId($orderRecord->cart_id);
			$url = KLink::getRoute('index.php?option=com_configbox&view=cart',false);
			$this->setRedirect($url);
		}
		else {
			$url = KLink::getRoute('index.php?option=com_configbox&view=checkout',false);
			$this->setRedirect($url);
		}
		
	}
	
	function storeOrderAddress() {

		// Get the default model
		$model = KenedoModel::getModel('ConfigboxModelCustomers');

		// Make a normalized customer data object from HTTP request data
		$data = $model->getDataFromRequest(KRequest::getKeyword('form_type', 'checkout'));

		// The visitor's own record, host account link and customer group - never the form's
		ConfigboxUserHelper::pinCustomerDataToCurrentUser($data);

		// Preparing, validating and storing all report a refusal by throwing, so one pair of handlers
		// covers the three of them.
		try {

			// Prepare the data (auto-fill data like empty URL segment fields and similar)
			$model->prepareForStorage($data);

			// Check if the data validates
			$model->validateData($data, 'checkout');

			// Get the customer data stored. Order address data gets stored later
			$model->store($data);

		}
		catch (KenedoValidationException $e) {

			// The customer is standing at checkout and CAN fix this - a missing field, an address that
			// does not add up - so the reasons go back with the fields they belong to.
			$response = new stdClass();
			$response->success = false;
			$response->errors = $e->getMessages();
			$response->validationIssues = $model->getValidationIssues();
			echo json_encode($response);
			return;

		}
		catch (KenedoSystemException $e) {

			// They cannot. The detail is in the log; what they get is an apology.
			$response = new stdClass();
			$response->success = false;
			$response->errors = array(KText::_('A system error occurred. Please try again later.'));
			echo json_encode($response);
			return;

		}

		// Get the order record ID
		$orderModel = KenedoModel::getModel('ConfigboxModelOrderrecord');
		$orderId = $orderModel->getId();

		ConfigboxOrderTaxRounding::adoptForOpenCheckout($orderId);

		// Get the new customer data
		ConfigboxUserHelper::resetUserCache();
		$user = ConfigboxUserHelper::getUser();

		// Store the order address
		$success = ConfigboxUserHelper::setOrderAddress($orderId, $user);

		// Abort if a problem occurred
		if ($success == false) {
			KLog::log('Could not set order address.', 'error');

			$response = new stdClass();
			$response->success = false;
			$response->errors = array(KText::_('System error: Could not set order address.'));
			echo json_encode($response);
			return;
		}

		// Register the user if not done already
		if (empty($user->platform_user_id)) {
			$model = KenedoModel::getModel('ConfigboxModelCustomers');
			$model->registerPlatformUser($user->id);
		}

		// Login the user if not done already (not without a password where the account has a second
		// sign-in step - see ConfigboxUserHelper::loginUser())
		if (KenedoPlatform::p()->isLoggedIn() == false) {
			ConfigboxUserHelper::loginUser($user->id);
		}

		// Get the order and check if delivery method is still valid
		$orderModel->unsetOrderRecord($orderId);
		$orderRecord = $orderModel->getOrderRecord($orderId);

		$noneSelected = empty($orderRecord->delivery_id);
		$nowInvalid = ($orderRecord->delivery_id && $orderModel->isValidDeliveryOption($orderRecord, $orderRecord->delivery_id) == false);

		if ($noneSelected || $nowInvalid) {

			$possibleOptions = $orderModel->getOrderRecordDeliveryOptions($orderRecord);
			if ($possibleOptions) {
				$orderModel->storeOrderRecordDeliveryOption($orderId, $possibleOptions[0]->id);
			}
			else {
				$orderModel->storeOrderRecordDeliveryOption($orderId, 0);
			}

		}

		// Now the same for the payment method
		$noneSelected = empty($orderRecord->payment_id);
		$nowInvalid = ($orderRecord->payment_id && $orderModel->isValidPaymentOption($orderRecord, $orderRecord->payment_id) == false);

		if ($noneSelected || $nowInvalid) {

			$orderModel->storeOrderRecordPaymentOption($orderId, 0);

			$possibleOptions = $orderModel->getOrderRecordPaymentOptions($orderRecord);
			if ($possibleOptions) {
				$orderModel->storeOrderRecordPaymentOption($orderId, $possibleOptions[0]->id);
			}
			else {
				$orderModel->storeOrderRecordPaymentOption($orderId, 0);
			}

		}

		// Respond with the success JSON data
		$response = new stdClass();
		$response->success = true;
		$response->errors = array();
		echo json_encode($response);
		
	}
	
	function storeDeliveryOption() {
		
		$model = KenedoModel::getModel('ConfigboxModelOrderrecord');
		$orderId = $model->getId();
		$deliveryId = KRequest::getInt('id', null);
		ConfigboxOrderTaxRounding::adoptForOpenCheckout($orderId);
		
		if (empty($deliveryId)) {
			$response = new stdClass();
			$response->success = false;
			$response->errors = array(KText::_('Please choose a delivery method.'));
			echo json_encode($response);
		}
		else {
			
			$response = new stdClass();

			// storeOrderRecordDeliveryOption() throws when the option is not one this order may have.
			try {
				$model->storeOrderRecordDeliveryOption($orderId, $deliveryId);
				$response->success = true;
				$response->errors = array();
			}
			catch (KenedoValidationException $e) {
				$response->success = false;
				$response->errors = $e->getMessages();
			}
			catch (KenedoSystemException $e) {
				$response->success = false;
				$response->errors = array(KText::_('A system error occurred. Please try again later.'));
			}

			echo json_encode($response);
			
		}
		
	}
	
	function storePaymentOption() {
		
		$model = KenedoModel::getModel('ConfigboxModelOrderrecord');
		$orderId = $model->getId();
		$paymentId = KRequest::getInt('id');
		ConfigboxOrderTaxRounding::adoptForOpenCheckout($orderId);
		
		if (empty($paymentId)) {
			$response = new stdClass();
			$response->success = false;
			$response->errors = array(KText::_('Please choose a payment method.'));
			echo json_encode($response);
		}
		else {
			
			$response = new stdClass();

			// storeOrderRecordPaymentOption() throws when the option is not one this order may have.
			try {
				$model->storeOrderRecordPaymentOption($orderId, $paymentId);
				$response->success = true;
				$response->errors = array();
			}
			catch (KenedoValidationException $e) {
				$response->success = false;
				$response->errors = $e->getMessages();
			}
			catch (KenedoSystemException $e) {
				$response->success = false;
				$response->errors = array(KText::_('A system error occurred. Please try again later.'));
			}

			echo json_encode($response);
			
		}
		
	}
	
	function placeOrder() {
		
		$model = KenedoModel::getModel('ConfigboxModelOrderrecord');
		$orderId = $model->getId();
		$orderRecord = $model->getOrderRecord($orderId);
		
		$response = new stdClass();
		$response->errors = array();

		if ($this->mayCheckOut($orderRecord) == false) {
			$response->success = false;
			$response->errors[] = ConfigboxBuyingOptions::getNoCheckoutSentence($orderRecord);
			echo json_encode($response);
			return;
		}

		$orderAddressComplete = ConfigboxUserHelper::orderAddressComplete($orderRecord->orderAddress);
				
		if (!$orderAddressComplete) {
			$response->errors[] = KText::_('Please complete your order address.');
		}
		
		if (empty($orderRecord->payment_id)) {
			$response->errors[] = KText::_('Please choose a payment method.');
		}
		
		if (CbSettings::getInstance()->get('disable_delivery') == 0 && empty($orderRecord->delivery_id)) {
			$response->errors[] = KText::_('Please choose a delivery method.');
		}

		// The agreements the store asks for, checked here too - the page's check alone is not enough
		$agreeTerms = (CbSettings::getInstance()->get('explicit_agreement_terms') == 1);
		$agreeRp = (CbSettings::getInstance()->get('explicit_agreement_rp') == 1);
		if (($agreeTerms && KRequest::getInt('agreement_terms') !== 1) || ($agreeRp && KRequest::getInt('agreement_rp') !== 1)) {
			$response->errors[] = KText::_('LEGAL_ACCEPT_MISSING_CLASSIC', 'Please agree to the terms and conditions and the withdrawal policy to place your order.');
		}
		
		if (count($response->errors) == 0) {
			$response->success = true;

			// What the customer agreed to, with the version of the texts (ConfigboxLegalAcceptance)
			try {
				ConfigboxLegalAcceptance::record('classic_order', (int) $orderId, 0, ConfigboxLegalAcceptance::CHANNEL_CLASSIC, ($agreeTerms || $agreeRp));
			}
			catch (Exception $e) {
				KLog::log('The agreements of order '.(int) $orderId.' could not be recorded: '.$e->getMessage(), 'error');
			}

			// Placing an order no longer makes it "Ordered" — nothing has been paid yet. It goes to
			// AWAITING PAYMENT; settlement (or an admin) moves it on. The years-long behavior of
			// stamping status 2 here is exactly what the payments rework removed:
			// docs/technical/com_configbox_payments.md §4.
			ConfigboxPaymentOrderBinding::onOrderPlaced($orderId);

			// A method bound to a new-style provider starts its payment NOW and tells the client
			// where to go. Legacy connector methods answer no nextUrl — the client then loads the
			// old PSP bridge exactly as before.
			$response->nextUrl = null;

			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `provider` FROM `#__cbx_payment_methods` WHERE `id` = :id",
				array('id' => (int) $orderRecord->payment_id));
			$providerKey = (string) $db->loadResult();

			if ($providerKey !== '') {
				try {
					$begun = ConfigboxPaymentService::begin($orderId, $providerKey);
					$step = $begun['step'];

					if ($step->kind === 'redirect') {
						$response->nextUrl = $step->url;
					}
					elseif ($step->kind === 'post') {
						// The PSP's page wants its token by form POST - the gateway bridge renders
						// the self-submitting form (session-gated, same ownership rule as status).
						$response->nextUrl = ConfigboxPaymentUrls::absolute(
							'index.php?option=com_configbox&controller=paymentgateway&task=bridge&order_id='.$orderId);
					}
					else {
						// onsite + instructions render on the payment-result page; fail lands there
						// too and shows the failure honestly — each under its outcome URL (docs §15).
						$response->nextUrl = ConfigboxPaymentUrls::resultUrl($orderId,
							($step->kind === 'fail') ? 'payment-failed' : 'payment-pending');
					}
				}
				catch (Exception $e) {
					KLog::logException($e);
					$response->success = false;
					$response->errors[] = KText::_('PAYMENTS_START_FAILED');
					echo json_encode($response);
					return;
				}
			}

			// Unset the cart data
			$cartModel = KenedoModel::getModel('ConfigboxModelCart');
			$cartModel->resetCart();

		}
		else {
			$response->success = false;
		}

		echo json_encode($response);
	}

	function getUrlSegments(&$queryParameters) {

		// Get the right language (either from query string or from current platform language)
		$langTag = (!empty($queryParameters['lang'])) ? $queryParameters['lang'] : KenedoPlatform::p()->getLanguageTag();

		$id = KenedoRouterHelper::getItemIdByLink('index.php?option=com_configbox&view=checkout', $langTag);
		if ($id) {
			$queryParameters['Itemid'] = $id;
			unset($queryParameters['view']);
			return array();
		}
		else {
			unset($queryParameters['view'], $queryParameters['Itemid']);
			return array('checkout');
		}

	}

}