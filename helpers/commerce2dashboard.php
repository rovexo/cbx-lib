<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxCommerce2Dashboard — the figures of the dashboard's Commerce panel: Commerce quotes and
 * orders by status, the latest of them, and their trend over three ranges (30 days by day, 12 weeks,
 * 12 months), each compared with the period before.
 *
 * WHO SEES WHAT. getPanel() reads through ConfigboxCommerce2ManagerScope: a regional sales manager
 * gets their own sales partners' quotes and orders and nothing else (they see the panel on their home,
 * managerhome, because the dashboard sends them there). mayShow() is the one gate: Commerce switched
 * on, and the user may open the quotes and the orders lists (ConfigboxBackOfficePermissions - today
 * everybody with a back-office login; the proposed `sales.view` capability will narrow it there).
 *
 * MONEY. One figure per document: its net total where the store shows net prices (its default customer
 * group is in B2B mode), else its gross total. Only documents in the base currency are summed; a
 * cancelled order counts in its status tile but in no trend.
 *
 * TIME. Documents store `created_at` in the normalized zone (UTC, KenedoTimeHelper). Days, weeks and
 * months are the STORE's: ConfigboxTimeZoneHelper::getStoreZoneName() where that helper exists, else
 * the platform site's zone. PHP works out the zone's offset for each stretch between two clock changes
 * (DST) and hands SQL a CASE that turns a stored time into its store date; SQL groups by that date
 * over the indexed `created_at`, and weeks and months are added up from the days. So no MySQL time
 * zone tables are needed.
 *
 * @see docs/technical/com_configbox_commerce_dashboard.md
 */
class ConfigboxCommerce2Dashboard {

	/** The trend ranges, in the order the switch offers them. */
	const RANGES = array('days', 'weeks', 'months');

	/**
	 * Whether the current back-office user gets the Commerce panel at all.
	 * @return bool
	 */
	public static function mayShow() {

		if (ConfigboxCommerce2Settings::isEnabled() == false) {
			return false;
		}

		return ConfigboxBackOfficePermissions::mayOpenController('quotes') && ConfigboxBackOfficePermissions::mayOpenController('salesorders');
	}

	/**
	 * The zone days are counted in: the store's (Settings > Time zones, else the website's - see
	 * ConfigboxTimeZoneHelper::getStoreZoneName(), which reads the site's zone through the platform layer).
	 * @return string
	 */
	public static function getStoreZoneName() {

		$zone = (string) ConfigboxTimeZoneHelper::getStoreZoneName();

		try {
			new DateTimeZone($zone);
		}
		catch (Exception $e) {
			$zone = 'UTC';
		}

		return $zone;
	}

	/**
	 * @return bool True where the store shows net prices (its default customer group is in B2B mode)
	 */
	public static function showsNetPrices() {

		$groupId = ConfigboxCommerce2Company::getStoreDefaultGroupId();

		if (!$groupId) {
			return true;
		}

		$group = ConfigboxUserHelper::getGroupData($groupId);

		return !empty($group->b2b_mode);
	}

	/** @var object|null getPanelOnce()'s panel */
	protected static $panelOnce = null;

	/**
	 * getPanel(), worked out once per request - the dashboard's queue, its figures and the Commerce panel read the same.
	 *
	 * @return object
	 */
	public static function getPanelOnce() {

		if (self::$panelOnce === null) {
			self::$panelOnce = self::getPanel();
		}

		return self::$panelOnce;
	}

	/**
	 * Everything the panel shows, for the current user.
	 *
	 * @return object
	 */
	public static function getPanel() {

		// Quotes past their validity say so in the lists, counts and filters.
		if (ConfigboxUpdateHelper::tableExists('#__cbx_quote')) {
			Commerce2QuoteService::markExpiredQuotes();
		}

		$isRestricted = ConfigboxCommerce2ManagerScope::isRestricted();
		$started = microtime(true);

		$panel = new stdClass();
		$panel->isRestricted = $isRestricted;
		$panel->showsNet = self::showsNetPrices();
		$panel->currency = (string) ConfigboxCurrencyHelper::getBaseCurrency()->code;
		$panel->currencySymbol = (string) ConfigboxCurrencyHelper::getBaseCurrency()->symbol;
		$panel->zone = self::getStoreZoneName();
		$panel->quoteTiles = self::getQuoteTiles($panel);
		$panel->orderTiles = self::getOrderTiles($panel);
		$panel->recent = self::getRecent(6);
		$panel->trends = self::getTrends($panel);
		$panel->showSplit = ($isRestricted == false) && (ConfigboxCommerce2Partner::isEnabled() || self::hasPartnerDocuments());
		$panel->milliseconds = (int) round((microtime(true) - $started) * 1000);

		return $panel;
	}

	/**
	 * @return string The column a document's value is read from
	 */
	protected static function valueColumn($showsNet) {
		return $showsNet ? 'total_net' : 'total_gross';
	}

	/**
	 * @return bool Whether any quote or order came through a sales partner
	 */
	protected static function hasPartnerDocuments() {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT EXISTS(SELECT 1 FROM `#__cbx_order` WHERE `sales_partner_id` IS NOT NULL AND ".ConfigboxCommerce2Provisional::sqlVisible().") OR EXISTS(SELECT 1 FROM `#__cbx_quote` WHERE `sales_partner_id` IS NOT NULL)");
		return (bool) $db->loadResult();
	}

	/**
	 * The quotes by status, as the quotes list counts them: count, value and the link to the list
	 * filtered to that status.
	 *
	 * @param object $panel
	 * @return object[]
	 */
	protected static function getQuoteTiles($panel) {

		$db = KenedoPlatform::getDb();
		$column = self::valueColumn($panel->showsNet);

		$db->setPreparedQuery("SELECT d.`status`, COUNT(*) AS `number`, COALESCE(SUM(IF(d.`currency` = :currency, d.`".$column."`, 0)), 0) AS `value`,
				SUM(d.`status` IN ('draft', 'sent') AND d.`valid_until` IS NOT NULL AND d.`valid_until` < :today) AS `overdue`
			FROM `#__cbx_quote` AS d
			WHERE ".ConfigboxCommerce2ManagerScope::getPartnerCondition('d.`sales_partner_id`')."
			GROUP BY d.`status`",
			array('currency' => $panel->currency, 'today' => Commerce2QuoteService::storeToday()));
		$rows = $db->loadAssocList('status');

		$labels = ConfigboxCommerceEnums::quoteStatus();

		// WHAT "DRAFT" IS: a quote with automatic pricing that a customer, a sales partner or an AI
		// assistant made from a cart in the shop (Commerce2QuoteService::createFromCart() - Commerce2FreezeService
		// gives it status draft). It carries the prices the shop calculated and a validity, and nobody at
		// the store sends it: the customer can order it as it is (getAcceptBlocker() lets a draft
		// through), and a sales partner can still add lines to theirs. The status name says "not
		// finished", which is not what it is to the store - so the tile says what it is, and the quotes
		// list keeps the status name, which the tile's hint names.
		$labels['draft'] = KText::_('DASHBOARD_C2_QUOTE_DRAFT_LABEL', 'Made in the shop');
		$hints = array(
			'draft' => KText::_('DASHBOARD_C2_QUOTE_DRAFT_HINT', 'Quotes that customers, sales partners or AI assistants put together themselves in the shop, with the prices the shop calculated. Nobody at the store has to send them - the customer can order one as it is until it runs out. In the quotes list they are marked Draft.'),
		);

		$notes = array(
			'requested' => KText::_('DASHBOARD_C2_QUOTE_NOTE_REQUESTED', 'Prices to release'),
			'draft'     => KText::_('DASHBOARD_C2_QUOTE_NOTE_DRAFT', 'Priced automatically, not ordered yet'),
			'accepted'  => KText::_('DASHBOARD_C2_QUOTE_NOTE_ACCEPTED', 'Not an order yet'),
			'converted' => KText::_('DASHBOARD_C2_QUOTE_NOTE_CONVERTED', 'Conversions'),
		);

		$tiles = array();
		foreach (array('requested', 'draft', 'sent', 'accepted', 'declined', 'expired', 'converted') as $status) {
			$row = isset($rows[$status]) ? $rows[$status] : array('number' => 0, 'value' => 0, 'overdue' => 0);
			$tile = new stdClass();
			$tile->key = $status;
			$tile->label = isset($labels[$status]) ? $labels[$status] : $status;
			$tile->number = (int) $row['number'];
			$tile->value = (float) $row['value'];
			$tile->note = isset($notes[$status]) ? $notes[$status] : '';
			$tile->hint = isset($hints[$status]) ? $hints[$status] : '';
			$tile->attention = ($status === 'requested' && $tile->number > 0);
			$tile->url = self::getQuotesLink(array('status' => $status));
			// Quotes past their date are marked expired before the panel counts (getPanel() runs
			// Commerce2QuoteService::markExpiredQuotes()), so they are on the Expired tile. A sent quote still
			// past its date is one whose acceptance came in time and waits for an approval - the note says so.
			if ($status === 'sent' && (int) $row['overdue'] > 0) {
				$tile->note = sprintf(KText::_('DASHBOARD_C2_QUOTE_NOTE_OVERDUE', '%s past their validity'), (int) $row['overdue']);
			}
			$tiles[] = $tile;
		}

		return $tiles;
	}

	/**
	 * The orders by status and payment, and the agent orders waiting for the store's approval, each
	 * with the link to the list showing exactly those.
	 *
	 * @param object $panel
	 * @return object[]
	 */
	protected static function getOrderTiles($panel) {

		$db = KenedoPlatform::getDb();
		$column = self::valueColumn($panel->showsNet);

		$db->setPreparedQuery("SELECT d.`status`, d.`paid`, COUNT(*) AS `number`, COALESCE(SUM(IF(d.`currency` = :currency, d.`".$column."`, 0)), 0) AS `value`
			FROM `#__cbx_order` AS d
			WHERE ".ConfigboxCommerce2ManagerScope::getPartnerCondition('d.`sales_partner_id`')." AND ".ConfigboxCommerce2Provisional::sqlVisible('d.')."
			GROUP BY d.`status`, d.`paid`",
			array('currency' => $panel->currency));
		$rows = (array) $db->loadObjectList();

		$byStatus = array();
		$byPaid = array('0' => array('number' => 0, 'value' => 0.0), '1' => array('number' => 0, 'value' => 0.0));
		foreach ($rows as $row) {
			if (!isset($byStatus[$row->status])) {
				$byStatus[$row->status] = array('number' => 0, 'value' => 0.0);
			}
			$byStatus[$row->status]['number'] += (int) $row->number;
			$byStatus[$row->status]['value'] += (float) $row->value;
			$paidKey = ((string) $row->paid === '1') ? '1' : '0';
			$byPaid[$paidKey]['number'] += (int) $row->number;
			$byPaid[$paidKey]['value'] += (float) $row->value;
		}

		$tiles = array();

		// Agent orders the store has to approve are still quotes; their queue is part of the orders list.
		// A regional sales manager has no such queue (ConfigboxAgentAccess).
		if ($panel->isRestricted == false) {
			$pending = ConfigboxAgentAccess::getPendingStoreApprovals();
			$tile = new stdClass();
			$tile->key = 'approval';
			$tile->label = KText::_('DASHBOARD_C2_ORDER_APPROVAL', 'Waiting for your approval');
			$tile->number = count($pending);
			$tile->value = 0.0;
			foreach ($pending as $quote) {
				if ((string) $quote->currency === $panel->currency) {
					$tile->value += (float) $quote->{self::valueColumn($panel->showsNet)};
				}
			}
			$tile->note = KText::_('DASHBOARD_C2_ORDER_APPROVAL_NOTE', 'Orders placed by AI agents');
			$tile->attention = ($tile->number > 0);
			$tile->url = KLink::getRoute(ConfigboxAgentAccess::getOrderQueueLink(), false);
			$tiles[] = $tile;
		}

		$labels = ConfigboxCommerceEnums::orderStatus();
		$notes = array(
			'pending'   => KText::_('DASHBOARD_C2_ORDER_NOTE_PENDING', 'Not confirmed yet'),
			'confirmed' => KText::_('DASHBOARD_C2_ORDER_NOTE_CONFIRMED', 'To ship'),
			'partly_shipped' => KText::_('DASHBOARD_C2_ORDER_NOTE_PARTLY', 'The rest is to ship'),
		);

		foreach (array_keys($labels) as $status) {
			$tile = new stdClass();
			$tile->key = $status;
			$tile->label = $labels[$status];
			$tile->number = isset($byStatus[$status]) ? $byStatus[$status]['number'] : 0;
			$tile->value = isset($byStatus[$status]) ? $byStatus[$status]['value'] : 0.0;
			$tile->note = isset($notes[$status]) ? $notes[$status] : '';
			$tile->attention = ($status === 'pending' && $tile->number > 0);
			$tile->url = self::getOrdersLink(array('status' => $status));
			$tiles[] = $tile;
		}

		foreach (array('0' => KText::_('DASHBOARD_C2_ORDER_UNPAID', 'Not paid'), '1' => KText::_('DASHBOARD_C2_ORDER_PAID', 'Paid')) as $paid => $label) {
			$paid = (string) $paid;
			$tile = new stdClass();
			$tile->key = ($paid === '1') ? 'paid' : 'unpaid';
			$tile->label = $label;
			$tile->number = $byPaid[$paid]['number'];
			$tile->value = $byPaid[$paid]['value'];
			$tile->note = '';
			$tile->attention = false;
			$tile->url = self::getOrdersLink(array('paid' => $paid));
			$tiles[] = $tile;
		}

		return $tiles;
	}

	/**
	 * The Quotes list showing exactly what a figure counts (its filter panel set to these).
	 *
	 * @param array $filters As ConfigboxQuotePricing::getListLink()
	 * @return string The routed address
	 */
	public static function getQuotesLink(array $filters) {
		return KLink::getRoute(ConfigboxQuotePricing::getListLink($filters), false);
	}

	/**
	 * The orders list's address with its filters set to show exactly what a figure counts: the given ones set,
	 * every other filter of the list lifted (a list remembers its filters, and a sales partner chosen
	 * there yesterday would make the list disagree with the figure).
	 *
	 * @param string[] $set column => value
	 * @return string The routed address
	 */
	public static function getOrdersLink(array $set) {

		$query = array('option' => 'com_configbox', 'controller' => 'salesorders');

		foreach (KenedoModel::getModel('ConfigboxModelSalesOrder')->getFilterNames() as $filterName) {
			$column = substr($filterName, strrpos($filterName, '.') + 1);
			$query['filter_'.str_replace('.', '$', $filterName)] = array_key_exists($column, $set) ? (string) $set[$column] : 'all';
		}

		$parts = array();
		foreach ($query as $key => $value) {
			$parts[] = $key.'='.rawurlencode($value);
		}

		return KLink::getRoute('index.php?'.implode('&', $parts), false);
	}

	/**
	 * The latest quotes and orders, newest first.
	 *
	 * @param int $limit
	 * @return object[] kind (quote|order), id, number, status, statusLabel, created_at, value, currency, customer_name, partner_name, url,
	 *                  modalUrl (the record without the back office around it), title ("Quote Q-1001")
	 */
	protected static function getRecent($limit) {

		$db = KenedoPlatform::getDb();
		$limit = (int) $limit;
		$showsNet = self::showsNetPrices();
		$column = self::valueColumn($showsNet);

		$select = "d.`id`, d.`status`, d.`created_at`, d.`currency`, d.`".$column."` AS `value`, c.`display_name` AS `customer_name`, sp.`company_name` AS `partner_name`";
		$joins = "LEFT JOIN `#__cbx_party` AS c ON c.`id` = d.`customer_party_id` LEFT JOIN `#__cbx_company` AS sp ON sp.`id` = d.`sales_partner_id`";
		$scope = ConfigboxCommerce2ManagerScope::getPartnerCondition('d.`sales_partner_id`');

		$db->setQuery("(SELECT 'quote' AS `kind`, d.`quote_number` AS `number`, ".$select." FROM `#__cbx_quote` AS d ".$joins." WHERE ".$scope." ORDER BY d.`created_at` DESC, d.`id` DESC LIMIT ".$limit.")
			UNION ALL
			(SELECT 'order' AS `kind`, d.`order_number` AS `number`, ".$select." FROM `#__cbx_order` AS d ".$joins." WHERE ".$scope." AND ".ConfigboxCommerce2Provisional::sqlVisible('d.')." ORDER BY d.`created_at` DESC, d.`id` DESC LIMIT ".$limit.")
			ORDER BY `created_at` DESC, `id` DESC
			LIMIT ".$limit);
		$rows = (array) $db->loadObjectList();

		$quoteLabels = ConfigboxCommerceEnums::quoteStatus();
		$orderLabels = ConfigboxCommerceEnums::orderStatus();

		foreach ($rows as $row) {
			$isQuote = ($row->kind === 'quote');
			$labels = $isQuote ? $quoteLabels : $orderLabels;
			$row->statusLabel = isset($labels[$row->status]) ? $labels[$row->status] : (string) $row->status;
			$row->kindLabel = $isQuote ? KText::_('DASHBOARD_C2_KIND_QUOTE', 'Quote') : KText::_('DASHBOARD_C2_KIND_ORDER', 'Order');
			$record = 'index.php?option=com_configbox&controller='.($isQuote ? 'quotes' : 'salesorders').'&task=edit&id='.(int) $row->id;
			$row->url = KLink::getRoute($record, false);
			// The same record without the back office around it, for the dialog the dashboard opens it in
			// (configbox/commerceDashboard) - the way the sales territory map opens in one.
			$row->modalUrl = KLink::getRoute($record.'&in_modal=1&tmpl=component', false);
			$row->title = sprintf($isQuote ? KText::_('DASHBOARD_C2_MODAL_TITLE_QUOTE', 'Quote %s') : KText::_('DASHBOARD_C2_MODAL_TITLE_ORDER', 'Order %s'), $row->number);
		}

		return $rows;
	}

	/**
	 * The trend of every range: the buckets of the current period and the totals of it and of the
	 * period before.
	 *
	 * @param object $panel
	 * @return array[] range => array(buckets, current, previous)
	 */
	protected static function getTrends($panel) {

		$storeZone = new DateTimeZone($panel->zone);
		$storageZone = new DateTimeZone(KenedoTimeHelper::$normalizedTimeZoneName ? KenedoTimeHelper::$normalizedTimeZoneName : 'UTC');

		$today = new DateTimeImmutable('today', $storeZone);

		// Where each range's current period starts; the previous period is as long and ends there.
		$periods = array(
			'days'   => array('start' => $today->modify('-29 days'), 'prevStart' => $today->modify('-59 days')),
			'weeks'  => array('start' => $today->modify('monday this week')->modify('-11 weeks'), 'prevStart' => $today->modify('monday this week')->modify('-23 weeks')),
			'months' => array('start' => $today->modify('first day of this month')->modify('-11 months'), 'prevStart' => $today->modify('first day of this month')->modify('-23 months')),
		);

		$first = min($periods['days']['prevStart'], $periods['weeks']['prevStart'], $periods['months']['prevStart']);
		$end = $today->modify('+1 day');

		$days = array();
		for ($day = $first; $day <= $end; $day = $day->modify('+1 day')) {
			$days[] = $day;
		}

		$dayExpression = self::getLocalDayExpression('d.`created_at`', $first, $end, $storeZone, $storageZone);
		$from = $first->setTimezone($storageZone)->format('Y-m-d H:i:s');
		$to = $end->setTimezone($storageZone)->format('Y-m-d H:i:s');

		$orderDays = self::getDailyFigures('#__cbx_order', $dayExpression, $from, $to, $panel);
		$quoteDays = self::getDailyFigures('#__cbx_quote', $dayExpression, $from, $to, $panel);

		$trends = array();

		foreach (self::RANGES as $range) {

			$start = $periods[$range]['start'];
			$prevStart = $periods[$range]['prevStart'];

			$buckets = array();
			$current = self::emptyFigures();
			$previous = self::emptyFigures();

			// The last entry of $days is the end boundary, not a day.
			for ($i = 0; $i < count($days) - 1; $i++) {

				$day = $days[$i];

				if ($day < $prevStart) {
					continue;
				}

				$date = $day->format('Y-m-d');
				$figures = self::emptyFigures();
				if (isset($orderDays[$date])) {
					self::addFigures($figures, $orderDays[$date], 'order');
				}
				if (isset($quoteDays[$date])) {
					self::addFigures($figures, $quoteDays[$date], 'quote');
				}

				if ($day < $start) {
					self::sumFigures($previous, $figures);
					continue;
				}

				self::sumFigures($current, $figures);

				switch ($range) {
					case 'days':
						$key = $day->format('Y-m-d');
						$label = $day->format('Y-m-d');
						break;
					case 'weeks':
						$key = $day->format('o-\WW');
						$label = $day->modify('monday this week')->format('Y-m-d');
						break;
					default:
						$key = $day->format('Y-m');
						$label = $day->format('Y-m-01');
				}

				if (!isset($buckets[$key])) {
					$buckets[$key] = self::emptyFigures();
					$buckets[$key]['start'] = $label;
					$buckets[$key]['week'] = ($range === 'weeks') ? (int) $day->format('W') : 0;
				}
				self::sumFigures($buckets[$key], $figures);
			}

			$trends[$range] = array(
				'buckets'  => array_values($buckets),
				'current'  => $current,
				'previous' => $previous,
				'from'     => $start->format('Y-m-d'),
				'prevFrom' => $prevStart->format('Y-m-d'),
			);
		}

		return $trends;
	}

	/**
	 * @return array The figures of one bucket, all zero
	 */
	protected static function emptyFigures() {
		return array(
			'orders' => 0, 'ordersPartner' => 0, 'value' => 0.0, 'valuePartner' => 0.0,
			'quotes' => 0, 'quotesPartner' => 0, 'converted' => 0, 'convertedPartner' => 0,
		);
	}

	protected static function addFigures(array &$figures, $row, $kind) {
		if ($kind === 'order') {
			$figures['orders'] += (int) $row->number;
			$figures['ordersPartner'] += (int) $row->numberPartner;
			$figures['value'] += (float) $row->value;
			$figures['valuePartner'] += (float) $row->valuePartner;
		}
		else {
			$figures['quotes'] += (int) $row->number;
			$figures['quotesPartner'] += (int) $row->numberPartner;
			$figures['converted'] += (int) $row->converted;
			$figures['convertedPartner'] += (int) $row->convertedPartner;
		}
	}

	protected static function sumFigures(array &$sum, array $figures) {
		foreach (self::emptyFigures() as $key => $zero) {
			$sum[$key] += $figures[$key];
		}
	}

	/**
	 * An SQL expression giving the store-zone date (YYYY-MM-DD) of a stored time. Between two changes
	 * of the clock (DST) the store's zone is a fixed number of seconds off the storage zone, so the
	 * date is DATE(time + that offset); a CASE picks the offset of the stretch a time falls in. The
	 * changes come from PHP's zone database - MySQL's time zone tables are not needed.
	 *
	 * @param string $column Quoted column reference holding a stored time
	 * @param DateTimeImmutable $first The first store-zone day covered
	 * @param DateTimeImmutable $end The store-zone midnight that ends the range
	 * @param DateTimeZone $storeZone
	 * @param DateTimeZone $storageZone
	 * @return string
	 */
	protected static function getLocalDayExpression($column, DateTimeImmutable $first, DateTimeImmutable $end, DateTimeZone $storeZone, DateTimeZone $storageZone) {

		$begin = $first->getTimestamp() - 86400;
		$stop = $end->getTimestamp() + 86400;

		// Every moment either zone changes its offset, in order.
		$moments = array($begin);
		foreach (array($storeZone, $storageZone) as $zone) {
			foreach ((array) $zone->getTransitions($begin, $stop) as $transition) {
				if ($transition['ts'] > $begin) {
					$moments[] = (int) $transition['ts'];
				}
			}
		}
		$moments = array_values(array_unique($moments));
		sort($moments);

		$branches = array();
		$count = count($moments);
		for ($i = 0; $i < $count; $i++) {
			$at = (new DateTimeImmutable('@'.$moments[$i]));
			$offset = $storeZone->getOffset($at) - $storageZone->getOffset($at);
			$expression = "DATE(DATE_ADD(".$column.", INTERVAL ".(int) $offset." SECOND))";
			if ($i < $count - 1) {
				$until = (new DateTimeImmutable('@'.$moments[$i + 1]))->setTimezone($storageZone)->format('Y-m-d H:i:s');
				$branches[] = "WHEN ".$column." < '".$until."' THEN ".$expression;
			}
			else {
				$branches[] = "ELSE ".$expression;
			}
		}

		return (count($branches) === 1) ? substr($branches[0], 5) : "CASE ".implode(' ', $branches)." END";
	}

	/**
	 * The documents of one table per store day, aggregated in SQL over the index on created_at.
	 * Cancelled orders are left out.
	 *
	 * @param string $table #__cbx_order | #__cbx_quote
	 * @param string $dayExpression @see getLocalDayExpression()
	 * @param string $from Storage time the range starts at
	 * @param string $to Storage time the range ends before
	 * @param object $panel
	 * @return object[] store date (Y-m-d) => number, numberPartner, value, valuePartner[, converted, convertedPartner]
	 */
	protected static function getDailyFigures($table, $dayExpression, $from, $to, $panel) {

		$db = KenedoPlatform::getDb();
		$column = self::valueColumn($panel->showsNet);
		$isQuote = ($table === '#__cbx_quote');

		$converted = $isQuote ? ", SUM(d.`converted_order_id` IS NOT NULL OR d.`status` = 'converted') AS `converted`,
				SUM(d.`sales_partner_id` IS NOT NULL AND (d.`converted_order_id` IS NOT NULL OR d.`status` = 'converted')) AS `convertedPartner`" : '';

		$db->setPreparedQuery("SELECT ".$dayExpression." AS `day`,
				COUNT(*) AS `number`,
				SUM(d.`sales_partner_id` IS NOT NULL) AS `numberPartner`,
				COALESCE(SUM(IF(d.`currency` = :currency, d.`".$column."`, 0)), 0) AS `value`,
				COALESCE(SUM(IF(d.`currency` = :currencyPartner AND d.`sales_partner_id` IS NOT NULL, d.`".$column."`, 0)), 0) AS `valuePartner`
				".$converted."
			FROM `".$table."` AS d
			WHERE d.`created_at` >= :from AND d.`created_at` < :to".(($table === '#__cbx_order') ? " AND ".ConfigboxCommerce2Provisional::sqlVisible('d.') : '')."
				".($isQuote ? '' : "AND d.`status` <> 'cancelled'")."
				AND ".ConfigboxCommerce2ManagerScope::getPartnerCondition('d.`sales_partner_id`')."
			GROUP BY `day`",
			array('currency' => $panel->currency, 'currencyPartner' => $panel->currency, 'from' => $from, 'to' => $to));

		$result = array();
		foreach ((array) $db->loadObjectList() as $row) {
			$result[(string) $row->day] = $row;
		}

		return $result;
	}

}
