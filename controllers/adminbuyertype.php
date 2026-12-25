<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The back office's correction of an order's "Bought as" (ConfigboxBuyerType::correctOrder()): a reason is required,
 * the change goes into the staff activity, the prices stay and nothing is sent. Answers JSON with the refreshed panel
 * (ConfigboxViewAdminbuyertype), which configbox/adminbuyertype puts in place of the old one.
 */
class ConfigboxControllerAdminbuyertype extends KenedoController {

	/**
	 * Changes what is recorded on the order.
	 *
	 * @return string[]
	 */
	protected function getTaskGuards() {
		return array(
			'correct' => KenedoController::GUARD_FORM,
		);
	}

	protected function getDefaultModel() {
		return NULL;
	}

	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewAdminbuyertype');
	}

	protected function getDefaultViewList() {
		return NULL;
	}

	protected function getDefaultViewForm() {
		return NULL;
	}

	/**
	 * Params: doc_id (the order), buyer_type (private | company), reason. Answers {ok, message, buyerType, html}.
	 */
	function correct() {

		$this->isAuthorized() or $this->abortUnauthorized();

		$orderId = KRequest::getInt('doc_id', 0);
		if (!$orderId) {
			ConfigboxApiResponse::problem(400, 'BAD_REQUEST', 'doc_id is needed.')->send();
			return;
		}

		// A regional sales manager does not correct what the store recorded
		if (ConfigboxCommerce2ManagerScope::isRestricted()) {
			ConfigboxApiResponse::problem(403, 'NOT_PERMITTED', KText::_('You are not permitted to do this.'))->send();
			return;
		}

		try {
			$order = ConfigboxBuyerType::correctOrder($orderId, KRequest::getKeyword('buyer_type', ''), KRequest::getString('reason', ''));
		}
		catch (KenedoValidationException $e) {
			ConfigboxApiResponse::problem(422, 'VALIDATION_FAILED', $e->getMessage())->send();
			return;
		}
		catch (Exception $e) {
			KLog::logException($e);
			ConfigboxApiResponse::problem(500, 'INTERNAL_ERROR', $e->getMessage())->send();
			return;
		}

		$view = KenedoView::getView('ConfigboxViewAdminbuyertype');
		$view->setDocument('order', $orderId);

		ConfigboxApiResponse::ok(array(
			'ok'        => true,
			'buyerType' => (string) $order->buyer_type,
			'message'   => KText::_('BUYER_TYPE_ADMIN_CORRECTED', 'Corrected and recorded in the staff activity.'),
			'html'      => $view->getViewOutput('default'),
		))->send();
	}

}
