<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Commerce orders that want somebody: orders not confirmed yet (today) and orders not paid yet (this week).
 *
 * For whoever may do something about them: orders to confirm need orders:manage, orders to be paid payments:manage. A
 * regional sales manager gets their own sales partners' orders (the figures read through ConfigboxCommerce2ManagerScope). Orders placed by AI
 * agents that the store holds are approvals (kind approvals), not here.
 */
class ConfigboxDashboardQueueKindOrders extends ConfigboxDashboardQueueKind {

	public function getOrdering() {
		return 20;
	}

	public function getItems() {

		// Where the host shop owns the checkout (Magento) every ConfigBox order mirrors one of the host's, and the host
		// confirms and collects it: nothing waits for anybody here.
		if (!ConfigboxCommerce2Settings::isEnabled() || ConfigboxCommerce2Settings::hostOwnsCheckout()) {
			return array();
		}

		$access = \Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Access\AccessCheck::class);
		$mayConfirm = $access->may('orders:manage');
		$mayCollect = $access->may('payments:manage');

		if (!$mayConfirm && !$mayCollect) {
			return array();
		}

		$tiles = array();
		foreach (ConfigboxCommerce2Dashboard::getPanelOnce()->orderTiles as $tile) {
			$tiles[$tile->key] = $tile;
		}

		$items = array();

		if ($mayConfirm && isset($tiles['pending']) && $tiles['pending']->number > 0) {
			$tile = $tiles['pending'];
			$item = $this->newItem('pending');
			$item->tab = self::TAB_SALES;
			$item->urgency = self::URGENCY_TODAY;
			$item->tone = 'critical';
			$item->label = KText::_('Orders');
			$item->title = ($tile->number === 1)
				? KText::_('DASHBOARD_QUEUE_ORDERS_PENDING_ONE', '1 order is not confirmed yet')
				: sprintf(KText::_('DASHBOARD_QUEUE_ORDERS_PENDING', '%d orders are not confirmed yet'), $tile->number);
			$item->subtitle = self::formatMoney($tile->value);
			$item->count = $tile->number;
			$item->actionLabel = KText::_('DASHBOARD_QUEUE_ACTION_CONFIRM', 'Confirm');
			$item->actionUrl = $tile->url;
			$item->actionPrimary = true;
			$items[] = $item;
		}

		if ($mayCollect && isset($tiles['unpaid']) && $tiles['unpaid']->number > 0) {
			$tile = $tiles['unpaid'];
			$item = $this->newItem('unpaid');
			$item->tab = self::TAB_SALES;
			$item->urgency = self::URGENCY_WEEK;
			$item->tone = 'warning';
			$item->label = KText::_('DASHBOARD_QUEUE_LABEL_PAYMENTS', 'Payments');
			$item->title = sprintf(KText::_('DASHBOARD_QUEUE_UNPAID', '%s is not paid yet'), self::formatMoney($tile->value));
			$item->subtitle = ($tile->number === 1)
				? KText::_('DASHBOARD_QUEUE_ONE_ORDER', '1 order')
				: sprintf(KText::_('DASHBOARD_QUEUE_N_ORDERS', '%d orders'), $tile->number);
			$item->count = $tile->number;
			$item->actionLabel = KText::_('DASHBOARD_QUEUE_ACTION_SEE', 'See them');
			$item->actionUrl = $tile->url;
			$items[] = $item;
		}

		return $items;
	}

}
