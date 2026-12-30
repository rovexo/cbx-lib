<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * Where the host shop runs checkout (Magento), an order can live in the host: `host_order_ref` on
 * #__cbx_quote and #__cbx_order.
 *
 * - On the order it is the host's order number (Magento's increment id). The ConfigBox order is the
 *   mirror of that order - numbers, payment, invoices and mails stay the host's.
 * - On the quote it is the same number once the quote became that order, and while the order is being
 *   placed a claim (`pending:<token>`): one placement per quote, so a second approval click or a retry
 *   finds the order instead of making another (KenedoPlatformMagento2::placeHostOrderForQuote()).
 *
 * UNIQUE on the order: one mirror per host order. Text columns are written with their collation in full
 * (utf8mb4_unicode_ci, ConfigboxUpdateHelper::TARGET_COLLATION) - a charset alone would take the
 * server's default collation.
 *
 * Idempotent: every statement is guarded.
 *
 * @see docs/internal/specs/commerce2-sales-partners-on-magento-proposal.md
 */

defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

foreach (array('#__cbx_quote', '#__cbx_order') as $table) {

	if (ConfigboxUpdateHelper::tableExists($table) == false) {
		continue;
	}

	if (ConfigboxUpdateHelper::tableFieldExists($table, 'host_order_ref') == false) {
		$db->setQuery("ALTER TABLE `".$table."` ADD `host_order_ref` VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL");
		$db->query();
	}

}

if (ConfigboxUpdateHelper::tableExists('#__cbx_order') && ConfigboxUpdateHelper::tableFieldExists('#__cbx_order', 'host_order_ref')) {

	$db->setQuery("SHOW INDEX FROM `#__cbx_order` WHERE `Key_name` = 'uq_host_order_ref'");

	if (!$db->loadObjectList()) {
		$db->setQuery("ALTER TABLE `#__cbx_order` ADD UNIQUE KEY `uq_host_order_ref` (`host_order_ref`)");
		$db->query();
	}

}
