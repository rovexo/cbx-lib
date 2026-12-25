<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxControllerCommerce2Order — the storefront order area (distinct from the admin `salesorders`
 * controller). A party views the orders it raised or that were raised for it, and opens an order detail —
 * which doubles as the checkout confirmation / thank-you page.
 *
 * Every order id from the request is loaded ownership-scoped (getOrderForParty), so a party can never view
 * another party's order. Orders are terminal (no accept/convert here — that lives on the quote side).
 *
 * @see ConfigboxControllerCommerce2Quotes (the mirror for quotes)
 */
class ConfigboxControllerCommerce2Order extends KenedoController {

	/**
	 * @return ConfigboxModelSalesOrder
	 */
	protected function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelSalesOrder');
	}

	/**
	 * @return ConfigboxViewCommerce2Order
	 */
	protected function getDefaultView() {
		return KenedoView::getView('ConfigboxViewCommerce2Order');
	}

	protected function getDefaultViewList() {
		return NULL;
	}

	protected function getDefaultViewForm() {
		return NULL;
	}

	function display() {
		if ($this->guard() === false) { return; }
		$this->getDefaultView()->display();
	}

	/**
	 * Order detail / confirmation.
	 */
	function showOrder() {
		if ($this->guard() === false) { return; }
		$this->getDefaultView()->display();
	}

	/**
	 * The order confirmation as a PDF, rendered from the frozen rows.
	 */
	function downloadPdf() {

		$partyId = $this->guard();
		if ($partyId === false) { return; }

		$orderId = KRequest::getInt('order_id');

		if (!KenedoModel::getModel('ConfigboxModelSalesOrder')->getOrderForParty($orderId, $partyId)) {
			$this->setRedirect(ConfigboxCommerce2Partner::isCurrentUserInArea()
				? KLink::getRoute(ConfigboxCommerce2Partner::getAreaLink('orders'), false)
				: KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink('orders'), false));
			$this->redirect();
			return;
		}

		Commerce2QuoteDocument::sendOrder($orderId);
	}

	/**
	 * The order of the request if the signed-in party may see it, else back to their order list (null).
	 *
	 * @return object|null
	 */
	protected function getOwnOrder() {

		$partyId = $this->guard();
		if ($partyId === false) {
			return null;
		}

		$orderId = KRequest::getInt('order_id');
		$order = KenedoModel::getModel('ConfigboxModelSalesOrder')->getOrderForParty($orderId, $partyId);

		if (!$order) {
			$this->setRedirect(ConfigboxCommerce2Partner::isCurrentUserInArea()
				? KLink::getRoute(ConfigboxCommerce2Partner::getAreaLink('orders'), false)
				: KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink('orders'), false));
			$this->redirect();
			return null;
		}

		return $order;
	}

	protected function backToOwnOrder($orderId) {
		// Just sent: the page opens on the card's confirmation, with "Back to the order" (view commerce2order, $withdrawalJustSent)
		$url = KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('order', (int) $orderId), false);
		if ($sent) {
			$url .= ((strpos($url, '?') === false) ? '?' : '&').'withdrawal_sent=1#commerce2-withdrawal';
		}
		$this->setRedirect($url);
		$this->redirect();
	}

	/**
	 * The order's invoice PDF (ConfigboxCommerceInvoice) - the customer's own orders only.
	 */
	function downloadInvoice() {
		$order = $this->getOwnOrder();
		if (!$order) {
			return;
		}
		$invoice = ConfigboxCommerceInvoice::getForOrder((int) KRequest::getInt('order_id'));
		if (!$invoice) {
			$this->backToOwnOrder(KRequest::getInt('order_id'));
			return;
		}
		ConfigboxCommerceInvoice::sendPdf($invoice);
	}

	/**
	 * The order's e-invoice XML, when the store offers it to customers (setting "Customers can download the e-invoice").
	 */
	function downloadInvoiceXml() {
		$order = $this->getOwnOrder();
		if (!$order) {
			return;
		}
		$invoice = ConfigboxCommerceInvoice::getForOrder((int) KRequest::getInt('order_id'));
		$format = $invoice ? (!empty($invoice->einvoice_format) ? ConfigboxEInvoice::getFormat((string) $invoice->einvoice_format) : ConfigboxEInvoice::getActiveFormat()) : null;
		if (!$invoice || !ConfigboxEInvoice::offersCustomerDownload($format)) {
			$this->backToOwnOrder(KRequest::getInt('order_id'));
			return;
		}
		ConfigboxCommerceInvoice::sendXml($invoice);
	}

	/**
	 * A refund's credit note (refund_id) - of the customer's own order only.
	 */
	function downloadCreditNote() {
		$order = $this->getOwnOrder();
		if (!$order) {
			return;
		}
		$orderId = (int) KRequest::getInt('order_id');
		$refund = ConfigboxOrderRefund::get(KRequest::getInt('refund_id'));
		if (!$refund || (int) $refund->order_id !== $orderId || $refund->order_type !== ConfigboxOrderRefund::TYPE_ORDER || !ConfigboxOrderRefund::sendCreditNote($refund)) {
			$this->backToOwnOrder($orderId);
		}
	}

	/**
	 * Withdrawing changes the order: the form's token is checked (the task's name does not say it changes something).
	 *
	 * @return string[]
	 */
	protected function getTaskGuards() {
		return array('withdraw' => self::GUARD_FORM);
	}

	/**
	 * The consumer withdraws from the contract (EU Directive 2023/2673): the confirmation step's form posts here (part
	 * 'withdrawal' of the order page). ConfigboxWithdrawal::declareWithdrawal() checks that it may be withdrawn now,
	 * records it and sends the confirmation and the store's notice. Back to the order page either way, with what
	 * happened.
	 */
	function withdraw() {

		$partyId = $this->guard();
		if ($partyId === false) { return; }

		$orderId = KRequest::getInt('order_id');
		$order = KenedoModel::getModel('ConfigboxModelSalesOrder')->getOrderForParty($orderId, $partyId);

		if (!$order) {
			$this->setRedirect(KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink('orders'), false));
			$this->redirect();
			return;
		}

		$sent = false;
		try {
			ConfigboxWithdrawal::declareWithdrawal($order, (int) $partyId, KRequest::getString('withdrawal_statement', ''));
			$sent = true;
			KenedoPlatform::p()->sendSystemMessage(KText::_('WITHDRAWAL_DONE_MESSAGE', 'Your withdrawal has been received. We have sent you a confirmation by e-mail.'), 'notice');
		}
		catch (KenedoValidationException $e) {
			KenedoPlatform::p()->sendSystemMessage($e->getMessage(), 'error');
		}
		catch (Exception $e) {
			KLog::log('The withdrawal from order '.(int) $orderId.' failed: '.$e->getMessage(), 'error');
			KenedoPlatform::p()->sendSystemMessage(KText::_('WITHDRAWAL_FAILED', 'Your withdrawal could not be recorded just now. Please try again, or contact us.'), 'error');
		}

		// Just sent: the page opens on the card's confirmation, with "Back to the order" (view commerce2order, $withdrawalJustSent)
		$url = KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('order', (int) $orderId), false);
		if ($sent) {
			$url .= ((strpos($url, '?') === false) ? '?' : '&').'withdrawal_sent=1#commerce2-withdrawal';
		}
		$this->setRedirect($url);
		$this->redirect();
	}

	/**
	 * Shared gate: mode on + logged in. Returns the current party id, or false after redirecting to the cart.
	 *
	 * @return int|false
	 */
	protected function guard() {

		// Signed out meanwhile: the sign-in, and the order after it
		if (ConfigboxCommerce2Settings::isEnabled() && KenedoPlatform::p()->isLoggedIn() == false) {
			$this->setRedirect(ConfigboxCommerce2Partner::getLoginUrl(ConfigboxCommerce2CustomerArea::getAreaLink('orders', KRequest::getInt('order_id') ? array('order_id' => KRequest::getInt('order_id')) : array())));
			$this->redirect();
			return false;
		}

		if (ConfigboxCommerce2Settings::isEnabled() == false) {
			$this->setRedirect(KLink::getRoute('index.php?option=com_configbox&view=cart', false));
			$this->redirect();
			return false;
		}

		return (int) ConfigboxCommerce2Party::getCurrentPartyId();
	}

}
