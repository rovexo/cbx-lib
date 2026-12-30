<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * What each connected AI agent may do, its name given by the customer, and the hand-off links an agent
 * passes on to its person.
 *
 * 1. `permission` on #__cbx_agent_connection: what the customer lets this agent do - read | configure |
 *    quotes | orders (ConfigboxAgentPermission). Each level holds the ones before it. NULL = as much as
 *    the store and the account allow, which is what every existing connection could do before, so
 *    nothing changes for them.
 * 2. `named_at` on #__cbx_agent_connection: when the customer gave the agent its name (on the consent
 *    card or on the AI agents page). NULL = it still carries its default name, and the page asks for one.
 * 3. #__cbx_agent_handoff: the links an agent makes for its person (cbx_shop_get_handoff_link). Only a
 *    hash of the link's secret is kept; the row says whose it is, which configuration it opens, which
 *    agent made it and until when it works.
 *
 * Idempotent: guarded by tableExists / tableFieldExists.
 */

defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

// 1. What the agent may do
if (ConfigboxUpdateHelper::tableExists('#__cbx_agent_connection') && ConfigboxUpdateHelper::tableFieldExists('#__cbx_agent_connection', 'permission') == false) {
	$db->setQuery("ALTER TABLE `#__cbx_agent_connection` ADD `permission` VARCHAR(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL AFTER `name`");
	$db->query();
}

// 2. When the customer named it
if (ConfigboxUpdateHelper::tableExists('#__cbx_agent_connection') && ConfigboxUpdateHelper::tableFieldExists('#__cbx_agent_connection', 'named_at') == false) {
	$db->setQuery("ALTER TABLE `#__cbx_agent_connection` ADD `named_at` DATETIME NULL DEFAULT NULL AFTER `permission`");
	$db->query();
}

// 3. The hand-off links
if (ConfigboxUpdateHelper::tableExists('#__cbx_agent_handoff') == false) {
	$db->setQuery("
		CREATE TABLE `#__cbx_agent_handoff` (
			`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
			`token_hash` CHAR(64) NOT NULL,
			`cb_user_id` INT UNSIGNED NOT NULL,
			`cart_position_id` INT UNSIGNED NOT NULL,
			`mode` VARCHAR(16) NOT NULL DEFAULT 'configure',
			`connection_key` VARCHAR(191) NOT NULL DEFAULT '',
			`token_id` INT UNSIGNED NOT NULL DEFAULT 0,
			`agent_name` VARCHAR(100) NOT NULL DEFAULT '',
			`created_at` DATETIME NOT NULL,
			`expires_at` DATETIME NOT NULL,
			`opened_at` DATETIME NULL DEFAULT NULL,
			`open_count` INT UNSIGNED NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uniq_agent_handoff_token` (`token_hash`),
			KEY `idx_agent_handoff_user` (`cb_user_id`),
			KEY `idx_agent_handoff_position` (`cart_position_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();
}
