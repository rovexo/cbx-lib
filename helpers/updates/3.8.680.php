<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();
/**
 * 3.8.680 - what the back-office assistant may also read (Settings › AI Backend Assistant, `ai_admin_read_also`).
 *
 * - #__configbox_config_admin_assistant: the scope areas the assistant may read on top of its reach, as a comma-separated
 *   list (orders, customers, system). NULL and '' mean none: the assistant reads what it did before.
 *
 * Nullable: storeExternally writes every column of the side table on every store. Guarded; can run again. (Numbered
 * against every branch on 2026-12-24: the highest was 3.8.670, on worktree-conversion-tracking.)
 */
$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_config_admin_assistant')
	&& ConfigboxUpdateHelper::tableFieldExists('#__configbox_config_admin_assistant', 'ai_admin_read_also') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_config_admin_assistant` ADD `ai_admin_read_also` VARCHAR(255) NULL DEFAULT NULL");
	$db->query();
}
