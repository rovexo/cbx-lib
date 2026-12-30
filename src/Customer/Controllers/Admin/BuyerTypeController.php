<?php

namespace Rovexo\CbxCore\Customer\Controllers\Admin;

use ConfigboxApiResponse;
use ConfigboxBuyerType;
use ConfigboxCommerce2ManagerScope;
use Exception;
use KRequest;
use Rovexo\CbxCore\Customer\Controllers\Admin\BuyerTypeController as ConfigboxControllerAdminbuyertype;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

/**
 * The back office's correction of an order's "Bought as" (ConfigboxBuyerType::correctOrder()): a reason is required,
 * the change goes into the staff activity, the prices stay and nothing is sent. Answers JSON with the refreshed panel
 * (ConfigboxViewAdminbuyertype), which configbox/adminbuyertype puts in place of the old one.
 */
#[LegacyName('ConfigboxControllerAdminbuyertype')]
class BuyerTypeController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'adminbuyertype';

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
