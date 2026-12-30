<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * The agent journal as a full record, and the store's own checks on it.
 *
 * 1. A cart remembers that it became a quote or an order: `cbx_closed_at` (UTC), `cbx_closed_doc_type`
 *    (`quote` or `order`) and `cbx_closed_doc_id` on #__configbox_carts, written by
 *    Commerce2FreezeService::freeze() when it freezes a whole cart. Until now nothing said so, and a
 *    tool could go on writing into a cart whose lines were already a quote. Carts frozen before this
 *    update stay unmarked.
 *
 * 2. `finding_count` on #__configbox_chat_conversations: how many things the store's checks noticed
 *    in an agent session (ConfigboxAgentCheckHelper). The findings themselves are events of the
 *    session (`agent_finding`); the count is what lists sort and filter by.
 *
 * Idempotent: every statement is guarded.
 *
 * @see ConfigboxAgentCheckHelper
 * @see docs/technical/com_configbox_agent_journal_and_feedback.md
 */

defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_carts')) {

	$columns = array();

	if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_carts', 'cbx_closed_at') == false) {
		$columns[] = "ADD `cbx_closed_at` DATETIME NULL DEFAULT NULL";
	}

	if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_carts', 'cbx_closed_doc_type') == false) {
		$columns[] = "ADD `cbx_closed_doc_type` VARCHAR(8) NULL DEFAULT NULL";
	}

	if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_carts', 'cbx_closed_doc_id') == false) {
		$columns[] = "ADD `cbx_closed_doc_id` INT UNSIGNED NULL DEFAULT NULL";
	}

	if (count($columns)) {
		$db->setQuery("ALTER TABLE `#__configbox_carts` ".implode(', ', $columns));
		$db->query();
	}

}

if (ConfigboxUpdateHelper::tableExists('#__configbox_chat_conversations')) {

	if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_chat_conversations', 'finding_count') == false) {
		$db->setQuery("ALTER TABLE `#__configbox_chat_conversations` ADD `finding_count` INT UNSIGNED NOT NULL DEFAULT 0");
		$db->query();
	}

}
