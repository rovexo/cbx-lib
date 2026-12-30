<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * The back-office authoring assistant gets its own settings group, backed by its own table:
 * #__configbox_config_admin_assistant.
 *
 * Same reasoning as #__configbox_config_ai (3.7.6) and #__configbox_config_storefront_mcp (3.8.22)
 * before it: a feature's settings belong to the feature rather than to the already very wide
 * #__configbox_config row, and Kenedo's `storeExternally` joins them into the settings form as if
 * they lived there.
 *
 * WHY THE ANTHROPIC KEY IS NOT HERE. It stays the one field in #__configbox_config_ai that both
 * assistants read. A store has one Anthropic account; asking for the key twice is a way to get it
 * wrong once, and a second copy is a second secret to rotate.
 *
 * THIS ONE DEFAULTS TO OFF, unlike the storefront MCP table's switches, and the difference is not an
 * inconsistency. That migration preserved the behaviour of a feature that already shipped enabled.
 * This is a new capability that writes to the live catalog with no undo, so an install that upgrades
 * into it must not silently acquire an assistant with catalog:write - somebody has to decide to
 * switch it on.
 *
 * EVERY COLUMN IS NULLABLE, like #__configbox_config_ai's. storeExternally writes all of them on
 * every store of the settings record, whatever the form showed - and these sit behind an
 * appliesWhen, so a save from anywhere else in the settings screen sends them as NULL. A NOT NULL
 * column turns that into "the record could not be saved" for the WHOLE settings screen. The runtime
 * read treats NULL as "use the default", so nothing else has to know.
 *
 * NUMBERED ABOVE 3.8.33 ON PURPOSE. These three scripts were written as 3.8.30-3.8.32 and renumbered
 * when the branch landed, because master had meanwhile shipped 3.8.33. applyUpdates() runs only the
 * scripts ABOVE latest_update_version, so on any install already at 3.8.33 the old numbers would
 * have been taken as applied and never run - no table, and a settings screen that cannot save.
 *
 * @see ConfigboxAdminAssistantHelper::getSettings  the runtime read
 * @see docs/internal/specs/com_configbox_authoring_assistant_proposal.md
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_config_admin_assistant') == false) {

	$db->setQuery("
	CREATE TABLE `#__configbox_config_admin_assistant` (
		`config_id` INT UNSIGNED NOT NULL,
		`ai_admin_enabled` VARCHAR(1) NULL DEFAULT '0',
		`ai_admin_model` VARCHAR(64) NULL DEFAULT '',
		`ai_admin_max_tokens` INT UNSIGNED NULL DEFAULT 8000,
		`ai_admin_snapshot_keep` INT UNSIGNED NULL DEFAULT 10,
		`ai_admin_reach` VARCHAR(20) NULL DEFAULT 'catalog',
		`ai_admin_follow_along` VARCHAR(1) NULL DEFAULT '1',
		PRIMARY KEY (`config_id`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();

}

// One row per config row, so the LEFT JOIN the settings form builds always finds its counterpart.
// Without this a fresh install renders the group with empty values rather than the defaults above.
$db->setQuery("SELECT `id` FROM `#__configbox_config`");
$configIds = $db->loadResultList();

foreach ((array) $configIds as $configId) {

	$db->setPreparedQuery("SELECT COUNT(*) FROM `#__configbox_config_admin_assistant` WHERE `config_id` = ?", array((int) $configId));

	if ((int) $db->loadResult() === 0) {
		$db->setPreparedQuery("INSERT INTO `#__configbox_config_admin_assistant` (`config_id`) VALUES (?)", array((int) $configId));
		$db->query();
	}

}
