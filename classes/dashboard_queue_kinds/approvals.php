<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The store's approvals that wait for the signed-in user - one row per kind of approval (account requests, quotes
 * waiting for prices, orders placed by AI agents ...), the people behind it in the row's detail.
 *
 * Who sees what is ConfigboxApprovals::getPending(): only the kinds the user may decide (the approver lists of
 * ConfigboxApprovalRecipients and the approvals permission; quotes waiting for prices: who prices them,
 * ConfigboxQuotePricing), narrowed for a regional sales manager. Approvals decided inside a customer's company are
 * not the store's and stay out.
 */
class ConfigboxDashboardQueueKindApprovals extends ConfigboxDashboardQueueKind {

	/** The kinds of approval that belong on the Sales tab; every other one is about accounts. */
	const SALES_TYPES = array(ConfigboxApprovals::TYPE_PRICE_RELEASE, ConfigboxApprovals::TYPE_AGENT_ORDER);

	public function getOrdering() {
		return 10;
	}

	public function getItems() {

		$byType = array();

		foreach (ConfigboxApprovals::getPending() as $approval) {
			$definition = ConfigboxApprovals::getType($approval->type);
			if (!$definition || $definition['scope'] !== ConfigboxApprovals::SCOPE_STORE) {
				continue;
			}
			$byType[$approval->type][] = $approval;
		}

		$items = array();

		foreach ($byType as $type => $approvals) {

			$definition = ConfigboxApprovals::getType($type);
			$isSales = in_array($type, self::SALES_TYPES, true);

			// The oldest first: it decides how long the row has been waiting.
			usort($approvals, function($a, $b) { return strcmp((string) $a->requestedAt, (string) $b->requestedAt); });

			$item = $this->newItem($type);
			$item->tab = $isSales ? self::TAB_SALES : self::TAB_ACCOUNTS;
			$item->urgency = self::URGENCY_TODAY;
			$item->tone = 'critical';
			$item->label = KText::_('DASHBOARD_QUEUE_LABEL_APPROVALS', 'To decide');
			$item->meta = self::getAge($approvals[0]->requestedAt);
			$item->title = $definition['labelPlural'];
			$item->subtitle = self::getNames($approvals);
			$item->count = count($approvals);
			$item->actionLabel = ($type === ConfigboxApprovals::TYPE_PRICE_RELEASE) ? KText::_('DASHBOARD_QUEUE_ACTION_PRICE', 'Release prices') : KText::_('COMMERCE2_DASH_REQUESTS_DECIDE', 'Decide');
			$item->actionUrl = $this->getListUrl($type, $approvals);
			$item->actionPrimary = true;
			$item->detailPart = 'queue_list';
			$item->detail = $this->getDetailRows($approvals);
			$items[] = $item;
		}

		return $items;
	}

	/**
	 * "Jonas Weidner, Sofia Marchetti and 3 more"
	 *
	 * @param object[] $approvals
	 * @return string
	 */
	protected static function getNames(array $approvals) {

		$names = array();
		foreach (array_slice($approvals, 0, 2) as $approval) {
			// A quote's title is its number; the customer behind it says more.
			$isQuote = in_array($approval->type, self::SALES_TYPES, true);
			$names[] = trim(($isQuote && $approval->subtitle !== '') ? $approval->subtitle : $approval->title);
		}

		$names = array_filter($names, 'strlen');
		$text = implode(', ', $names);

		if (count($approvals) > 2) {
			$text = sprintf(KText::_('DASHBOARD_QUEUE_AND_MORE', '%1$s and %2$d more'), $text, count($approvals) - 2);
		}

		return $text;
	}

	/**
	 * Where the approvals of the kind are decided: the quotes list for several quotes waiting for prices, else the first
	 * one's place (the account requests of one kind share their list).
	 *
	 * @param string $type
	 * @param object[] $approvals
	 * @return string
	 */
	protected function getListUrl($type, array $approvals) {

		if ($type === ConfigboxApprovals::TYPE_PRICE_RELEASE && count($approvals) > 1) {
			return ConfigboxCommerce2Dashboard::getQuotesLink(array('status' => 'requested'));
		}

		foreach ($approvals as $approval) {
			if ((string) $approval->backOfficeLink !== '') {
				return KLink::getRoute($approval->backOfficeLink, false);
			}
		}

		return '';
	}

	/**
	 * @param object[] $approvals
	 * @return object[] The part queue_list's rows: title, subtitle, meta, url, linkLabel
	 */
	protected function getDetailRows(array $approvals) {

		$rows = array();

		foreach (array_slice($approvals, 0, 5) as $approval) {
			$rows[] = (object) array(
				'title'     => (string) $approval->title,
				'subtitle'  => trim((string) $approval->subtitle.(($approval->amount !== '') ? ' · '.$approval->amount : '')),
				'meta'      => self::getAge($approval->requestedAt),
				'url'       => $approval->backOfficeLink ? KLink::getRoute($approval->backOfficeLink, false) : '',
				'linkLabel' => KText::_('COMMERCE2_DASH_REQUESTS_DECIDE', 'Decide'),
			);
		}

		if (count($approvals) > 5) {
			$rows[] = (object) array('title' => sprintf(KText::_('COMMERCE2_DASH_REQUESTS_MORE', 'and %s more'), count($approvals) - 5), 'subtitle' => '', 'meta' => '', 'url' => '', 'linkLabel' => '');
		}

		return $rows;
	}

}
