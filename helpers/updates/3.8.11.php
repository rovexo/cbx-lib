<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.11 — the chat advisor's third permission: may it change what is in the cart?
 *
 * (3.8.9 AND 3.8.10 were both taken by the recommendation backlog, authored in a parallel worktree
 * that kept moving after this script was first numbered 3.8.9, then 3.8.10. Two scripts with one
 * filename means one of them never runs, so the number is checked against every live branch — and
 * again at landing time, which is what this rename is. Theirs stay put: 3.8.10 drops tables that
 * 3.8.9 must have read first, so it cannot move. This one only adds a column and does not care.)
 *
 * `ai_may_add_to_cart` and `ai_may_drive_page` already let a store owner say what the assistant is
 * allowed to do. Neither covers the cart operations the assistant gets on the cart surface -
 * quantity, remove, copy and reopening a line for editing - and reading consent for those out of
 * "may add to the cart" would be putting words in the operator's mouth: agreeing that the assistant
 * may complete a purchase is not agreeing that it may empty the basket.
 *
 * Defaults to '1', like its two neighbours: the tools are still gated by the order's own status
 * (`editOrder`), and removing asks the visitor first, so on by default matches what the storefront's
 * own controls already allow the visitor to do.
 *
 * @see ConfigboxChatAdvisorHelper::getToolDefinitions()
 * @see docs/technical/com_configbox_chat_advisor.md §4
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_config_ai', 'ai_may_edit_cart') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_config_ai` ADD `ai_may_edit_cart` VARCHAR(1) NULL DEFAULT '1'");
	$db->query();
}
