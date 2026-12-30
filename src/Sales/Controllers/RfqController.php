<?php

namespace Rovexo\CbxCore\Sales\Controllers;

use ConfigboxBuyingOptions;
use ConfigboxCommerce2DirectOrder;
use ConfigboxCommerce2Settings;
use ConfigboxJsonResponse;
use ConfigboxPermissionHelper;
use ConfigboxStepAddresses;
use ConfigboxUserHelper;
use Exception;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\FrameworkException as KenedoException;
use Rovexo\CbxCore\Framework\Errors\SystemException as KenedoSystemException;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Controllers\RfqController as ConfigboxControllerRfq;
use Rovexo\CbxCore\Sales\Models\RfqModel as ConfigboxModelRfq;
use Rovexo\CbxCore\Sales\Views\RfqView as ConfigboxViewRfq;

use function intval;

#[LegacyName('ConfigboxControllerRfq')]
class RfqController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'rfq';

	/**
	 * @return ConfigboxModelRfq $model
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelRfq');
	}

	/**
	 * @return ConfigboxViewRfq
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewRfq');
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

	/**
	 * The form is for customers who may request a quotation: everybody else is back in the cart with the reason.
	 */
	function display() {

		// Opened by its old address (?view=rfq&cart_id=12): on to its readable one
		$address = ConfigboxStepAddresses::getReadableAddress('rfq');
		if ($address !== '') {
			$this->setRedirect($address);
			$this->redirect();
			return;
		}

		// The address without a cart's id is the visitor's current cart
		ConfigboxStepAddresses::useCurrentCart();

		$cartId = KRequest::getInt('cart_id');
		$refusal = $this->getRefusal($cartId);

		// The store names the price of this cart first, and with Commerce on that is a Commerce quote: there it goes on
		if ($refusal !== '' && $this->belongsInCommerceQuote($cartId)) {
			$this->setRedirect(KLink::getRoute(ConfigboxStepAddresses::getExitLink($cartId, ConfigboxStepAddresses::WAY_QUOTE), false));
			$this->redirect();
			return;
		}

		if ($refusal !== '') {
			KenedoPlatform::p()->sendSystemMessage($refusal, 'error');
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&view=cart', false));
			$this->redirect();
			return;
		}

		parent::display();

	}

	/**
	 * Why this visitor gets no quotation of that cart: not their cart, or the same permission the cart's
	 * button asks for (ConfigboxPermissionHelper::isPermittedAction()).
	 * Asked with the cart's plain record: its details carry the taxes of the address on file, and the form
	 * is about to change that.
	 *
	 * @param int $cartId
	 * @return string '' when they may
	 */
	protected function getRefusal($cartId) {

		$cartModel = KenedoModel::getModel('ConfigboxModelCart');

		if ($cartModel->cartBelongsToUser($cartId) == false) {
			KLog::log('Customer ID "'.ConfigboxUserHelper::getUserId().'" tried to request another customer\'s quotation.','permissions');
			return KText::_('Cart data not found.');
		}

		if (ConfigboxPermissionHelper::isPermittedAction('requestQuote', $cartModel->getCartData($cartId)) == false) {
			return $this->belongsInCommerceQuote($cartId)
				? ConfigboxCommerce2DirectOrder::getPricesOnRequestSentence()
				: KText::_('You cannot request quotations.');
		}

		return '';

	}

	/**
	 * @param int $cartId
	 * @return bool Whether the visitor asks for a quote of their cart in Commerce instead, as the store names its price
	 *              first (ConfigboxBuyingOptions::needsStorePrice())
	 */
	protected function belongsInCommerceQuote($cartId) {

		$cartModel = KenedoModel::getModel('ConfigboxModelCart');

		return ConfigboxCommerce2Settings::isEnabled()
			&& $cartModel->cartBelongsToUser($cartId)
			&& ConfigboxBuyingOptions::needsStorePrice($cartModel->getCartData($cartId))
			&& ConfigboxCommerce2DirectOrder::getQuoteRequestBlocker() === '';
	}

	/**
	 * Takes customer form data (from view rfq), checks it, prepares a quote from a provided cart id and sends back
	 * a JSON object. If all went well, it sends the URL to the RFQ thank you page. Other responses depending on what
	 * went wrong (see implementation for details).
	 *
	 * @throws Exception
	 */
	function processQuotationRequest() {

		$cartId = KRequest::getInt('cartId');

		// Before anything is stored or anybody is registered
		$refusal = $this->getRefusal($cartId);

		if ($refusal !== '') {
			echo ConfigboxJsonResponse::makeOne()->setSuccess(false)->setErrors(array($refusal))->toJson();
			return;
		}

		// Store the user (may need to get registered and/or logged in) - got customer form data coming in

		// Get the default model
		$model = KenedoModel::getModel('ConfigboxModelCustomers');

		// Make a normalized data object from HTTP request data
		$customerData = $model->getDataFromRequest(KRequest::getKeyword('form_type', 'quotation'));

		$userId = ConfigboxUserHelper::getUserId();

		if ($userId != $customerData->id) {

			$response = ConfigboxJsonResponse::makeOne()
				->setSuccess(false)
				->setErrors(array('User ID from the customer form does not match your user ID.'))
				->toJson();

			echo $response;

			return;
		}

		// The id was checked above; the host account link and the customer group are the stored ones,
		// never the form's (ConfigboxUserHelper::pinCustomerDataToCurrentUser()).
		ConfigboxUserHelper::pinCustomerDataToCurrentUser($customerData);

		// Prepare the data
		$model->prepareForStorage($customerData);

		// See what kind of customer form we deal with
		$formType = KRequest::getKeyword('form_type', 'quotation');

		// Validating and storing both report a refusal by throwing.
		try {
			$model->validateData($customerData, $formType);
			$model->store($customerData);
		}
		catch (KenedoValidationException $e) {

			$response = ConfigboxJsonResponse::makeOne()
				->setSuccess(false)
				->setErrors($e->getMessages())
				->setValidationIssues($model->getValidationIssues())
				->toJson();

			echo $response;
			return;

		}
		catch (KenedoSystemException $e) {

			$response = ConfigboxJsonResponse::makeOne()
				->setSuccess(false)
				->setErrors(array(KText::_('A system error occurred. Please try again later.')))
				->toJson();

			echo $response;
			return;

		}

		ConfigboxUserHelper::resetUserCache($userId);

		// Register/Log in if requested
		$isLoggedIn = KenedoPlatform::p()->isLoggedIn();

		// Register and login if requested and not logged in yet
		if ($isLoggedIn == false && KRequest::getInt('register')) {

			// Register the platform account only when the customer does not have one yet - a repeat
			// quotation request (or a save-cart) in the same session already registered it, and
			// re-registering died with "Username in use." An existing account is simply logged back
			// in below, exactly as it would be the moment after registering.
			$user = ConfigboxUserHelper::getUser($customerData->id, NULL, false);

			if (empty($user->platform_user_id)) {

				try {
					$model->registerPlatformUser($customerData->id);
				}
				catch (KenedoException $e) {

					$response = ConfigboxJsonResponse::makeOne()
						->setSuccess(false)
						->setErrors(array(KText::_('An error occured during saving your account information. Please try again or contact us directly.')))
						->toJson();

					echo $response;
					return;

				}

			}

			$loginResponse = ConfigboxUserHelper::loginUser($customerData->id);

			if ($loginResponse === false) {

				$response = ConfigboxJsonResponse::makeOne()
					->setSuccess(false)
					->setErrors(array(KText::_('Login failed.')))
					->toJson();

				echo $response;
				return;

			}

		}

		// Get the models
		$cartModel = KenedoModel::getModel('ConfigboxModelCart');
		$orderModel = KenedoModel::getModel('ConfigboxModelOrderrecord');

		// Get the cart details
		$cartDetails = $cartModel->getCartDetails($cartId);

		// If a cart position id is supplied, create the order record with only that position
		$cartPositionId = KRequest::getInt('cart_position_id');
		if ($cartPositionId) {
			// We loop through the cart data and remove any position that does not match
			foreach ($cartDetails->positions as $key=>$position) {
				if ($position->id != $cartPositionId) {
					unset($cartDetails->positions[$key]);
				}
			}
		}

		// 'Quotation sent', or 'Quotation requested' where the store names the price first: no quotation is made then
		$status = ConfigboxBuyingOptions::needsStorePrice($cartDetails) ? 14 : 11;

		// Create the order record
		$orderId = $orderModel->createOrderRecord($cartDetails, $status);

		$comment = KRequest::getString('comment');
		if ($comment) {
			$db = KenedoPlatform::getDb();
			$query = "UPDATE `#__cbx_classic_order_records` SET `comment` = '".$db->getEscaped($comment)."' WHERE `id` = ".intval($orderId);
			$db->setQuery($query);
			$db->query();
		}

		// Set the order status - at 'Quotation sent' that triggers the quote email dispatch if there is a notification
		$orderModel->setStatus($status, $orderId);

		// Respond with the right URL
		$urlThanksPage = KLink::getRoute(ConfigboxStepAddresses::getQuoteRequestedLink($orderId), false);

		$response = ConfigboxJsonResponse::makeOne()
			->setSuccess(true)
			->setCustomData('redirectUrl', $urlThanksPage)
			->setCustomData('data', array('redirectUrl' => $urlThanksPage))
			->toJson();

		echo $response;

	}

	/**
	 * .../cart/request-quote (ConfigboxStepAddresses)
	 *
	 * @param string[] $queryParameters
	 * @return string[]
	 */
	public function getUrlSegments(&$queryParameters) {
		return ConfigboxStepAddresses::getUrlSegments($queryParameters);
	}

}
