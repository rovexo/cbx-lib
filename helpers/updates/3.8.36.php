<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * Makes the authoring assistant's settings columns NULLABLE, which is what an externally stored
 * settings group has to be.
 *
 * WHY. Kenedo's `storeExternally` writes EVERY column of the side table on EVERY store of the
 * settings record, whatever the form actually showed. The assistant's fields sit behind an
 * appliesWhen (they are hidden while it is switched off), so a save from any other part of the
 * settings screen sends them as NULL - and a NOT NULL column then refuses the whole record with
 * "Column 'ai_admin_model' cannot be null". The symptom is not a broken assistant: it is that
 * Apply on the settings screen stops working at all, for everyone, including on installs that
 * never switch the assistant on. `#__configbox_config_ai` has been nullable throughout for
 * exactly this reason; 3.8.34 declared its table the other way and this repairs it.
 *
 * The defaults are unchanged except `ai_admin_max_tokens`, whose default 3.8.34 originally set to
 * the advisor's 2000 - too short for a build round, which emits a plan AND the tool calls it makes.
 * Only the column default moves; a value a store has already saved is theirs and is left alone.
 *
 * @see ConfigboxAdminAssistantHelper::getSettings  reads every one of these as "NULL means default"
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_config_admin_assistant')) {

	// One ALTER for the table rather than one per column: MySQL rebuilds the table per statement.
	$db->setQuery("ALTER TABLE `#__configbox_config_admin_assistant`
		MODIFY `ai_admin_enabled` VARCHAR(1) NULL DEFAULT '0',
		MODIFY `ai_admin_model` VARCHAR(64) NULL DEFAULT '',
		MODIFY `ai_admin_max_tokens` INT UNSIGNED NULL DEFAULT 8000,
		MODIFY `ai_admin_snapshot_keep` INT UNSIGNED NULL DEFAULT 10,
		MODIFY `ai_admin_reach` VARCHAR(20) NULL DEFAULT 'catalog',
		MODIFY `ai_admin_follow_along` VARCHAR(1) NULL DEFAULT '1'");
	$db->query();

}
