<?php

namespace Rovexo\CbxCore\Sales\Views;

use ConfigboxAgentAccess;
use ConfigboxCommerce2SettingsFields;
use KRequest;
use Rovexo\CbxCore\Access\AccessCheck;
use Rovexo\CbxCore\Access\NamedPeople;
use Rovexo\CbxCore\Access\TaskPermissionGate;
use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Delivery\DeliverySettings;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\DispatchFeatures;
use Rovexo\CbxCore\Sales\Shipping\Dispatch\OrderShippingList;
use Rovexo\CbxCore\Sales\Models\SalesOrderModel as ConfigboxModelSalesOrder;
use Rovexo\CbxCore\Sales\Views\SalesOrdersView as ConfigboxViewSalesOrders;

#[LegacyName('ConfigboxViewSalesOrders')]
class SalesOrdersView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'salesorders';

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
	/** @var string '' for somebody who may not open the settings, as with the list of all orders */
	public $urlAgentSettings = '';

	/** @var bool Whether whoever looks at the waiting agent orders decides them */
	public $mayDecideAgentOrders = false;

	/** @var bool Whether the quotes the waiting agent orders stand on can be opened */
	public $mayOpenQuotes = false;

	/** @return bool whether the request asks for the agent orders that wait instead of the orders */
	public static function showsAgentOrders() {
		return (KRequest::getKeyword('show', '') === 'agentorders');
	}

	/**
	 * Whoever only decides agent orders sees those, whatever the address asks for.
	 */
	protected function mayShowWholeList() {
		return Cbx::get(TaskPermissionGate::class)->mayOpen($this->controllerName);
	}

	function prepareTemplateVarsList() {

		parent::prepareTemplateVarsList();

		$this->properties = $this->withoutColumnsOfSwitchedOffFeatures($this->properties);
		if (Cbx::get(DispatchFeatures::class)->isForCurrentUser()) {
			Cbx::get(OrderShippingList::class)->prepare((array) $this->records);
		}

		$showsWholeList = $this->mayShowWholeList();

		if ($showsWholeList && ($this->foreignKeyField || KRequest::getKeyword('foreignKeyField'))) {
			return;
		}

		$this->onlyAgentOrders = !$showsWholeList || self::showsAgentOrders();
		$this->onlyProvisionalOrders = $showsWholeList && self::showsAwaitingPayment();
		$this->provisionalOrders = $showsWholeList ? $this->getDefaultModel()->getProvisionalOrders() : array();
		$this->urlProvisionalOrders = KLink::getRoute('index.php?option=com_configbox&controller=salesorders&show=awaitingpayment', false);
		$this->urlAgentOrders = KLink::getRoute(ConfigboxAgentAccess::getOrderQueueLink(), false);
		// Whoever decides agent orders need not have the screens around them
		$access = Cbx::get(AccessCheck::class);
		$this->mayDecideAgentOrders = Cbx::get(NamedPeople::class)->mayDecideAgentOrders();
		// Empty for a regional sales manager: approving an agent's order is the store's.
		$this->agentOrders = ($showsWholeList || $this->mayDecideAgentOrders) ? ConfigboxAgentAccess::getPendingStoreApprovals() : array();
		$this->mayOpenQuotes = $access->may('quotes:view');
		$this->urlOrders = $showsWholeList ? KLink::getRoute('index.php?option=com_configbox&controller=salesorders', false) : '';
		$this->urlDecideAgentOrder = KLink::getRoute('index.php?option=com_configbox&controller=salesorders&task=decideAgentOrder', false);
		$this->urlAgentSettings = $access->may('settings:view') ? ConfigboxCommerce2SettingsFields::getSettingsLink('agent_start') : '';
	}

	/**
	 * The list's columns without those of a feature the store has switched off: the Delivery column is shown while
	 * the store ships with CBX (with the state) or offers delivery methods in the checkout. The field stays a field of the list row (the model's
	 * `positionList`), so the API's list and its schema are the same on every store.
	 *
	 * @param \KenedoProperty[] $properties The columns, by position
	 * @return \KenedoProperty[]
	 */
	protected function withoutColumnsOfSwitchedOffFeatures(array $properties) {

		// Where the store ships with CBX, one column says both: the state and the method
		$hidden = array(
			'shipping_state' => !Cbx::get(DispatchFeatures::class)->isForCurrentUser(),
			'delivery_key' => !Cbx::get(DeliverySettings::class)->isEnabled(),
		);

		return array_filter($properties, function($property) use ($hidden) {
			return empty($hidden[$property->propertyName]);
		});

	}

}
