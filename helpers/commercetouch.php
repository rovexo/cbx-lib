<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Sales\Commerce\ChangeTimes\ChildRecordChangeTimes;
use Rovexo\CbxCore\Sales\Commerce\ChangeTimes\DocumentChangeTimes;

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
 *
 * The name from before the namespaces. It only forwards: the work is in `Sales\Commerce\ChangeTimes\DocumentChangeTimes`
 * (quotes, orders and their lines) and `ChildRecordChangeTimes` (records hanging off them). A store replaces those
 * with a class at the same path under `CbxCustom\` in its customization folder.
 */
class ConfigboxCommerceTouch {

	/** Says that this is the component's forwarding class, not a store's copy of the old class */
	const CBX_FACADE = true;

	/**
	 * @return string UTC, Y-m-d H:i:s - the value every touch writes.
	 */
	public static function now() {
		return Cbx::get(DocumentChangeTimes::class)->now();
	}

	/**
	 * A quote changed (not one of its lines - use quoteLine() for those).
	 * @param int|int[] $quoteIds
	 */
	public static function quote($quoteIds) {
		Cbx::get(DocumentChangeTimes::class)->touchQuotes((array) $quoteIds);
	}

	/**
	 * An order changed (status, payment, paid flag, store approval, ...).
	 * @param int|int[] $orderIds
	 */
	public static function order($orderIds) {
		Cbx::get(DocumentChangeTimes::class)->touchOrders((array) $orderIds);
	}

	/**
	 * Quote line(s) changed (quantity, price, override, customer price, configuration, tax): the lines
	 * and their quote get the same fresh time.
	 * @param int|int[] $lineIds
	 */
	public static function quoteLine($lineIds) {
		Cbx::get(DocumentChangeTimes::class)->touchQuoteLines((array) $lineIds);
	}

	/**
	 * Order line(s) changed: the lines and their order get the same fresh time.
	 * @param int|int[] $lineIds
	 */
	public static function orderLine($lineIds) {
		Cbx::get(DocumentChangeTimes::class)->touchOrderLines((array) $lineIds);
	}

	/**
	 * By document type, for code that handles quotes and orders alike.
	 * @param string    $type 'quote' or 'order'
	 * @param int|int[] $ids
	 */
	public static function document($type, $ids) {
		Cbx::get(DocumentChangeTimes::class)->touchDocuments(is_string($type) ? $type : '', (array) $ids);
	}

	/**
	 * By document type, for code that handles quote and order lines alike.
	 * @param string    $type 'quote' or 'order'
	 * @param int|int[] $lineIds
	 */
	public static function line($type, $lineIds) {
		Cbx::get(DocumentChangeTimes::class)->touchLines(is_string($type) ? $type : '', (array) $lineIds);
	}

	/**
	 * A record hanging off a quote or an order was stored through its model (the back office, the REST
	 * API): stamp what it belongs to. Called from the models' afterStore().
	 *
	 * @param string $table One of the line, line-config, tax-rate or payment tables (#__ form).
	 * @param int    $id
	 */
	public static function child($table, $id) {
		// TRUE and FALSE are no table's name: refused, as NULL is (TRUE asked the database for a table named 1)
		Cbx::get(ChildRecordChangeTimes::class)->touchOwnersOf(is_bool($table) ? null : $table, (array) $id);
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
		// TRUE and FALSE are no table's name: refused, as NULL is (TRUE asked the database for a table named 1)
		return Cbx::get(ChildRecordChangeTimes::class)->beforeDelete(is_bool($table) ? null : $table, (array) $ids);
	}

}
