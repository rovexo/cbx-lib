<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.426 - the back office's withdrawal actions (#__cbx_order_withdrawal):
 *
 *   channel                 how the declaration came: online (the customer area), email, post, phone, other - NULL is
 *                           online (rows from before)
 *   recorded_by_name        who recorded a declaration by hand
 *   goods_received_at       when the store got the goods back ("Mark goods as received back")
 *   goods_received_by_name  who marked it
 *
 * The refund itself is ConfigboxOrderRefund's (#__cbx_order_refund); the withdrawal card reads its state.
 *
 * Guarded; can run again.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbx_order_withdrawal')) {

	$columns = array(
		'channel'                => "VARCHAR(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL",
		'recorded_by_name'       => "VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL",
		'goods_received_at'      => "DATETIME NULL DEFAULT NULL",
		'goods_received_by_name' => "VARCHAR(190) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL",
	);

	$add = array();
	foreach ($columns as $name => $definition) {
		if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_order_withdrawal', $name) == false) {
			$add[] = "ADD `".$name."` ".$definition;
		}
	}
	if ($add) {
		$db->setQuery("ALTER TABLE `#__cbx_order_withdrawal` ".implode(', ', $add));
		$db->query();
	}
}
