<?php

namespace Rovexo\CbxCore\Sales\Controllers;

use Rovexo\CbxCore\Access\AccessCheck;
use Commerce2PaymentService;
use Commerce2QuoteDocument;
use ConfigboxAgentAccess;
use ConfigboxApiResponse;
use ConfigboxApprovals;
use ConfigboxBackOfficeAccounts;
use ConfigboxCommerce2ManagerScope;
use ConfigboxCommerce2OrderMail;
use ConfigboxCommerceInvoice;
use ConfigboxComplianceRules;
use ConfigboxConfigurationCodes;
use ConfigboxCurrencyHelper;
use ConfigboxOrderRefund;
use ConfigboxWithdrawal;
use Exception;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Errors\ValidationException as KenedoValidationException;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Logging\Log as KLog;
use Rovexo\CbxCore\Framework\Mvc\Controller as KenedoController;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Controllers\SalesOrdersController as ConfigboxControllerSalesOrders;
use Rovexo\CbxCore\Sales\Models\SalesOrderModel as ConfigboxModelSalesOrder;
use Rovexo\CbxCore\Sales\Views\SalesOrdersView as ConfigboxViewSalesOrders;
use Rovexo\CbxCore\Sales\Views\SalesOrderView as ConfigboxViewSalesOrder;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Sales\Shipping\Shipments\Shipments;
use Rovexo\CbxCore\Sales\Shipping\Shipments\ShipmentUpdates;

use function header;
use function is_uploaded_file;
use function ob_clean;
use function sprintf;
use function strtolower;

/**
 * ConfigboxControllerSalesOrders — admin CRUD controller for Commerce 2 orders.
 * Metadata-driven Kenedo admin controller (list + form rendered from the model's getPropertyDefinitions()).
 */
#[LegacyName('ConfigboxControllerSalesOrders')]
class SalesOrdersController extends KenedoController {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'salesorders';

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
	 * Back office, every task. The name carries no `admin` prefix: this declaration makes the order list
	 * ask for back-office access. The storefront's order area is commerce2order.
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
			'recordWithdrawal' => KenedoController::GUARD_FORM,
			'markWithdrawalGoodsReceived' => KenedoController::GUARD_FORM,
			'generateConfigurationCode' => KenedoController::GUARD_FORM,
			'addShipment' => KenedoController::GUARD_FORM,
			'removeShipment' => KenedoController::GUARD_FORM,
			'updateShipments' => KenedoController::GUARD_FORM,
		);
	}

	/**
	 * "Add a shipment" on an order. POST: carrier, tracking_number, notify (1 = the mail "order shipped" to the customer).
	 */
	function addShipment() {

		$record = $this->getOrderForDocuments(true);
		$number = trim(KRequest::getString('shipment_number', ''));

		if ($record && $number === '') {
			KenedoPlatform::p()->sendSystemMessage(KText::_('CBX_SHIPMENT_NUMBER_MISSING', 'Enter the tracking number.'), 'error');
		}
		elseif ($record) {
			$orderId = (int) $record->id;
			Cbx::get(Shipments::class)->addToOrder($orderId, KRequest::getString('shipment_carrier', ''), $number);
			$this->askCarriers($orderId, $number);
			KenedoPlatform::p()->sendSystemMessage(KText::_('CBX_SHIPMENT_ADDED', 'The shipment is added.'), 'notice');

			if (KRequest::getInt('notify', 0) === 1) {
				$result = ConfigboxCommerce2OrderMail::resend($orderId, ConfigboxCommerce2OrderMail::CUSTOMER_SHIPPED);
				if (!$result['ok']) {
					KenedoPlatform::p()->sendSystemMessage($result['message'], 'warning');
				}
			}
		}

		$this->backToOrder();
	}

	/**
	 * "Remove" on a shipment of an order. POST: shipment_id.
	 */
	function removeShipment() {

		$record = $this->getOrderForDocuments(true);

		if ($record) {
			Cbx::get(Shipments::class)->remove((int) $record->id, KRequest::getInt('shipment_id', 0));
			KenedoPlatform::p()->sendSystemMessage(KText::_('CBX_SHIPMENT_REMOVED', 'The shipment is removed.'), 'notice');
		}

		$this->backToOrder();
	}

	/**
	 * "Update now" on the shipments of an order: asks the carriers.
	 */
	function updateShipments() {

		$record = $this->getOrderForDocuments(true);

		if ($record) {
			$report = $this->askCarriers((int) $record->id);
			if ($report['problems'] > 0) {
				KenedoPlatform::p()->sendSystemMessage(KText::_('CBX_SHIPMENTS_NOT_UPDATED', 'A carrier gave no answer. Try it again in a moment.'), 'warning');
			}
			else {
				KenedoPlatform::p()->sendSystemMessage(KText::_('CBX_SHIPMENTS_UPDATED', 'The status is up to date.'), 'notice');
			}
		}

		$this->backToOrder();
	}

	/**
	 * @param int    $orderId
	 * @param string $number Only this tracking number, '' for all that have not arrived yet
	 * @return array{asked: int, changed: int, problems: int}
	 */
	protected function askCarriers($orderId, $number = '') {

		$due = array();
		foreach (Cbx::get(Shipments::class)->getOfOrder($orderId) as $shipment) {
			if ($shipment->accountId > 0 && !$shipment->status->isFinal() && ($number === '' || $shipment->trackingNumber === $number)) {
				$due[] = $shipment;
			}
		}

		return Cbx::get(ShipmentUpdates::class)->refresh($due);
	}

	/**
	 * "Generate the code again" on a line without a configuration code (configbox/adminConfigurationCode).
	 *
	 * @see ConfigboxConfigurationCodes::answerGenerateTask()
	 */
	function generateConfigurationCode() {
		ConfigboxConfigurationCodes::answerGenerateTask('order', KRequest::getInt('id'), KRequest::getInt('line_id'))->send();
	}

	/**
	 * "Send again" on an order's e-mails (ConfigboxCommerce2OrderMail::resend()): the mail as it would be written
	 * now, to whom it goes now - also when the store switched that mail off.
	 */
	function resendOrderMail() {

		$orderId = KRequest::getInt('id');

		if (KenedoPlatform::p()->isAdminArea() == false || Cbx::get(AccessCheck::class)->may('orders:manage') == false) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('You are not permitted to do this.'), 'error');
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

			// To the order, for somebody who may open orders; whoever only decides stays with what waits
			if ($orderId && Cbx::get(AccessCheck::class)->may('orders:view')) {
				$redirect = 'index.php?option=com_configbox&controller=salesorders&task=edit&id='.(int) $orderId;
			}
		}
		catch (Exception $e) {
			KenedoPlatform::p()->sendSystemMessage($e->getMessage(), 'error');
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

		if (KenedoPlatform::p()->isAdminArea() == false || Cbx::get(AccessCheck::class)->may('payments:manage') == false) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('You are not permitted to do this.'), 'error');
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
			KenedoPlatform::p()->sendSystemMessage(KText::_('ORDER_NOT_FOUND', 'There is no such order.'), 'error');
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&controller=salesorders', false));
			$this->redirect();
			return;
		}

		$copy = (KRequest::getKeyword('copy', '') === 'customer') ? 'customer' : 'store';

		Commerce2QuoteDocument::sendOrder((int) $record->id, $copy);
	}


	// =================================================================================================================
	// Invoice, refunds and credit notes (parts invoice, refund - ConfigboxCommerceInvoice, ConfigboxOrderRefund)
	// =================================================================================================================

	/**
	 * The order as this back-office user may see it (a regional sales manager: their partners' orders only), or null
	 * with a message - and whether they may change its invoice and refunds (the store's staff, not a manager).
	 *
	 * @param bool $change
	 * @return object|null The order record
	 */
	protected function getOrderForDocuments($change) {

		$orderId = KRequest::getInt('id');
		$record = $orderId ? $this->getDefaultModel()->getRecord($orderId) : null;

		if (!$record || KenedoPlatform::p()->isAdminArea() == false) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('ORDER_NOT_FOUND', 'There is no such order.'), 'error');
			return null;
		}

		if ($change && (Cbx::get(AccessCheck::class)->mayAnyOf(array('payments:manage', 'orders:manage')) == false || ConfigboxCommerce2ManagerScope::isRestricted())) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('You are not permitted to do this.'), 'error');
			return null;
		}

		return $record;
	}

	/**
	 * Refunds and withdrawals are ConfigBox's only where it runs the checkout: where the host shop does (Magento,
	 * ConfigboxComplianceRules::isOwnCheckout() false) its credit memo handles them, and these tasks refuse with
	 * ORDER_HOST_CHECKOUT_NO_REFUNDS.
	 *
	 * @return bool true (with a message) when the task must not run
	 */
	protected function refusesHostCheckout() {
		if (ConfigboxComplianceRules::isOwnCheckout()) {
			return false;
		}
		KenedoPlatform::p()->sendSystemMessage(KText::_('ORDER_HOST_CHECKOUT_NO_REFUNDS', 'Withdrawals and refunds of this order are handled in the shop system, with its credit memo.'), 'error');
		return true;
	}

	protected function backToOrder($orderId = 0) {
		$orderId = $orderId ? $orderId : KRequest::getInt('id');
		$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&controller=salesorders&task=edit&id='.(int) $orderId, false));
		$this->redirect();
	}

	/**
	 * Issue invoice: the order's invoice now, with the next number (ConfigboxCommerceInvoice::issue()).
	 */
	function issueInvoice() {

		$record = $this->getOrderForDocuments(true);

		if ($record) {
			try {
				$invoice = ConfigboxCommerceInvoice::issue((int) $record->id, ConfigboxBackOfficeAccounts::getCurrentUserId());
				KenedoPlatform::p()->sendSystemMessage(sprintf(KText::_('ORDER_INVOICE_ISSUED_MESSAGE', 'Invoice %s was issued.'), $invoice->invoice_number), 'notice');
			}
			catch (KenedoValidationException $e) {
				KenedoPlatform::p()->sendSystemMessage($e->getMessage(), 'error');
			}
		}

		$this->backToOrder();
	}

	/**
	 * The invoice PDF (or `document_format=html`).
	 */
	function downloadInvoice() {

		$record = $this->getOrderForDocuments(false);
		$invoice = $record ? ConfigboxCommerceInvoice::getForOrder((int) $record->id) : null;

		if (!$invoice) {
			if ($record) {
				KenedoPlatform::p()->sendSystemMessage(KText::_('ORDER_INVOICE_NONE', 'No invoice yet.'), 'error');
			}
			$this->backToOrder();
			return;
		}

		ConfigboxCommerceInvoice::sendPdf($invoice);
	}

	/**
	 * The e-invoice XML (XRechnung, Peppol - and the Factur-X XML by itself).
	 */
	function downloadInvoiceXml() {

		$record = $this->getOrderForDocuments(false);
		$invoice = $record ? ConfigboxCommerceInvoice::getForOrder((int) $record->id) : null;

		if (!$invoice) {
			$this->backToOrder();
			return;
		}

		ConfigboxCommerceInvoice::sendXml($invoice);
	}

	/**
	 * Mark as refunded: the ticked lines with their quantities, the date, a note and a reference.
	 */
	function markRefunded() {

		$record = $this->refusesHostCheckout() ? null : $this->getOrderForDocuments(true);

		if ($record) {

			$ticked = (array) KRequest::getVar('refund_line', array(), 'POST', 'array');
			$quantities = (array) KRequest::getVar('refund_quantity', array(), 'POST', 'array');
			$lines = array();
			foreach ($ticked as $lineId => $on) {
				if ($on) {
					$lines[(int) $lineId] = isset($quantities[$lineId]) ? (int) $quantities[$lineId] : 0;
				}
			}

			try {
				$refund = ConfigboxOrderRefund::markRefunded((int) $record->id, $lines, KRequest::getString('refunded_on', ''),
					KRequest::getString('note', ''), KRequest::getString('reference', ''), ConfigboxBackOfficeAccounts::getCurrentUserId());
				KenedoPlatform::p()->sendSystemMessage(sprintf(KText::_('ORDER_REFUND_MARKED_MESSAGE', 'The refund of %s was recorded. You can upload your credit note to it now.'),
					ConfigboxCurrencyHelper::getFormattedIn($refund->amount, $refund->currency)), 'notice');
				if (KRequest::getInt('notify', 0) === 1 && !ConfigboxOrderRefund::mailCustomer($refund)) {
					KenedoPlatform::p()->sendSystemMessage(KText::_('ORDER_REFUND_MAIL_FAILED', 'The customer couldn\'t be told by e-mail.'), 'warning');
				}
			}
			catch (KenedoValidationException $e) {
				KenedoPlatform::p()->sendSystemMessage($e->getMessage(), 'error');
			}
		}

		$this->backToOrder();
	}

	/**
	 * "Record a withdrawal by hand": a declaration the customer made by e-mail, post or phone (ConfigboxWithdrawal::recordByHand()).
	 * POST: received_on (Y-m-d), channel, statement, notify (1 = send the customer the confirmation).
	 */
	function recordWithdrawal() {

		$record = $this->refusesHostCheckout() ? null : $this->getOrderForDocuments(true);

		if ($record) {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT * FROM `#__cbx_order` WHERE `id` = :id", array('id' => (int) $record->id));
			$order = $db->loadObject();
			try {
				$row = ConfigboxWithdrawal::recordByHand($order, KRequest::getString('received_on', ''), KRequest::getString('channel', 'other'),
					KRequest::getString('statement', ''), KRequest::getInt('notify', 0) === 1, ConfigboxBackOfficeAccounts::getCurrentUserId());
				KenedoPlatform::p()->sendSystemMessage(KText::_('WITHDRAWAL_ADMIN_RECORDED', 'The withdrawal is recorded.'), 'notice');
				if (KRequest::getInt('notify', 0) === 1 && (int) $row->confirmation_sent !== 1) {
					KenedoPlatform::p()->sendSystemMessage(KText::_('WITHDRAWAL_ADMIN_NOT_CONFIRMED', 'No confirmation e-mail could be sent – please confirm the withdrawal to the customer yourself.'), 'warning');
				}
			}
			catch (KenedoValidationException $e) {
				KenedoPlatform::p()->sendSystemMessage($e->getMessage(), 'error');
			}
		}

		$this->backToOrder();
	}

	/**
	 * "Mark goods as received back" on an order's withdrawal (ConfigboxWithdrawal::markGoodsReceived()). POST: received_on.
	 */
	function markWithdrawalGoodsReceived() {

		$record = $this->refusesHostCheckout() ? null : $this->getOrderForDocuments(true);

		if ($record) {
			try {
				ConfigboxWithdrawal::markGoodsReceived((int) $record->id, KRequest::getString('received_on', ''), ConfigboxBackOfficeAccounts::getCurrentUserId());
				KenedoPlatform::p()->sendSystemMessage(KText::_('WITHDRAWAL_ADMIN_GOODS_MARKED', 'The goods are marked as received back.'), 'notice');
			}
			catch (KenedoValidationException $e) {
				KenedoPlatform::p()->sendSystemMessage($e->getMessage(), 'error');
			}
		}

		$this->backToOrder();
	}

	/**
	 * The refund named by `refund_id`, if it belongs to the order of the request.
	 *
	 * @param object $record
	 * @return object|null
	 */
	protected function getRefundOfOrder($record) {
		$refund = ConfigboxOrderRefund::get(KRequest::getInt('refund_id'));
		if (!$refund || (int) $refund->order_id !== (int) $record->id || $refund->order_type !== ConfigboxOrderRefund::TYPE_ORDER) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('REFUND_NOT_FOUND', 'There is no such refund.'), 'error');
			return null;
		}
		return $refund;
	}

	/**
	 * Remove refund (a mistake undone): the refund, its credit note and its tax reversal go.
	 */
	function removeRefund() {

		$record = $this->refusesHostCheckout() ? null : $this->getOrderForDocuments(true);
		$refund = $record ? $this->getRefundOfOrder($record) : null;

		if ($refund) {
			ConfigboxOrderRefund::remove((int) $refund->id);
			KenedoPlatform::p()->sendSystemMessage(KText::_('ORDER_REFUND_REMOVED_MESSAGE', 'The refund was removed.'), 'notice');
		}

		$this->backToOrder();
	}

	/**
	 * Upload (or replace) a refund's credit note - a PDF the store made itself.
	 */
	function uploadCreditNote() {

		$record = $this->refusesHostCheckout() ? null : $this->getOrderForDocuments(true);
		$refund = $record ? $this->getRefundOfOrder($record) : null;
		$stored = false;
		$message = '';

		if ($refund) {
			$file = KRequest::getFile('credit_note');
			try {
				if (empty($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
					throw new KenedoValidationException(KText::_('CREDIT_NOTE_NO_FILE', 'Choose the credit note PDF.'));
				}
				ConfigboxOrderRefund::storeCreditNote((int) $refund->id, $file['tmp_name'], (string) $file['name'], ConfigboxBackOfficeAccounts::getCurrentUserId());
				$stored = true;
				$message = KText::_('ORDER_CREDIT_NOTE_STORED_MESSAGE', 'The credit note was stored. The customer can download it on their order page.');
			}
			catch (KenedoValidationException $e) {
				$message = $e->getMessage();
			}
			catch (Exception $e) {
				KLog::logException($e);
				$message = KText::_('ORDER_CREDIT_NOTE_FAILED', 'The credit note couldn\'t be stored. The error log has the details.');
			}
		}

		// The upload with progress (configbox/adminOrders, output_mode=view_only) gets JSON: it loads the order again
		// when the file was stored and shows the message next to the drop zone when it was not
		if (strtolower((string) KRequest::getServer('HTTP_X_REQUESTED_WITH')) === 'xmlhttprequest') {
			ob_clean();
			header('Cache-Control: no-cache, must-revalidate');
			ConfigboxApiResponse::ok(array('stored' => $stored, 'message' => $message))->send();
			return;
		}

		if ($refund) {
			KenedoPlatform::p()->sendSystemMessage($message, $stored ? 'notice' : 'error');
		}
		$this->backToOrder();
	}

	/**
	 * Remove a refund's credit note.
	 */
	function removeCreditNote() {

		$record = $this->refusesHostCheckout() ? null : $this->getOrderForDocuments(true);
		$refund = $record ? $this->getRefundOfOrder($record) : null;

		if ($refund && ConfigboxOrderRefund::removeCreditNote((int) $refund->id)) {
			KenedoPlatform::p()->sendSystemMessage(KText::_('ORDER_CREDIT_NOTE_REMOVED_MESSAGE', 'The credit note was removed.'), 'notice');
		}

		$this->backToOrder();
	}

	/**
	 * A refund's credit note.
	 */
	function downloadCreditNote() {

		$record = $this->getOrderForDocuments(false);
		$refund = $record ? $this->getRefundOfOrder($record) : null;

		if (!$refund || !ConfigboxOrderRefund::sendCreditNote($refund)) {
			$this->backToOrder();
		}
	}

}
