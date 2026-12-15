<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxControllerCart extends KenedoController {

	/**
	 * Request guards that differ from what the task names say (KenedoController::getRequestGuard()).
	 * Putting a product into the cart and opening a cart line in the configurator are links on shop
	 * pages and in customized templates: GUARD_LINK (refused from another site only). The runtime
	 * API's cart tasks are GUARD_API (ConfigboxRuntimeApiCatalog). Removing or copying a line by its
	 * link task, saving the cart and going to the checkout need the token (the cart's script sends it).
	 *
	 * @return string[]
	 */
	protected function getTaskGuards() {
		return array(
			'addProductToCart'        => KenedoController::GUARD_LINK,
			'editCartPosition'        => KenedoController::GUARD_LINK,
			'finishConfiguration'     => KenedoController::GUARD_API,
			'setCartPositionQuantity' => KenedoController::GUARD_API,
			'removePosition'          => KenedoController::GUARD_API,
			'copyPosition'            => KenedoController::GUARD_API,
			'editPosition'            => KenedoController::GUARD_API,
		);
	}

	/**
	 * The largest quantity a cart line can carry: the capacity of `#__configbox_cart_positions`.`quantity`
	 * (INT UNSIGNED), not a commercial limit. It exists so an oversized value is refused with a sentence
	 * rather than reaching MySQL and returning its own out-of-range error to the caller.
	 */
	const MAX_CART_QUANTITY = 4294967295;

	/**
	 * @return ConfigboxModelCart
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelCart');
	}

	/**
	 * @return ConfigboxViewCart
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewCart');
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
	 * Outputs the cart view
	 */
	function display() {
		$this->getDefaultView()->display();

		// The advisor follows the visitor to the cart. Adding to the cart FINISHES a configuration,
		// and leaving the panel behind on the configurator invited exactly the wrong thing: carrying
		// on configuring a product that is already in the cart. Moving the visitor here instead is
		// the honest end of that conversation - and because the transcript is restored, the reply
		// they were reading when the page changed is still on screen.
		//
		// Rendered from the controller for the same reason as on the configurator page: this is the
		// full-page path, and the view's display() also serves fragments.
		// The cart is the one surface that has to SUPPLY the panel's binding: there is no
		// configurator view here for it to read a cart position and product from. No binding means
		// an empty cart, and a chat window that cannot answer is worse than none - so it renders
		// nothing rather than a panel that refuses every message.
		if (ConfigboxChatAdvisorHelper::isConfigured()) {

			$binding = ConfigboxChatAdvisorHelper::getPanelBinding();

			if ($binding['cartPositionId']) {
				KenedoView::getView('ConfigboxViewChatadvisor')
					->setSurface('cart')
					->setCartPositionId($binding['cartPositionId'])
					->setProductId($binding['productId'])
					->setCartLines($binding['lines'])
					->renderView();
			}
		}
	}

	/**
	 * Typically requested from a configurator page with a configuration that needs to be finished.
	 * Task is used to set the underlying position of the config to finished making the position 'visible' in the cart.
	 * Redirects the visitor to the cart.
	 * @throws Exception
	 */
	function finishConfiguration() {

		$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');

		$positionId = KRequest::getInt('cart_position_id');

		if (!$positionId) {
			KenedoPlatform::p()->sendSystemMessage('No cart position id provided.');
			return;
		}

		if ($positionModel->userOwnsPosition($positionId) == false) {
			throw new Exception('Cart position does not exist or does not belong to your user account.');
		}

		$position = $positionModel->getPosition($positionId);
		if (!$position) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('Configuration not found.'));
			return;
		}

		// Check for missing elements
		$missingSelections = $positionModel->getMissingSelections();

		if ($missingSelections) {
			$this->reportMissingElementsAndRedirect($missingSelections, $positionId);
			return;
		}

		// Set position's flag to finished
		$positionModel->editPosition($positionId, array('finished'=>1));

		// Fire the 'add to cart' event
		$cartModel = KenedoModel::getModel('ConfigboxModelCart');
		$cartDetails = $cartModel->getCartDetails($position->cart_id);

		KenedoObserver::triggerEvent('onConfigBoxAddToCart', array(&$cartDetails));

		// The 'stay' GET/POST parameter makes the customer stay on the configurator page
		if (KRequest::getInt('stay')) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('Product added to the cart.'),'notice');
			$this->copyCartPosition();
		}
		else {
			$url = KLink::getRoute($cartDetails->redirectURL, false);
			$this->setRedirect($url);
		}

	}

	protected function reportMissingElementsAndRedirect($missingElements, $cartPositionId) {

		// Prepare the text for the feedback
		$text = '<div>'.KText::_('Before finishing the configuration you have to make a choice for these required questions:').'</div>';
		$text .= '<ul>';
		foreach ($missingElements as $missingElement) {
			$text .= '<li>'.$missingElement['title'].'</li>';
		}
		$text .= '</ul>';

		// Send the feedback
		KenedoPlatform::p()->sendSystemMessage($text);

		// Get the info for the first missing element
		$firstMissing = $missingElements[0];

		// Create the URL and redirect
		$url = KLink::getRoute('index.php?option=com_configbox&controller=cart&task=editCartPosition&cart_position_id='.intval($cartPositionId).'&prod_id='.$firstMissing['productId'].'&page_id='.$firstMissing['pageId'], false);
		$this->setRedirect($url);

	}

	/**
	 * Takes in cartId (or cart_id for legacy) and creates a order record.
	 * You get JSON back (with checkoutViewUrl to the checkout page view)
	 * On issues, you get an error array in the JSON.
	 *
	 * @see ObserverOrders::onConfigBoxCheckout
	 * @throws Exception
	 */
	function checkoutCart() {

		$cartId = KRequest::getInt('cart_id');
		if (empty($cartId)) {
			$cartId = KRequest::getInt('cartId');
		}

		$cartModel = KenedoModel::getModel('ConfigboxModelCart');

		// Check if the user owns the cart
		if ($cartModel->cartBelongsToUser($cartId) == false) {

			$response = ConfigboxJsonResponse::makeOne();
			$response->setSuccess(false);
			$response->setErrors(array(KText::_('This cart does not belong to your customer account.')));
			echo $response->toJson();
			return;

		}

		// Get the cart details
		$cartDetails = $cartModel->getCartDetails($cartId);

		// See if checkout is permitted
		if (ConfigboxPermissionHelper::isPermittedAction('checkoutOrder', $cartDetails) == false) {

			$response = ConfigboxJsonResponse::makeOne();
			$response->setSuccess(false);
			$response->setErrors(array(KText::_('You cannot checkout this cart anymore.')));
			echo $response->toJson();
			return;

		}

		KenedoObserver::triggerEvent('onConfigBoxCheckout', array(&$cartDetails));

		$orderModel = KenedoModel::getModel('ConfigboxModelOrderrecord');

		// We gonna clear out any order records that have our cart ID,
		// here we load and remember them for after creating the new order record
		$recordIdsToDelete = $orderModel->getOrderRecordIdByCartId($cartId);

		// Get the status number for 'checked out'
		$status = KenedoObserver::triggerEvent('onConfigBoxGetStatusCodeForType', array('checked out'), true);

		// Create the order record. A failure throws, and the detail is already in the log by then, so
		// nothing readable by the customer has to be assembled from it here.
		try {
			$orderRecordId = $orderModel->createOrderRecord($cartDetails, $status);
		}
		catch (KenedoException $e) {

			$response = ConfigboxJsonResponse::makeOne();
			$response->setSuccess(false);
			$response->setErrors(array(KText::_('A system error occurred during order record creation. Please try again later.')));
			echo $response->toJson();
			return;

		}

		KenedoObserver::triggerEvent('onConfigBoxSetStatus', array($orderRecordId, $status));

		// Set the order_id in session
		$orderModel->setSessionOrderId($orderRecordId);

		// Delete any existing order records that relate to the given cart ID
		$adminOrderModel = KenedoModel::getModel('ConfigboxModelOrders');
		$adminOrderModel->delete($recordIdsToDelete);

		$cartModel->forgetMemoizedData();

		$checkoutViewUrl = KLink::getRoute('index.php?option=com_configbox&view=checkout&output_mode=view_only&order_id='.$orderRecordId, false);

		// Send the JSON for the JS part to pick up
		$response = ConfigboxJsonResponse::makeOne();
		$response->setSuccess(true);
		$response->setCustomData('checkoutViewUrl', $checkoutViewUrl);
		echo $response->toJson();

	}

	function removeCartPosition() {

		// The redirect-flow twin of removePosition(), kept for links in customization templates and
		// for JS-off browsers. Stock templates' links are intercepted by configbox/cart::initLinkTasks,
		// which calls removePosition instead - reaching THIS means neither happened.
		KLog::logLegacyCall('removeCartPosition was requested as a page (redirect flow). Use the removePosition endpoint and navigate client-side, like the stock cart JS does.');

		// Get the position id from request
		$positionId = KRequest::getInt('cart_position_id');

		// Get the position model
		$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');

		// Check if the position exists
		if ($positionModel->getPosition($positionId) == null) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('Position does not exist.'));
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&view=cart', false));
			return;
		}

		// Check if the user owns this position
		if ($positionModel->userOwnsPosition($positionId) == false) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('You cannot remove this position.'));
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&view=cart', false));
			return;
		}

		// And whether the cart it sits in may still be changed - the same question the cart template
		// asks before it renders the link at all ($this->canEditOrder), asked again here because the
		// template is not the only way to reach this task.
		if ($this->cartIsEditable($positionModel->getPosition($positionId)->cart_id) == false) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('You cannot edit this order anymore.'));
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&view=cart', false));
			return;
		}

		// Try removing the position
		$success = $positionModel->removePosition($positionId);

		// Get the right feedback text
		$message = ($success) ? KText::_('Product removed from order') : KText::_('Could not remove product from order');

		KenedoPlatform::p()->sendSystemMessage($message);
		$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&view=cart', false));

	}

	function editCartPosition() {

		// The redirect-flow twin of editPosition(), kept for links in customization templates and
		// for JS-off browsers - see removeCartPosition().
		KLog::logLegacyCall('editCartPosition was requested as a page (redirect flow). Use the editPosition endpoint and navigate to its configuratorUrl client-side, like the stock cart JS does.');

		// Get the position id from request
		$positionId = KRequest::getInt('cart_position_id');

		// Get the position model
		$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');

		// Check if the user owns this position
		if ($positionModel->userOwnsPosition($positionId) == false) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('Order not found.'));
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&view=cart', false));
			return;
		}

		// Set the id, get position data
		$positionModel->setId($positionId);
		$positionData = $positionModel->getPosition($positionId);

		if (!$positionData) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('Order not found.'));
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&view=cart', false));
			return;
		}

		// Reopening a line takes it out of the cart, so it is an edit like any other and the order's
		// status decides. Without this the link reopened a line of an order that had already been
		// placed - the cart template hides it then, but the URL stayed reachable.
		if ($this->cartIsEditable($positionData->cart_id) == false) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('You cannot edit this order anymore.'));
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&view=cart', false));
			return;
		}

		// Edit the position
		$positionModel->editPosition($positionId, array('finished' => 0));

		// The user can request a specific configurator page to get to, if not, go to the first one

		$productId = $positionData->prod_id;
		$pageId = KRequest::getInt('page_id', 0);

		if (!$pageId) {
			$productModel = KenedoModel::getModel('ConfigboxModelProduct');
			$product = $productModel->getProduct($positionData->prod_id);
			$pageId = $product->firstPageId;
		}

		$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&view=configuratorpage&prod_id=' . intval($productId) . '&page_id=' . intval($pageId), false));
		$this->redirect();

	}

	/**
	 * Sets a cart line's quantity.
	 *
	 * Answers with the envelope: 200 and the updated line plus the cart's new totals, so a caller
	 * that just changed a quantity does not have to fetch the cart again to show the new price.
	 *
	 * Previously this collected error strings and then, before checking them, dereferenced the
	 * position it had just failed to find — so a request naming a position that does not exist died
	 * with a fatal instead of answering. Each check now ends the request where it fails.
	 *
	 * Request:  POST controller=cart&task=setCartPositionQuantity&cart_position_id=<int>&quantity=<int>
	 * Response: 200 {cartPositionId, quantity, position{}, cart{}}
	 *           400 INVALID_QUANTITY / 404 CART_POSITION_NOT_FOUND / 409 CART_NOT_EDITABLE
	 *           500 QUANTITY_UPDATE_FAILED
	 */
	function setCartPositionQuantity() {

		$position = $this->requireOwnedPosition();

		if (!$position) {
			return;
		}

		$quantity = KRequest::getInt('quantity', 0);

		// The upper bound is what the `quantity` column can hold, NOT a business rule - a store that
		// sells fifty thousand of something must still be able to. Without it the oversized value
		// reached MySQL and came back as "Out of range value for column 'quantity' at row 1": a raw
		// database error, naming an internal column, handed to whoever called the API. Callers that
		// are not people - an assistant working the cart over MCP - get nothing actionable from that,
		// and a store that wants a real ceiling sets it as a business rule elsewhere.
		if ($quantity < 1 || $quantity > self::MAX_CART_QUANTITY) {

			// Both the envelope message and the field issue say what the bound IS. A caller that is
			// handed only "Invalid quantity" has to guess which end it broke, and guessing is what a
			// non-human caller will do badly.
			$message = KText::sprintf('Quantity must be a whole number between 1 and %s.', self::MAX_CART_QUANTITY);

			ConfigboxApiResponse::badRequest('INVALID_QUANTITY', $message)
				->addIssue('quantity', 'INVALID_QUANTITY', $message)
				->send();

			return;
		}

		if ($this->cartIsEditable($position->cart_id) == false) {

			ConfigboxApiResponse::conflict('CART_NOT_EDITABLE', KText::_('You cannot edit this order anymore.'))->send();

			return;
		}

		$cartModel = KenedoModel::getModel('ConfigboxModelCart');
		$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');

		// A product whose quantity lives INSIDE a question (ConfigboxQuestion::providesCartQuantity)
		// must not have its position row written directly: the quantity may feed the price formula,
		// so the change goes through the question's selection and the regular engine path —
		// validation (the type's own bounds and message), rules, recalculation — and the position
		// row follows via the setSelection sync. A direct write here would show a quantity the
		// line's price never saw.
		$quantityQuestion = ConfigboxQuestion::getCartQuantityQuestion($position->prod_id);

		if ($quantityQuestion) {

			$configuration = ConfigboxConfiguration::getInstance($position->id);
			$currentSelection = $configuration->getSelection($quantityQuestion->id);

			$newSelection = $quantityQuestion->applyCartQuantity($currentSelection, $quantity);

			// The type could not put the quantity into the selection (base behaviour, or an
			// unanswered question it cannot invent values for) — then the quantity is not
			// changeable from the cart for this line.
			if ($quantityQuestion->getCartQuantity($quantityQuestion->getStorableValue($newSelection)) !== intval($quantity)) {

				ConfigboxApiResponse::conflict('QUANTITY_NOT_CART_EDITABLE', KText::_('The quantity of this item is set in its configuration. Please edit the item to change it.'))->send();

				return;
			}

			$validity = $quantityQuestion->isValidValue($newSelection);

			if ($validity !== true) {

				ConfigboxApiResponse::validationFailed('INVALID_QUANTITY', (string) $validity)
					->addIssue('quantity', 'INVALID_QUANTITY', (string) $validity)
					->send();

				return;
			}

			// The engine reads the configuration ambiently through the position model's current id;
			// requireOwnedPosition() has not bound it in this controller, so bind explicitly. The
			// customer asked for exactly this change, so cascades it drags along are confirmed.
			ConfigboxConfiguratorApiHelper::bindPosition($position->id);

			$raw = ConfigboxConfiguratorHelper::getMakeSelectionResponse($quantityQuestion->id, $newSelection, 0, true);

			if (!empty($raw['error'])) {

				ConfigboxApiResponse::serverError('QUANTITY_UPDATE_FAILED', (string) $raw['error'])->send();

				return;
			}

			// Read back what actually got stored (validation may have adjusted it); the position
			// row was synced by the selection store.
			$storedQuantity = $quantityQuestion->getCartQuantity($configuration->getSelection($quantityQuestion->id));
			$quantity = ($storedQuantity !== null) ? $storedQuantity : $quantity;

		}
		elseif ($positionModel->updateQuantity($position->id, $quantity) == false) {

			ConfigboxApiResponse::serverError('QUANTITY_UPDATE_FAILED', KText::_('Could not update the quantity.'))->send();

			return;
		}

		// The cart's totals are memoized per request and the quantity just changed them.
		$cartModel->forgetMemoizedData();
		$positionModel->forgetMemoizedData();

		$cartDetails = $cartModel->getCartDetails($position->cart_id);

		$data = array(
			'cartPositionId' => (int) $position->id,
			'quantity'       => $quantity,
			'cart'           => ConfigboxConfiguratorApiHelper::projectCart($cartDetails),
		);

		if (!empty($cartDetails->positions[$position->id])) {
			$data['position'] = ConfigboxConfiguratorApiHelper::projectCartPosition($cartDetails->positions[$position->id]);
		}

		ConfigboxApiResponse::ok($data)->send();

	}

	function copyCartPosition() {

		// The redirect-flow twin of copyPosition(), kept for links in customization templates and
		// for JS-off browsers - see removeCartPosition().
		KLog::logLegacyCall('copyCartPosition was requested as a page (redirect flow). Use the copyPosition endpoint and navigate to its configuratorUrl client-side, like the stock cart JS does.');

		$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');
		$positionId = KRequest::getInt('cart_position_id');

		// THIS TASK USED TO CHECK NOTHING. copyPosition() writes the duplicate into the SOURCE's
		// cart, so anybody who guessed an id could add unfinished lines to a stranger's cart -
		// they could not read the result (the editCartPosition redirect below refuses on
		// ownership), but the write landed. Its twin copyPosition() had both checks from the
		// start; this one now asks the same two questions.
		if ($positionModel->userOwnsPosition($positionId) == false) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('Order not found.'));
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&view=cart', false));
			return;
		}

		if ($this->cartIsEditable($positionModel->getPosition($positionId)->cart_id) == false) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('You cannot edit this order anymore.'));
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&view=cart', false));
			return;
		}

		$positionId = $positionModel->copyPosition($positionId);
		$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&controller=cart&task=editCartPosition&cart_position_id='.intval($positionId),false));

	}

	/**
	 * Adds a product to the cart and answers with the envelope - the last cart link task off the
	 * redirect (contract §8). The position exists either way; `complete` says which way:
	 *
	 * - complete: it finished straight into the cart; `redirectUrl` is the cart.
	 * - incomplete: required questions are unanswered; `missingSelections` names them and
	 *   `redirectUrl` is the configurator page to continue at. The feedback message still queues on
	 *   the session, so the page the client navigates to shows it exactly as the redirect used to.
	 *
	 * The storefront's Buy links are intercepted by `configbox/cart::initLinkTasks`, which navigates
	 * to `redirectUrl` - navigation is the client's job now, same principle as loginUser.
	 *
	 * Request:  POST controller=cart&task=addProductToCart&prod_id=<int>
	 * Response: 201 {cartPositionId, complete, redirectUrl, cart?|missingSelections?}
	 *           400 MISSING_PARAMETER
	 */
	function addProductToCart() {

		if (ConfigboxUserHelper::getUserId() == 0) {
			$userId = ConfigboxUserHelper::createNewUser();
			ConfigboxUserHelper::setUserId($userId);
		}

		$productId = KRequest::getInt('prod_id',0);
		if (!$productId) {
			ConfigboxApiResponse::badRequest('MISSING_PARAMETER', 'prod_id is required.')->send();
			return;
		}

		$cartModel = KenedoModel::getModel('ConfigboxModelCart');
		$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');

		// Create a cart if we got none yet
		if (!$cartModel->getSessionCartId()) {
			$cartId = $cartModel->createCart();
			$cartModel->setSessionCartId($cartId);
		}

		$cartId = $cartModel->getSessionCartId();

		// Set up the new position
		$positionId = $positionModel->createPosition($cartId, $productId);

		// Check for missing elements
		$missingSelections = $positionModel->getMissingSelections();
		if ($missingSelections) {

			// The feedback queues on the session exactly as the redirect flow did, so the
			// configurator page the client navigates to shows it.
			$text = '<div>'.KText::_('Before finishing the configuration you have to make a choice for these required questions:').'</div>';
			$text .= '<ul>';
			foreach ($missingSelections as $missingElement) {
				$text .= '<li>'.$missingElement['title'].'</li>';
			}
			$text .= '</ul>';

			KenedoPlatform::p()->sendSystemMessage($text);

			$firstMissing = $missingSelections[0];

			ConfigboxApiResponse::created(array(
				'cartPositionId'    => (int) $positionId,
				'complete'          => false,
				'missingSelections' => array_values($missingSelections),
				'redirectUrl'       => KLink::getRoute('index.php?option=com_configbox&view=configuratorpage&prod_id='.(int) $firstMissing['productId'].'&page_id='.(int) $firstMissing['pageId'], false),
			))->send();

			return;
		}

		$positionModel->editPosition($positionId, array('finished'=>1));
		$cartDetails = $cartModel->getCartDetails($cartId);
		KenedoObserver::triggerEvent('onConfigBoxAddToCart',array(&$cartDetails));

		ConfigboxApiResponse::created(array(
			'cartPositionId' => (int) $positionId,
			'complete'       => true,
			'redirectUrl'    => KLink::getRoute($cartDetails->redirectURL, false),
			'cart'           => ConfigboxConfiguratorApiHelper::projectCart($cartDetails),
		))->send();

	}

	function getUrlSegments(&$queryParameters) {

		// Get the right language (either from query string or from current platform language)
		$langTag = (!empty($queryParameters['lang'])) ? $queryParameters['lang'] : KenedoPlatform::p()->getLanguageTag();

		$id = KenedoRouterHelper::getItemIdByLink('index.php?option=com_configbox&view=cart', $langTag);

		// A cart addressed by id becomes a segment: /cart/4812 rather than /cart?cart_id=4812. The
		// cart view has always accepted cart_id (that is how a saved cart is reopened from the account
		// page); this only gives it a readable URL, which matters now that an assistant hands one to a
		// customer. Consuming the parameter is what keeps it out of the query string.
		$segments = array();

		if (!empty($queryParameters['cart_id'])) {
			$segments[] = (int) $queryParameters['cart_id'];
			unset($queryParameters['cart_id']);
		}

		if ($id) {
			unset($queryParameters['view']);
			$queryParameters['Itemid'] = $id;
		}

		return $segments;

	}

	function reloadCartSummary() {

		$view = $this->getDefaultView();

		// NOT the visitor returning to their basket. The checkout view reloads this fragment
		// underneath itself whenever the delivery or payment choice changes, so this render happens
		// while checkout is OPEN - and the order record an open checkout wrote is the one the
		// customer is about to place. Releasing here would delete it out from under them, and the
		// place-order that follows would have nothing to place.
		$view->mayReleaseAbandonedCheckout = false;

		$view->prepareTemplateVars();
		$view->renderView('summary');

	}

	// ---------------------------------------------------------------------------------------------
	// Runtime API — the cart, without a rendered page
	//
	// removeCartPosition / editCartPosition / copyCartPosition above stay as they are: they are
	// reached as plain links from the cart template and their job is to change something and put
	// the customer on the next page. The tasks below do the same mutations and answer with data,
	// leaving the navigation to whoever called. Both sets go through the same model methods.
	//
	// @see ConfigboxConfiguratorApiHelper
	// @see docs/technical/com_configbox_api_contract.md §7
	// ---------------------------------------------------------------------------------------------

	/**
	 * Whether the cart holding a position may still be changed.
	 *
	 * The SECOND question every mutating cart task has to ask, next to ownership: a cart that has
	 * become an order stops being a shopping basket. `editOrder` resolves through the order
	 * observer, which grants it for the statuses where nothing has been committed yet — not
	 * ordered, saved, quotation requested, quotation sent — and refuses it once the order is in
	 * checkout, placed, paid or shipped. A connector may add statuses of its own and answer for
	 * them; one that stays silent leaves the cart editable, which is the established meaning of
	 * "no opinion" here (ConfigboxPermissionHelper::isPermittedAction).
	 *
	 * The cart view asks the same question once for the whole page ($this->canEditOrder) and hides
	 * the controls when the answer is no. That is presentation, not enforcement — every task
	 * behind those controls, redirect flow and runtime API alike, asks again.
	 *
	 * @param int $cartId
	 * @return bool
	 */
	protected function cartIsEditable($cartId) {

		$cartModel = KenedoModel::getModel('ConfigboxModelCart');
		$cartDetails = $cartModel->getCartDetails((int) $cartId);

		return (ConfigboxPermissionHelper::isPermittedAction('editOrder', $cartDetails) == true);

	}

	/**
	 * Resolves `cart_position_id` (or `cartPositionId`) from the request, checking ownership.
	 *
	 * Emits the problem response and returns null when anything is wrong. 404 for a position that
	 * belongs to somebody else, same as the configurator surface — see that one for why not 403.
	 *
	 * @return object|null
	 */
	protected function requireOwnedPosition() {

		$positionId = KRequest::getInt('cart_position_id', 0);

		if (!$positionId) {
			$positionId = KRequest::getInt('cartPositionId', 0);
		}

		if (!$positionId) {

			ConfigboxApiResponse::badRequest('NO_CART_POSITION', KText::_('No cart position id provided.'))->send();

			return null;
		}

		$position = ConfigboxConfiguratorApiHelper::getOwnedPosition($positionId);

		if (!$position) {

			ConfigboxApiResponse::notFound('CART_POSITION_NOT_FOUND', KText::_('Cart position does not exist or does not belong to your user account.'))->send();

			return null;
		}

		return $position;

	}

	/**
	 * Applies the language the caller asked for, answering 400 itself if it is not one this store runs.
	 *
	 * `languageTag`, not `language` — Joomla's site language filter eats the latter before the
	 * component sees it. Factored out of getCart(), which carried this block inline, so the tasks
	 * below cannot drift from it.
	 *
	 * @return bool False when it already sent a refusal and the caller should return.
	 */
	protected function applyLanguageFromRequest() {

		$languageTag = KRequest::getString('languageTag', '');

		if ($languageTag === '') {
			$languageTag = KRequest::getString('language', '');
		}

		if (ConfigboxConfiguratorApiHelper::applyLanguage($languageTag) == false) {

			ConfigboxApiResponse::badRequest('UNKNOWN_LANGUAGE', KText::sprintf('Language "%s" is not active on this store.', $languageTag))->send();

			return false;
		}

		return true;
	}

	/**
	 * Saves the cart, so the customer can come back to it later.
	 *
	 * WHAT A SAVED CART IS IN THIS PRODUCT, because the name is misleading: it is NOT a copy. Saving
	 * writes an order record with status 8 (Saved) that POINTS at the still-live cart
	 * (`createOrderRecord($cartDetails, 8)`), so the cart and its lines stay editable and the saved
	 * entry follows those edits. That is the existing behaviour of the storefront's own save button,
	 * and this task deliberately does the same thing rather than inventing a second meaning for it.
	 *
	 * WHY IT EXISTS AT ALL, given controllers/saveorder.php already saves: that one is a customer FORM
	 * handler - it validates address fields, can register a platform account, and answers the older
	 * ad-hoc JSON shape with a redirect URL. An assistant has no form and no browser to redirect; it
	 * needs the envelope and nothing else. The saving itself is the same call.
	 *
	 * Gated on the customer group's save permission (`isPermittedAction('saveOrder')`), the same gate
	 * the storefront button honours, so a group that may not save carts cannot save one this way
	 * either.
	 *
	 * Request:  POST controller=cart&task=saveCart[&cart_id=<int>]
	 * Response: 200 {cartId, orderId, url, savedAt}
	 *           403 CART_NOT_YOURS / SAVE_NOT_PERMITTED, 404 CART_NOT_FOUND, 409 CART_NOT_EDITABLE
	 */
	function saveCart() {

		if (!$this->applyLanguageFromRequest()) {
			return;
		}

		$cartModel = KenedoModel::getModel('ConfigboxModelCart');

		$cartId = KRequest::getInt('cart_id', 0);

		if (!$cartId) {
			$cartId = (int) $cartModel->getSessionCartId();
		}

		if (!$cartId) {
			ConfigboxApiResponse::notFound('CART_NOT_FOUND', KText::_('There is no cart to save.'))->send();
			return;
		}

		// Same ownership rule as every other cart-id-addressed operation.
		if ($cartModel->cartBelongsToUser($cartId) == false) {
			ConfigboxApiResponse::forbidden('CART_NOT_YOURS', KText::_('That cart does not belong to your user account.'))->send();
			return;
		}

		// getCartDetails(), not getCartData(): the latter is the bare cart row, so its `positions` are
		// never populated and every cart would look empty - and isPermittedAction() reads the status
		// that only the details carry.
		$cartDetails = $cartModel->getCartDetails($cartId);

		if (!$cartDetails) {
			ConfigboxApiResponse::notFound('CART_NOT_FOUND', KText::_('That cart does not exist.'))->send();
			return;
		}

		if (empty($cartDetails->positions)) {
			ConfigboxApiResponse::badRequest('CART_EMPTY', KText::_('An empty cart cannot be saved.'))->send();
			return;
		}

		// The customer group's switch, honoured exactly as the storefront's save button honours it.
		if (ConfigboxPermissionHelper::isPermittedAction('saveOrder', $cartDetails) == false) {
			ConfigboxApiResponse::forbidden('SAVE_NOT_PERMITTED', KText::_('Saving carts is not available for your account.'))->send();
			return;
		}

		$orderModel = KenedoModel::getModel('ConfigboxModelOrderrecord');
		$orderId = $orderModel->createOrderRecord($cartDetails, 8);

		if (!$orderId) {
			ConfigboxApiResponse::serverError('SAVE_FAILED', KText::_('The cart could not be saved.'))->send();
			return;
		}

		ConfigboxApiResponse::ok(array(
			'cartId'  => (int) $cartId,
			'orderId' => (int) $orderId,
			// The page the customer opens to get back to it - the whole point of saving.
			'url'     => ConfigboxConfiguratorApiHelper::getCartUrl($cartId),
			'savedAt' => gmdate('Y-m-d H:i:s'),
		))->send();
	}

	/**
	 * The customer's saved carts, newest first.
	 *
	 * A saved cart is an order record with status 8 pointing at a live cart (see saveCart()), so this
	 * is their order history filtered to that status, projected down to what is useful for coming back
	 * to one: which cart, when it was saved, what is in it, and the URL to open it.
	 *
	 * Request:  GET controller=cart&task=listSavedCarts
	 * Response: 200 {savedCarts[{orderId, cartId, savedAt, itemCount, url}]}
	 */
	function listSavedCarts() {

		if (!$this->applyLanguageFromRequest()) {
			return;
		}

		$ordersModel = KenedoModel::getModel('ConfigboxModelOrders');
		$cartModel   = KenedoModel::getModel('ConfigboxModelCart');

		// getUserOrders() is already scoped to the acting customer.
		$records = (array) $ordersModel->getUserOrders();

		$saved = array();

		foreach ($records as $record) {

			if ((int) $record->status !== 8 || empty($record->cart_id)) {
				continue;
			}

			// The cart may have been consumed or removed since; skip rather than advertise a dead link.
			if ($cartModel->cartBelongsToUser($record->cart_id) == false) {
				continue;
			}

			$cartDetails = $cartModel->getCartDetails($record->cart_id);

			$saved[] = array(
				'orderId'   => (int) $record->id,
				'cartId'    => (int) $record->cart_id,
				'savedAt'   => isset($record->created_on) ? $record->created_on : null,
				'itemCount' => ($cartDetails && !empty($cartDetails->positions)) ? count($cartDetails->positions) : 0,
				'url'       => ConfigboxConfiguratorApiHelper::getCartUrl($record->cart_id),
			);
		}

		// `total` carries the count, as every other list envelope in this API does - the entity API's
		// matching-records-before-paging, and `list_products`. Present even when the list is empty, so
		// a caller never has to tell "none saved" apart from "the key is missing on this response".
		ConfigboxApiResponse::ok(array('savedCarts' => $saved, 'total' => count($saved)))->send();
	}

	/**
	 * The cart's contents and totals.
	 *
	 * Defaults to the session's cart, which is what a client with a cookie jar wants; pass `cart_id`
	 * to name one explicitly. An empty cart is a 200 with no positions, not a 404 — "you have
	 * nothing in your cart" is an answer, not a failure.
	 *
	 * Request:  GET controller=cart&task=getCart[&cart_id=<int>]
	 * Response: 200 {cartId, positions[{cartPositionId, title, quantity, selections[], total{}}],
	 *                itemCount, totals{}}
	 *           403 CART_NOT_YOURS / 404 CART_NOT_FOUND
	 */
	function getCart() {

		// `languageTag`, not `language` — Joomla's site language filter eats the latter before the
		// component sees it. See ConfigboxControllerConfiguratorpage::applyRequestedLanguage().
		$languageTag = KRequest::getString('languageTag', '');

		if ($languageTag === '') {
			$languageTag = KRequest::getString('language', '');
		}

		if (ConfigboxConfiguratorApiHelper::applyLanguage($languageTag) == false) {

			ConfigboxApiResponse::badRequest('UNKNOWN_LANGUAGE', KText::sprintf('Language "%s" is not active on this store.', $languageTag))->send();

			return;
		}

		$cartModel = KenedoModel::getModel('ConfigboxModelCart');

		$cartId = KRequest::getInt('cart_id', 0);

		if (!$cartId) {
			$cartId = KRequest::getInt('cartId', 0);
		}

		if (!$cartId) {
			$cartId = $cartModel->getSessionCartId();
		}

		// No cart yet is not an error either — it is the answer for a client that has not started.
		if (!$cartId) {

			ConfigboxApiResponse::ok(array(
				'cartId'    => 0,
				'positions' => array(),
				'itemCount' => 0,
			))->send();

			return;
		}

		if ($cartModel->cartBelongsToUser($cartId) == false) {

			ConfigboxApiResponse::forbidden('CART_NOT_YOURS', KText::_('This cart does not belong to your customer account.'))->send();

			return;
		}

		try {

			$cartDetails = $cartModel->getCartDetails($cartId);

			if (!$cartDetails) {

				ConfigboxApiResponse::notFound('CART_NOT_FOUND', KText::sprintf('Cart %s does not exist.', $cartId))->send();

				return;
			}

			ConfigboxApiResponse::ok(ConfigboxConfiguratorApiHelper::projectCart($cartDetails))->send();

		}
		catch (Exception $e) {

			KLog::logException($e);

			ConfigboxApiResponse::serverError('CART_READ_FAILED', $e->getMessage())->send();

		}

	}

	/**
	 * Takes a line out of the cart.
	 *
	 * Answers with the cart as it now stands, so a client does not need a second call to show the
	 * result. The customer-facing counterpart to removeCartPosition(), which redirects.
	 *
	 * Request:  POST controller=cart&task=removePosition&cart_position_id=<int>
	 * Response: 200 {cartPositionId, removed:true, cart{}}
	 *           404 CART_POSITION_NOT_FOUND / 409 CART_NOT_EDITABLE / 500 REMOVE_FAILED
	 */
	function removePosition() {

		$position = $this->requireOwnedPosition();

		if (!$position) {
			return;
		}

		$cartId = (int) $position->cart_id;

		if ($this->cartIsEditable($cartId) == false) {

			ConfigboxApiResponse::conflict('CART_NOT_EDITABLE', KText::_('You cannot edit this order anymore.'))->send();

			return;
		}

		$cartModel = KenedoModel::getModel('ConfigboxModelCart');
		$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');

		if ($positionModel->removePosition($position->id) == false) {

			ConfigboxApiResponse::serverError('REMOVE_FAILED', KText::_('Could not remove product from order'))->send();

			return;
		}

		// removePosition() clears the position model's session pointer and the cart's memo; re-read
		// so the cart we answer with is the one that exists now.
		$cartModel->forgetMemoizedData();

		ConfigboxApiResponse::ok(array(
			'cartPositionId' => (int) $position->id,
			'removed'        => true,
			'cart'           => ConfigboxConfiguratorApiHelper::projectCart($cartModel->getCartDetails($cartId)),
		))->send();

	}

	/**
	 * Reopens a finished cart line for configuring.
	 *
	 * Unsets the line's `finished` flag, which takes it out of the cart and back into the
	 * configurator, and answers with the configuration as it stands so a client can carry straight
	 * on choosing. The counterpart to editCartPosition(), which does the same and then redirects to
	 * a configurator page.
	 *
	 * Request:  POST controller=cart&task=editPosition&cart_position_id=<int>
	 * Response: 200 {cartPositionId, productId, pageId, configuration{}}
	 *           404 CART_POSITION_NOT_FOUND / 409 CART_NOT_EDITABLE
	 */
	function editPosition() {

		$position = $this->requireOwnedPosition();

		if (!$position) {
			return;
		}

		if ($this->cartIsEditable($position->cart_id) == false) {

			ConfigboxApiResponse::conflict('CART_NOT_EDITABLE', KText::_('You cannot edit this order anymore.'))->send();

			return;
		}

		try {

			$cartModel = KenedoModel::getModel('ConfigboxModelCart');
			$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');

			// REOPENING MAKES THIS THE POSITION THE CUSTOMER IS WORKING ON, and that has to be said
			// out loud: `setId($id)` with its default `$remember` writes the session's
			// `cart_position_id`, which is what the configurator page resolves when it renders. The
			// `configuratorUrl` below names a product and a page but NOT a position, so without this
			// the visitor lands on whatever the session last pointed at.
			//
			// Not academic - watched it on the storefront. A copy made earlier in the conversation had
			// left its own unfinished position current, so "take me back and change the battery on
			// this bike" reopened the right line and then showed the customer a different one. The
			// legacy editCartPosition link always did this (setId, then edit); the runtime task
			// inherited the reopen but not the pointer, because requireOwnedPosition() binds with
			// `remember = false` on purpose - a READ must not move the pointer. A reopen is not a read.
			$positionModel->setId($position->id);
			$positionModel->editPosition($position->id, array('finished' => 0));

			$cartModel->forgetMemoizedData();

			// Which page the client should show, for one that wants to mirror the storefront's flow.
			$pageId = KRequest::getInt('page_id', 0);

			if (!$pageId) {
				$productModel = KenedoModel::getModel('ConfigboxModelProduct');
				$product = $productModel->getProduct($position->prod_id);
				$pageId = $product ? (int) $product->firstPageId : 0;
			}

			ConfigboxApiResponse::ok(array(
				'cartPositionId'  => (int) $position->id,
				'productId'       => (int) $position->prod_id,
				'pageId'          => (int) $pageId,
				// Routed as DATA, not as a redirect - a storefront client navigates here, an API
				// client ignores it and carries on with the configuration below.
				'configuratorUrl' => KLink::getRoute('index.php?option=com_configbox&view=configuratorpage&prod_id='.(int) $position->prod_id.'&page_id='.(int) $pageId, false),
				'configuration'   => ConfigboxConfiguratorApiHelper::getConfiguration($position->id),
			))->send();

		}
		catch (Exception $e) {

			KLog::logException($e);

			ConfigboxApiResponse::serverError('EDIT_FAILED', $e->getMessage())->send();

		}

	}

	/**
	 * Duplicates a cart line, selections and all.
	 *
	 * The copy comes back UNFINISHED — that is what copyPosition() produces, and it is the point:
	 * the customer wanted "another one like this, but different", so the copy is ready to be
	 * configured rather than sitting in the cart as a second identical line. A client that wants a
	 * second identical line should raise the quantity instead.
	 *
	 * Request:  POST controller=cart&task=copyPosition&cart_position_id=<int>
	 * Response: 201 {cartPositionId, sourceCartPositionId, productId, configuration{}}
	 *           404 CART_POSITION_NOT_FOUND / 409 CART_NOT_EDITABLE / 500 COPY_FAILED
	 */
	function copyPosition() {

		$position = $this->requireOwnedPosition();

		if (!$position) {
			return;
		}

		if ($this->cartIsEditable($position->cart_id) == false) {

			ConfigboxApiResponse::conflict('CART_NOT_EDITABLE', KText::_('You cannot edit this order anymore.'))->send();

			return;
		}

		try {

			$cartModel = KenedoModel::getModel('ConfigboxModelCart');
			$positionModel = KenedoModel::getModel('ConfigboxModelCartposition');
			$newPositionId = $positionModel->copyPosition($position->id);

			if (!$newPositionId) {

				ConfigboxApiResponse::serverError('COPY_FAILED', KText::_('Could not copy the configuration.'))->send();

				return;
			}

			$cartModel->forgetMemoizedData();

			// The copy comes back unfinished, ready to configure - so hand over where configuring
			// happens, the same way editPosition does. The legacy copy link's whole redirect chain
			// (copy -> editCartPosition -> configurator) collapses into the client navigating here.
			$productModel = KenedoModel::getModel('ConfigboxModelProduct');
			$product = $productModel->getProduct($position->prod_id);
			$pageId = $product ? (int) $product->firstPageId : 0;

			ConfigboxApiResponse::created(array(
				'cartPositionId'       => (int) $newPositionId,
				'sourceCartPositionId' => (int) $position->id,
				'productId'            => (int) $position->prod_id,
				'pageId'               => $pageId,
				'configuratorUrl'      => KLink::getRoute('index.php?option=com_configbox&view=configuratorpage&prod_id='.(int) $position->prod_id.'&page_id='.$pageId, false),
				'configuration'        => ConfigboxConfiguratorApiHelper::getConfiguration($newPositionId),
			))->send();

		}
		catch (Exception $e) {

			KLog::logException($e);

			ConfigboxApiResponse::serverError('COPY_FAILED', $e->getMessage())->send();

		}

	}

}