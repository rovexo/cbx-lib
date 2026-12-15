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
				? KText::_('AGENT_ORDER_APPROVED_MESSAGE', 'Approved - it is an order now. The customer was told by e-mail.')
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
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_order` WHERE `id` = ".(int) $orderId);
		$order = $db->loadObject();

		if ($order) {
			$providerKey = $order->payment_provider_key ? $order->payment_provider_key : 'manual';
			$outcome = Commerce2PaymentOutcome::paid('manual-'.(int) $orderId, (float) $order->total_gross, (string) $order->currency, array('manual' => true));
			Commerce2PaymentService::applyOutcome((int) $orderId, $outcome, $providerKey);
			KenedoPlatform::p()->sendSystemMessage(KText::_('COMMERCE2_PAYMENT_MARKED_PAID'), 'notice');
		}

		$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&controller=salesorders&task=edit&id='.(int) $orderId));
		$this->redirect();
	}

}
