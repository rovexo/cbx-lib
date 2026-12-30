<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * The agentic storefront gets its own settings group, backed by its own table:
 * #__configbox_config_storefront_mcp.
 *
 * Same reasoning as #__configbox_config_ai before it (3.7.6): a feature's settings belong to the
 * feature, not appended to the already very wide #__configbox_config row. Kenedo's `storeExternally`
 * property option joins them into the settings form as if they lived there.
 *
 * The table is named for the surface it configures — the STOREFRONT MCP, the one a customer's own
 * assistant connects to. The back-office MCP server is a different surface with a different scope
 * area, and nothing here touches it.
 *
 * EVERY SWITCH DEFAULTS TO WHAT THE PRODUCT ALREADY DID. This feature shipped enabled, with the
 * anonymous browse tier on and the cart tools available, and the documentation tells operators there
 * is nothing to switch on. A migration that introduced these columns as '0' would turn a working
 * feature off on every install that runs it — so the defaults preserve behaviour and the switches
 * exist to take capability AWAY, deliberately.
 *
 * @see ConfigboxStorefrontMcpHelper::getSettings  the runtime read
 * @see docs/technical/com_configbox_storefront_mcp.md
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_config_storefront_mcp') == false) {

	$db->setQuery("
	CREATE TABLE `#__configbox_config_storefront_mcp` (
		`config_id` INT UNSIGNED NOT NULL,
		`agent_enabled` VARCHAR(1) NOT NULL DEFAULT '1',
		`agent_allow_anonymous` VARCHAR(1) NOT NULL DEFAULT '1',
		`agent_may_use_cart` VARCHAR(1) NOT NULL DEFAULT '1',
		`agent_house_rules` TEXT NULL,
		`agent_connection_days` INT UNSIGNED NOT NULL DEFAULT 30,
		`agent_activity_retention_days` INT UNSIGNED NOT NULL DEFAULT 180,
		PRIMARY KEY (`config_id`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();

}

// One row per config row, so the LEFT JOIN the form builds always finds its counterpart. Without
// this a fresh install renders the group with empty values rather than the defaults above.
$db->setQuery("SELECT `id` FROM `#__configbox_config`");
$configIds = $db->loadResultList();

foreach ((array) $configIds as $configId) {

	$db->setPreparedQuery("SELECT COUNT(*) FROM `#__configbox_config_storefront_mcp` WHERE `config_id` = ?", array((int) $configId));

	if ((int) $db->loadResult() === 0) {
		$db->setPreparedQuery("INSERT INTO `#__configbox_config_storefront_mcp` (`config_id`) VALUES (?)", array((int) $configId));
		$db->query();
	}

}
