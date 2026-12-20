<?php
class ConfigboxControllerSaveorder extends KenedoController {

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
			KenedoPlatform::p()->sendSystemMessage($refusal);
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
		$customerData = $model->getDataFromRequest(KRequest::getKeyword('form_type', 'saveorder'));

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

		// See what kind of customer form we deal with
		$formType = KRequest::getKeyword('form_type', 'saveorder');

		// Validating and storing both report a refusal by throwing.
		try {
			$model->validateData($customerData, $formType);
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

		// Register/Log in if requested
		$isLoggedIn = KenedoPlatform::p()->isLoggedIn();

		// Register and login if requested and not logged in yet
		if ($isLoggedIn == false && KRequest::getInt('register')) {

			// Register the platform account only when the customer does not have one yet. An
			// earlier step in the SAME session - an RFQ with "set up an account" - may already have
			// registered it, and re-registering died with "Username in use." A customer who has the
			// account is simply logged back in below: the session owns this customer identity
			// either way, exactly as it would the moment after registering.
			$user = ConfigboxUserHelper::getUser($customerData->id, NULL, false);

			if (empty($user->platform_user_id)) {

				try {
					$model->registerPlatformUser($customerData->id);
				}
				catch (KenedoException $e) {
					// Registration failing is a system problem by now - the data was already accepted.
					$response = new stdClass();
					$response->success = false;
					$response->errors = array(KText::_('An error occured during saving your account information. Please try again or contact us directly.'));
					echo json_encode($response);
					return;
				}

			}

			$loginResponse = ConfigboxUserHelper::loginUser($customerData->id);

			if ($loginResponse === false) {
				$response = new stdClass();
				$response->success = false;
				$response->errors = array(KText::_('Login failed.'));
				echo json_encode($response);
				return;
			}

		}

		// Get the models
		$cartModel = KenedoModel::getModel('ConfigboxModelCart');
		$orderModel = KenedoModel::getModel('ConfigboxModelOrderrecord');

		// Get the cart details
		$cartDetails = $cartModel->getCartDetails($cartId);

		// If a cart position id is supplied, create the order record with only that position
		$cartPositionid = KRequest::getInt('cart_position_id');
		if ($cartPositionid) {
			// We loop through the cart data and remove any position that does not match
			foreach ($cartDetails->positions as $key=>$position) {
				if ($position->id != $cartPositionid) {
					unset($cartDetails->positions[$key]);
				}
			}
		}

		// Create the order record with status 8 (saved)
		$orderId = $orderModel->createOrderRecord($cartDetails, 8);

		// For a store that reacts to a saved cart (a mail of its own, a CRM entry)
		KenedoObserver::triggerEvent('onConfigBoxAfterSaveCart', array((int) $orderId, (int) $cartId, (int) $customerData->id));

		// Respond with the right URL
		$response = new stdClass();
		$response->success = true;
		$response->errors = array();
		$response->redirectUrl = KLink::getRoute('index.php?option=com_configbox&view=user', false);

		// The dialog stays on the cart: it says where the saved cart is, and - for a guest who got an account just
		// now - brings the page's session up to date, as after a sign-in (configbox/loginModal::refreshSession).
		$platform = KenedoPlatform::p();
		$response->data = array(
			'redirectUrl' => $response->redirectUrl,
			'cartId' => (int) $cartId,
			'loggedIn' => $platform->isLoggedIn(),
			'signedInNow' => ($isLoggedIn == false && $platform->isLoggedIn()),
			'csrfToken' => array('name' => (string) $platform->getCsrfTokenName(), 'value' => (string) $platform->getCsrfTokenValue()),
			'refreshUrl' => ConfigboxLoginHelper::getOwnLoginUrl(),
		);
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
