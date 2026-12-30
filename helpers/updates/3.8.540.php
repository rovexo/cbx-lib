<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.540 - an order of the host shop's own checkout (Magento's, for one) is linked to the conversations its lines came
 * from, as ConfigBox's own orders are (ConfigboxChatOutcomeHelper::noteHostOrder()).
 *
 *   chat_conversation_documents.host_order_ref         the shop's order number (as cbx_order.host_order_ref)
 *   chat_conversation_documents.host_awaiting_payment  1 while the shop waits for its online payment: linked, not counted
 *
 * The shop has no foreign key into this table: a cancelled or deleted order is taken out by the platform
 * (ConfigboxChatOutcomeHelper::forgetHostOrder()). Guarded; can run again.
 */

$db = KenedoPlatform::getDb();
$table = '#__configbox_chat_conversation_documents';

if (ConfigboxUpdateHelper::tableExists($table)) {

	if (ConfigboxUpdateHelper::tableFieldExists($table, 'host_order_ref') == false) {
		$db->setQuery("ALTER TABLE `".$table."` ADD `host_order_ref` VARCHAR(64) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL AFTER `order_id`");
		$db->query();
	}

	if (ConfigboxUpdateHelper::tableFieldExists($table, 'host_awaiting_payment') == false) {
		$db->setQuery("ALTER TABLE `".$table."` ADD `host_awaiting_payment` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0 AFTER `host_order_ref`");
		$db->query();
	}

	if (ConfigboxUpdateHelper::keyExists($table, 'conversation_host_order') == false) {
		$db->setQuery("ALTER TABLE `".$table."` ADD UNIQUE KEY `conversation_host_order` (`conversation_id`, `host_order_ref`)");
		$db->query();
	}

	if (ConfigboxUpdateHelper::keyExists($table, 'host_order_ref') == false) {
		$db->setQuery("ALTER TABLE `".$table."` ADD KEY `host_order_ref` (`host_order_ref`)");
		$db->query();
	}
}
