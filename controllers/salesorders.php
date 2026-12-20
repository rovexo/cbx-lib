<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxControllerSalesOrders — admin CRUD controller for Commerce 2 orders.
 * Metadata-driven Kenedo admin controller (list + form rendered from the model's getPropertyDefinitions()).
 */
class ConfigboxControllerSalesOrders extends KenedoController {

	/** @return ConfigboxModelSalesOrder */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelSalesOrder');
	}

	protected function getDefaultView() {
		return $this->getDefaultViewList();
	}

	/** @return ConfigboxViewSalesOrders */
	protected function getDefaultViewList() {
		return KenedoView::getView('ConfigboxViewSalesOrders');
	}

	/** @return ConfigboxViewSalesOrder */
	protected function getDefaultViewForm() {
		return KenedoView::getView('ConfigboxViewSalesOrder');
	}

	/**
	 * Back office, every task. The name carries no `admin` prefix, and without this declaration the
	 * order list answered an anonymous caller. The storefront's order area is commerce2order.
	 *
	 * @param string $task
	 * @return bool
	 */
	protected function requiresBackOfficeAccess($task) {
		return true;
	}

	/**
	 * Request guards that differ from what the task names say (KenedoController::getRequestGuard()).
	 *
	 * @return string[]
	 */
	protected function getTaskGuards() {
		return array(
			'resendOrderMail' => KenedoController::GUARD_FORM,
		);
	}

	/**
	 * "Send again" on an order's e-mails (ConfigboxCommerce2OrderMail::resend()): the mail as it would be written
	 * now, to whom it goes now - also when the store switched that mail off.
	 */
	function resendOrderMail() {

		$orderId = KRequest::getInt('id');

		if (KenedoPlatform::p()->isAdminArea() == false || KenedoPlatform::p()->isAuthorized('com_configbox.core.manage', NULL, 20) == false) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('You are not permitted to do this.'));
		}
		else {
			$result = ConfigboxCommerce2OrderMail::resend($orderId, KRequest::getString('kind', ''));
			KenedoPlatform::p()->sendSystemMessage($result['message'], $result['ok'] ? 'notice' : 'error');
		}

		$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&controller=salesorders&task=edit&id='.(int) $orderId, false));
		$this->redirect();
	}

	/**
	 * Approve or decline an order an AI agent placed, from "Agent orders waiting for approval".
	 * Approving turns the parked quote into the order; declining orders nothing. The customer is
	 * told by e-mail either way.
	 *
	 * Not for a regional sales manager: the task is not among those their view declares, and the
	 * document is named by `agent_order` - it is the store's approval.
	 */
	function decideAgentOrder() {

		$decision = KRequest::getString('decision', '');
		$redirect = ConfigboxAgentAccess::getOrderQueueLink();

		try {

			if (KenedoPlatform::p()->isAdminArea() == false || ConfigboxCommerce2ManagerScope::isRestricted()) {
				throw new KenedoValidationException(KText::_('You are not permitted to do this.'));
			}

			if ($decision !== 'approve' && $decision !== 'decline') {
				throw new KenedoValidationException(KText::_('COMMERCE2_PARTNER_DECIDE_INVALID', 'Choose to approve or to decline.'));
			}

			// The one approvals model decides (first decision wins); this queue is a shortcut to it.
			$result = ConfigboxApprovals::decide(ConfigboxApprovals::TYPE_AGENT_ORDER, KRequest::getInt('agent_order'), ($decision === 'approve'), KRequest::getString('decision_note', ''));
			$orderId = $result['orderId'];

			KenedoPlatform::p()->sendSystemMessage(($decision === 'approve')
				? ($orderId ? KText::_('AGENT_ORDER_APPROVED_MESSAGE', 'Approved - it is an order now. The customer was told by e-mail.') : KText::_('AGENT_ORDER_APPROVED_CHECKOUT_MESSAGE', 'Approved. The customer pays first: they got the checkout link by e-mail, and it is ordered once it is paid.'))
				: KText::_('AGENT_ORDER_DECLINED_MESSAGE', 'Declined - nothing was ordered. The customer was told by e-mail.'), 'notice');

			if ($orderId) {
				$redirect = 'index.php?option=com_configbox&controller=salesorders&task=edit&id='.(int) $orderId;
			}
		}
		catch (Exception $e) {
			KenedoPlatform::p()->sendSystemMessage($e->getMessage());
		}

		$this->setRedirect(KLink::getRoute($redirect, false));
		$this->redirect();
	}

	/**
	 * Admin action: manually mark an order paid (offline reconciliation — an invoice cleared, a bank transfer
	 * arrived). Funnels through the SAME Commerce2PaymentService::applyOutcome the webhook uses, so the ledger
	 * + order state stay consistent. Back office by requiresBackOfficeAccess(); the check below additionally
	 * keeps it to the admin application.
	 */
	function markPaid() {

		if (KenedoPlatform::p()->isAdminArea() == false || KenedoPlatform::p()->isAuthorized('com_configbox.core.manage', NULL, 20) == false) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('You are not permitted to do this.'));
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&controller=salesorders'));
			$this->redirect();
			return;
		}

		$orderId = KRequest::getInt('id');

		if (Commerce2PaymentService::markPaidByHand($orderId)) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_PAYMENT_MARKED_PAID'), 'notice');
		}
		else {
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_PAYMENT_MARK_PAID_FAILED', 'The order could not be marked paid. The payment log says why.'), 'error');
		}

		$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&controller=salesorders&task=edit&id='.(int) $orderId));
		$this->redirect();
	}

	/**
	 * The order confirmation as the customer gets it, from the back office's order page: PDF, or
	 * `document_format=html`. `copy=customer`: a sales partner's order at the partner's prices to its customer.
	 * The order is read through the model, so a regional sales manager gets only the orders of their partners, and an
	 * order that waits for its online payment has none.
	 */
	function downloadPdf() {

		$orderId = KRequest::getInt('id');
		$record = $orderId ? $this->getDefaultModel()->getRecord($orderId) : null;

		if (!$record) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('ORDER_NOT_FOUND', 'There is no such order.'));
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&controller=salesorders', false));
			$this->redirect();
			return;
		}

		$copy = (KRequest::getKeyword('copy', '') === 'customer') ? 'customer' : 'store';

		Commerce2QuoteDocument::sendOrder((int) $record->id, $copy);
	}

}
