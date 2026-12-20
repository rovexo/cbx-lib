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
