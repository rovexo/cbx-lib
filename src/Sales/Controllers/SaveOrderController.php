<?php

namespace Rovexo\CbxCore\Sales\Controllers;

use ConfigboxApiResponse;
use ConfigboxGuestAccount;
use ConfigboxJsonResponse;
use ConfigboxLoginHelper;
use ConfigboxPermissionHelper;
use ConfigboxSavedCarts;
use ConfigboxStepAddresses;
use ConfigboxUserHelper;
use Exception;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\SystemException as KenedoSystemException;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Controllers\SaveOrderController as ConfigboxControllerSaveorder;
use Rovexo\CbxCore\Sales\Views\SaveOrderView as ConfigboxViewSaveorder;
use stdClass;

use function json_encode;

#[LegacyName('ConfigboxControllerSaveorder')]
class SaveOrderController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'saveorder';

	/**
	 * @return NULL
	 */
	protected function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return ConfigboxViewSaveorder
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewSaveorder');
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
	 * The form is for customers who may save carts: everybody else is back in the cart with the reason.
	 */
	function display() {

		// Opened by its old address (?view=saveorder&cart_id=12): on to its readable one
		$address = ConfigboxStepAddresses::getReadableAddress('saveorder');
		if ($address !== '') {
			$this->setRedirect($address);
			$this->redirect();
			return;
		}

		// The address without a cart's id is the visitor's current cart
		ConfigboxStepAddresses::useCurrentCart();

		$refusal = $this->getRefusal(KRequest::getInt('cart_id'));

		if ($refusal !== '') {
			KenedoPlatform::p()->sendSystemMessage($refusal, 'error');
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&view=cart', false));
			$this->redirect();
			return;
		}

		parent::display();

	}

	/**
	 * Why this visitor cannot save that cart: not their cart, or the same permission the cart's button
	 * asks for (ConfigboxPermissionHelper::isPermittedAction()).
	 * Asked with the cart's plain record: its details carry the taxes of the address on file, and the form
	 * is about to change that.
	 *
	 * @param int $cartId
	 * @return string '' when they may
	 */
	protected function getRefusal($cartId) {

		$cartModel = KenedoModel::getModel('ConfigboxModelCart');

		if ($cartModel->cartBelongsToUser($cartId) == false) {
			KLog::log('Customer ID "'.ConfigboxUserHelper::getUserId().'" tried to save another customer\'s cart.', 'permissions');
			return KText::_('Cart data not found.');
		}

		if (ConfigboxPermissionHelper::isPermittedAction('saveOrder', $cartModel->getCartData($cartId)) == false) {
			return KText::_('Saving carts is not available for your account.');
		}

		return '';

	}

	/**
	 * The dialog "Save your cart" over the cart (configbox/saveorder, views/saveorder/tmpl/dialog.php), for whoever may
	 * save that cart - the same guards as the page.
	 *
	 * Request:  POST controller=saveorder&task=getSaveDialog&cart_id=<int>
	 * Response: 200 {html, saveAtOnce} - saveAtOnce: signed in with everything the form asks for, the dialog saves
	 *           without showing the form
	 *           403 SAVE_NOT_PERMITTED with the reason (not their cart, or the customer group may not save carts)
	 */
	function getSaveDialog() {

		$cartId = KRequest::getInt('cart_id');
		$refusal = $this->getRefusal($cartId);

		if ($refusal !== '') {
			ConfigboxApiResponse::forbidden('SAVE_NOT_PERMITTED', $refusal)->send();
			return;
		}

		$view = $this->getDefaultView();
		$view->prepareDialog($cartId);

		ConfigboxApiResponse::ok(array(
			'html' => $view->getViewOutput('dialog'),
			'saveAtOnce' => $view->saveAtOnce,
		))->send();

	}

	function saveOrder() {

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
		$customerData = $model->getDataFromRequest('saveorder');

		$userId = ConfigboxUserHelper::getUserId();

		if ($userId != $customerData->id) {
			$response = new stdClass();
			$response->success = false;
			$response->errors = array('User ID from the customer form does not match your user ID.');
			echo json_encode($response);
			return;
		}

		// The id was checked above; the host account link and the customer group are the stored ones,
		// never the form's (ConfigboxUserHelper::pinCustomerDataToCurrentUser()).
		ConfigboxUserHelper::pinCustomerDataToCurrentUser($customerData);

		// Prepare the data
		$model->prepareForStorage($customerData);

		$isGuest = (KenedoPlatform::p()->isLoggedIn() == false);

		// Validating and storing both report a refusal by throwing.
		try {
			// Saving takes an account: an address that has one signs in first (the dialog opens the sign-in).
			// Asked before the form's own checks, which refuse the address without the way to the sign-in
			if ($isGuest && ConfigboxGuestAccount::hasAccount((string) $customerData->billing_email)) {
				$this->refuseKnownAddress();
				return;
			}

			// Always the rules of Customer Fields > Save Order, whatever form the request says it comes from
			$model->validateData($customerData, 'saveorder');
			$model->store($customerData);
		}
		catch (KenedoValidationException $e) {

			$response = new stdClass();
			$response->success = false;
			$response->errors = $e->getMessages();
			$response->validationIssues = $model->getValidationIssues();
			echo json_encode($response);
			return;

		}
		catch (KenedoSystemException $e) {

			$response = new stdClass();
			$response->success = false;
			$response->errors = array(KText::_('A system error occurred. Please try again later.'));
			echo json_encode($response);
			return;

		}

		// A visitor gets their account on the way and is signed in (ConfigboxGuestAccount), like with an order or a
		// quote request; the e-mail with the link to choose a password goes out once the cart is saved.
		if ($isGuest) {

			ConfigboxUserHelper::resetUserCache($customerData->id);

			try {
				ConfigboxGuestAccount::create(array(
					'guest_email'      => (string) $customerData->billing_email,
					'guest_first_name' => (string) $customerData->billing_first_name,
					'guest_last_name'  => (string) $customerData->billing_last_name,
				), ConfigboxGuestAccount::PURPOSE_SAVE);
			}
			catch (KenedoValidationException $e) {
				echo ConfigboxJsonResponse::makeOne()->setSuccess(false)->setErrors($e->getMessages())->toJson();
				return;
			}
			catch (Exception $e) {
				KLog::log('The account for saving a cart could not be made: '.$e->getMessage(), 'error');
				echo ConfigboxJsonResponse::makeOne()->setSuccess(false)->setErrors(array(KText::_('COMMERCE2_GUEST_ACCOUNT_FAILED', 'Your details could not be saved just now. Please try again in a moment.')))->toJson();
				return;
			}

			KenedoModel::getModel('ConfigboxModelCart')->forgetMemoizedData();
		}

		// The cart as it is now, or one line of it (ConfigboxSavedCarts: a copy, whatever happens to the cart later)
		$orderId = ConfigboxSavedCarts::save($cartId, KRequest::getInt('cart_position_id'));

		if ($isGuest) {
			ConfigboxGuestAccount::sendMailOfAccount((int) ConfigboxUserHelper::getUserId());
		}

		if (!$orderId) {
			echo ConfigboxJsonResponse::makeOne()->setSuccess(false)->setErrors(array(KText::_('The cart could not be saved.')))->toJson();
			return;
		}

		// Respond with the right URL
		$response = new stdClass();
		$response->success = true;
		$response->errors = array();
		$response->redirectUrl = KLink::getRoute(ConfigboxSavedCarts::getListLink(), false);

		// The dialog stays on the cart: it says where the saved cart is, and - for a guest who got an account just
		// now - brings the page's session up to date, as after a sign-in (configbox/loginModal::refreshSession).
		$platform = KenedoPlatform::p();
		$response->data = array(
			'redirectUrl' => $response->redirectUrl,
			'cartId' => (int) $cartId,
			'savedCartId' => (int) $orderId,
			'loggedIn' => $platform->isLoggedIn(),
			'signedInNow' => ($isGuest && $platform->isLoggedIn()),
			'csrfToken' => array('name' => (string) $platform->getCsrfTokenName(), 'value' => (string) $platform->getCsrfTokenValue()),
			'refreshUrl' => ConfigboxLoginHelper::getOwnLoginUrl(),
		);
		echo json_encode($response);

	}

	/**
	 * The address has an account already: said at the e-mail field, with the code the dialog opens its sign-in for.
	 */
	protected function refuseKnownAddress() {

		$message = ConfigboxGuestAccount::getAccountExistsMessage();

		$response = new stdClass();
		$response->success = false;
		$response->errors = array($message);
		$response->validationIssues = array(array('fieldName' => 'billing_email', 'errorCode' => ConfigboxGuestAccount::ISSUE_ACCOUNT_EXISTS, 'message' => $message));
		echo json_encode($response);
	}

	/**
	 * .../cart/save (ConfigboxStepAddresses)
	 *
	 * @param string[] $queryParameters
	 * @return string[]
	 */
	public function getUrlSegments(&$queryParameters) {
		return ConfigboxStepAddresses::getUrlSegments($queryParameters);
	}

}
