<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Quotes the store sent that wait for the customer's answer (this week) - worth a call before they run out.
 *
 * For whoever works on quotes (quotes:manage), narrowed for a regional sales manager. Quotes waiting for the store's prices are approvals (kind approvals), not here.
 */
class ConfigboxDashboardQueueKindQuotes extends ConfigboxDashboardQueueKind {

	public function getOrdering() {
		return 30;
	}

	public function getItems() {

		if (!ConfigboxCommerce2Settings::isEnabled() || !\Rovexo\CbxCore\Cbx::get(\Rovexo\CbxCore\Access\AccessCheck::class)->may('quotes:manage')) {
			return array();
		}

		foreach (ConfigboxCommerce2Dashboard::getPanelOnce()->quoteTiles as $tile) {

			if ($tile->key !== 'sent' || $tile->number === 0) {
				continue;
			}

			$item = $this->newItem('sent');
			$item->tab = self::TAB_SALES;
			$item->urgency = self::URGENCY_WEEK;
			$item->tone = 'warning';
			$item->label = KText::_('DASHBOARD_QUEUE_LABEL_QUOTES', 'Quotes');
			// Where the host shop owns the checkout the customer takes a quote into the host's cart; nobody accepts it here
			$item->title = ConfigboxCommerce2Settings::hostOwnsCheckout()
				? sprintf(KText::_('DASHBOARD_QUEUE_QUOTES_OPEN', '%s in quotes the customers have not ordered yet'), self::formatMoney($tile->value))
				: sprintf(KText::_('DASHBOARD_QUEUE_QUOTES_SENT', '%s waits for the customer to accept'), self::formatMoney($tile->value));
			$item->subtitle = ($tile->note !== '') ? $tile->note : (($tile->number === 1)
				? KText::_('DASHBOARD_QUEUE_ONE_QUOTE', '1 quote, sent and not answered yet')
				: sprintf(KText::_('DASHBOARD_QUEUE_N_QUOTES', '%d quotes, sent and not answered yet'), $tile->number));
			$item->count = $tile->number;
			$item->actionLabel = KText::_('DASHBOARD_QUEUE_ACTION_SEE', 'See them');
			$item->actionUrl = $tile->url;

			return array($item);
		}

		return array();
	}

}
