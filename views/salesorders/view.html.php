<?php
defined('CB_VALID_ENTRY') or die();

class ConfigboxViewSalesOrders extends KenedoView {

	public $usesAdminFrame = true;

	public $component = 'com_configbox';
	public $controllerName = 'salesorders';

	/**
	 * @return ConfigboxModelSalesOrder
	 */
	function getDefaultModel() {
		return KenedoModel::getModel('ConfigboxModelSalesOrder');
	}

	function getPageTitle() {
		if (self::showsAwaitingPayment()) {
			return KText::_('ORDERS_AWAITING_PAYMENT_TITLE', 'Online payments not gone through');
		}
		return self::showsAgentOrders() ? KText::_('AGENT_ORDERS_TITLE', 'Agent orders waiting for approval') : KText::_('COMMERCE2_TITLE_ORDERS');
	}

	/**
	 * @var object[] Orders that wait for their online payment (ConfigboxModelSalesOrder::getProvisionalOrders()):
	 *               not orders yet, shown apart from the list. Filled on the list page for the notice, and for
	 *               show=awaitingpayment.
	 */
	public $provisionalOrders = array();

	/** @var bool The orders that wait for their online payment alone, without the list of orders */
	public $onlyProvisionalOrders = false;

	public $urlProvisionalOrders = '';

	/** @return bool whether the request asks for the orders that wait for their online payment */
	public static function showsAwaitingPayment() {
		return (KRequest::getKeyword('show', '') === 'awaitingpayment');
	}

	/** @var object[] Orders AI agents placed that wait for the store's approval (parked quotes) */
	public $agentOrders = array();

	/** @var bool The queue alone, without the list of orders */
	public $onlyAgentOrders = false;
	public $urlAgentOrders = '';
	public $urlOrders = '';
	public $urlDecideAgentOrder = '';
	public $urlAgentSettings = '';

	/** @return bool whether the request asks for the agent orders that wait instead of the orders */
	public static function showsAgentOrders() {
		return (KRequest::getKeyword('show', '') === 'agentorders');
	}

	function prepareTemplateVarsList() {

		parent::prepareTemplateVarsList();

		if ($this->foreignKeyField || KRequest::getKeyword('foreignKeyField')) {
			return;
		}

		$this->onlyAgentOrders = self::showsAgentOrders();
		$this->onlyProvisionalOrders = self::showsAwaitingPayment();
		$this->provisionalOrders = $this->getDefaultModel()->getProvisionalOrders();
		$this->urlProvisionalOrders = KLink::getRoute('index.php?option=com_configbox&controller=salesorders&show=awaitingpayment', false);
		// Empty for a regional sales manager: approving an agent's order is the store's.
		$this->agentOrders = ConfigboxAgentAccess::getPendingStoreApprovals();

		$this->urlAgentOrders = KLink::getRoute(ConfigboxAgentAccess::getOrderQueueLink(), false);
		$this->urlOrders = KLink::getRoute('index.php?option=com_configbox&controller=salesorders', false);
		$this->urlDecideAgentOrder = KLink::getRoute('index.php?option=com_configbox&controller=salesorders&task=decideAgentOrder', false);
		$this->urlAgentSettings = ConfigboxCommerce2SettingsFields::getSettingsLink('agent_start');
	}

}
