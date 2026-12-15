<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Class ConfigboxCommerceTouch
 *
 * THE one place that keeps `updated_at` of quotes, orders and their lines current. Every write path that
 * changes an existing quote, order or line calls one of these after its write. Inserts set `updated_at`
 * together with `created_at` (the freeze, the conversion, the models' stampTimestamps()); after that, a
 * change goes through here.
 *
 * - A line's change is its document's change too: quoteLine()/orderLine() stamp the line(s) AND the
 *   quote/order in one statement, with the same time. The other lines keep theirs.
 * - A change to the document itself (status, approval, prices released, reference, cost centre,
 *   addresses, payment, paid flag, conversion) stamps only the document.
 * - Records hanging off a document (line configuration, tax rates, payments) stored or deleted through
 *   their models - the back office, the REST API - stamp what they belong to: child() and
 *   beforeChildDelete(), called from those models.
 *
 * Times are UTC, written by PHP (KenedoTimeHelper), like `created_at` - not by MySQL, whose session time
 * zone is the server's. That is also why this is not an `ON UPDATE CURRENT_TIMESTAMP` column: that would
 * write the server's local time next to a UTC `created_at`, and it would move the times of seeded sample
 * data and of every migration that touches the rows.
 *
 * What it is for: "changed since" questions (the REST API, syncs, webhooks).
 */
class ConfigboxCommerceTouch {

	/**
	 * @return string UTC, Y-m-d H:i:s - the value every touch writes.
	 */
	public static function now() {
		return KenedoTimeHelper::getFormattedOnly('now', 'datetime');
	}

	/**
	 * A quote changed (not one of its lines - use quoteLine() for those).
	 * @param int|int[] $quoteIds
	 */
	public static function quote($quoteIds) {
		self::stamp('#__cbx_quote', $quoteIds);
	}

	/**
	 * An order changed (status, payment, paid flag, store approval, ...).
	 * @param int|int[] $orderIds
	 */
	public static function order($orderIds) {
		self::stamp('#__cbx_order', $orderIds);
	}

	/**
	 * Quote line(s) changed (quantity, price, override, customer price, configuration, tax): the lines
	 * and their quote get the same fresh time.
	 * @param int|int[] $lineIds
	 */
	public static function quoteLine($lineIds) {
		self::stampLines('#__cbx_quote_line', 'quote_id', '#__cbx_quote', $lineIds);
	}

	/**
	 * Order line(s) changed: the lines and their order get the same fresh time.
	 * @param int|int[] $lineIds
	 */
	public static function orderLine($lineIds) {
		self::stampLines('#__cbx_order_line', 'order_id', '#__cbx_order', $lineIds);
	}

	/**
	 * By document type, for code that handles quotes and orders alike.
	 * @param string    $type 'quote' or 'order'
	 * @param int|int[] $ids
	 */
	public static function document($type, $ids) {
		if ($type === 'order') {
			self::order($ids);
		}
		else {
			self::quote($ids);
		}
	}

	/**
	 * By document type, for code that handles quote and order lines alike.
	 * @param string    $type 'quote' or 'order'
	 * @param int|int[] $lineIds
	 */
	public static function line($type, $lineIds) {
		if ($type === 'order') {
			self::orderLine($lineIds);
		}
		else {
			self::quoteLine($lineIds);
		}
	}

	/**
	 * A record hanging off a quote or an order was stored through its model (the back office, the REST
	 * API): stamp what it belongs to. Called from the models' afterStore().
	 *
	 * @param string $table One of the line, line-config, tax-rate or payment tables (#__ form).
	 * @param int    $id
	 */
	public static function child($table, $id) {
		$touch = self::beforeChildDelete($table, $id);
		$touch();
	}

	/**
	 * Before records hanging off a quote or an order are deleted: what they belong to, so it can be
	 * stamped once they are gone. Called from the models' delete().
	 *
	 * @param string    $table One of the line, line-config, tax-rate or payment tables (#__ form).
	 * @param int|int[] $ids
	 * @return callable Stamps the lines and documents they belonged to; call it after the delete.
	 */
	public static function beforeChildDelete($table, $ids) {

		$ids = self::ids($ids);
		$type = (strpos($table, '#__cbx_order') === 0 || $table === '#__cbx_payment') ? 'order' : 'quote';
		$lineIds = array();
		$docIds = array();

		if ($ids) {

			$db = KenedoPlatform::getDb();

			switch ($table) {

				case '#__cbx_quote_line':
				case '#__cbx_order_line':
					// A deleted line takes its own time with it; its document is what changed.
					$db->setPreparedQuery("SELECT DISTINCT `".$type."_id` FROM `".$table."` WHERE `id` IN (:ids)", array('ids' => $ids));
					$docIds = (array) $db->loadResultList();
					break;

				case '#__cbx_quote_line_config':
				case '#__cbx_order_line_config':
					$db->setPreparedQuery("SELECT DISTINCT `line_id` FROM `".$table."` WHERE `id` IN (:ids)", array('ids' => $ids));
					$lineIds = (array) $db->loadResultList();
					break;

				case '#__cbx_quote_tax_rate':
				case '#__cbx_order_tax_rate':
					$db->setPreparedQuery("SELECT `".$type."_id` AS `doc_id`, `line_id` FROM `".$table."` WHERE `id` IN (:ids)", array('ids' => $ids));
					foreach ((array) $db->loadObjectList() as $row) {
						if ((int) $row->line_id > 0) {
							$lineIds[] = (int) $row->line_id;
						}
						else {
							$docIds[] = (int) $row->doc_id;
						}
					}
					break;

				case '#__cbx_payment':
					$db->setPreparedQuery("SELECT DISTINCT `order_id` FROM `#__cbx_payment` WHERE `id` IN (:ids)", array('ids' => $ids));
					$docIds = (array) $db->loadResultList();
					break;
			}
		}

		return function() use ($type, $lineIds, $docIds) {
			ConfigboxCommerceTouch::line($type, $lineIds);
			ConfigboxCommerceTouch::document($type, $docIds);
		};
	}

	/**
	 * @param int[]|int $ids
	 * @return int[] positive ids, no duplicates
	 */
	protected static function ids($ids) {
		$out = array();
		foreach ((array) $ids as $id) {
			if ((int) $id > 0) {
				$out[(int) $id] = (int) $id;
			}
		}
		return array_values($out);
	}

	protected static function stamp($table, $ids) {

		$ids = self::ids($ids);

		if (!$ids) {
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `".$table."` SET `updated_at` = :now WHERE `id` IN (:ids)", array('now' => self::now(), 'ids' => $ids));
		$db->query();
	}

	protected static function stampLines($lineTable, $fk, $docTable, $lineIds) {

		$lineIds = self::ids($lineIds);

		if (!$lineIds) {
			return;
		}

		$now = self::now();
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `".$lineTable."` AS l INNER JOIN `".$docTable."` AS d ON d.`id` = l.`".$fk."`
			SET l.`updated_at` = :now, d.`updated_at` = :now2
			WHERE l.`id` IN (:ids)", array('now' => $now, 'now2' => $now, 'ids' => $lineIds));
		$db->query();
	}

}
