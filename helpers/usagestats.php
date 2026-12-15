<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Local usage statistics: how much this store is actually in use.
 *
 * One row per day in #__configbox_usage_stats, RUNNING TOTALS over tables that already exist -
 * no event collection, no instrumentation, just six COUNT(*)s. The snapshot is written by the
 * analysis sweep (daily on a cron-equipped site) and before every vendor relay, and writing it
 * twice a day costs one idempotent upsert.
 *
 * Two consumers: the shop itself (a local record of its own activity over time), and the
 * vendor relay, which sends the CURRENT totals plus the closest snapshot from ~30 days back -
 * enough for the vendor to size a recommendation's impact ("three configurations a week" vs
 * "three hundred a day") without any further telemetry.
 *
 * @see ConfigboxChatVendorRelayHelper::getInstallIdentity()
 */
class ConfigboxUsageStatsHelper {

	/**
	 * Writes (or rewrites) today's snapshot of the running totals.
	 *
	 * @return array The totals written, keyed like the table columns
	 */
	public static function snapshotToday() {

		$db = KenedoPlatform::getDb();

		$totals = array(
			'users_total' => "SELECT COUNT(*) FROM `#__configbox_users`",
			'cart_positions_total' => "SELECT COUNT(*) FROM `#__configbox_cart_positions`",
			'orders_total' => "SELECT COUNT(*) FROM `#__cbcheckout_order_records`",
			'conversations_total' => "SELECT COUNT(*) FROM `#__configbox_chat_conversations`",
			'turns_total' => "SELECT COUNT(*) FROM `#__configbox_chat_turns`",
			'products_total' => "SELECT COUNT(*) FROM `#__configbox_products`",
		);

		$values = array();

		foreach ($totals as $key => $query) {
			$db->setQuery($query);
			$values[$key] = (int) $db->loadResult();
		}

		$db->setPreparedQuery("
		INSERT INTO `#__configbox_usage_stats`
		(`stat_date`, `users_total`, `cart_positions_total`, `orders_total`, `conversations_total`, `turns_total`, `products_total`)
		VALUES (CURDATE(), :users, :positions, :orders, :conversations, :turns, :products)
		ON DUPLICATE KEY UPDATE
			`users_total` = :users, `cart_positions_total` = :positions, `orders_total` = :orders,
			`conversations_total` = :conversations, `turns_total` = :turns, `products_total` = :products", array(
			'users' => $values['users_total'],
			'positions' => $values['cart_positions_total'],
			'orders' => $values['orders_total'],
			'conversations' => $values['conversations_total'],
			'turns' => $values['turns_total'],
			'products' => $values['products_total'],
		));
		$db->query();

		return $values;

	}

	/**
	 * The usage picture the vendor relay attaches to its envelope: current totals plus the
	 * closest snapshot from at least ~30 days back (NULL until the table is that old) - two
	 * points, one trend, impact sized.
	 *
	 * @return array{current: array, thirtyDaysAgo: array|null}
	 */
	public static function getUsageForRelay() {

		$current = self::snapshotToday();

		$db = KenedoPlatform::getDb();

		$db->setQuery("
		SELECT * FROM `#__configbox_usage_stats`
		WHERE `stat_date` <= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
		ORDER BY `stat_date` DESC LIMIT 1");

		$old = $db->loadAssoc();

		$thirtyDaysAgo = null;

		if (is_array($old) && count($old)) {
			$thirtyDaysAgo = array(
				'statDate' => (string) $old['stat_date'],
				'usersTotal' => (int) $old['users_total'],
				'cartPositionsTotal' => (int) $old['cart_positions_total'],
				'ordersTotal' => (int) $old['orders_total'],
				'conversationsTotal' => (int) $old['conversations_total'],
				'turnsTotal' => (int) $old['turns_total'],
				'productsTotal' => (int) $old['products_total'],
			);
		}

		return array(
			'current' => array(
				'statDate' => gmdate('Y-m-d'),
				'usersTotal' => $current['users_total'],
				'cartPositionsTotal' => $current['cart_positions_total'],
				'ordersTotal' => $current['orders_total'],
				'conversationsTotal' => $current['conversations_total'],
				'turnsTotal' => $current['turns_total'],
				'productsTotal' => $current['products_total'],
			),
			'thirtyDaysAgo' => $thirtyDaysAgo,
		);

	}

}
