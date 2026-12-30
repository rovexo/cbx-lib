<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * The agent activity log: one table for everything an AI agent did through the MCP endpoint.
 *
 * It REPLACES #__configbox_api_token_activity (3.8.20), which kept one short line per storefront tool
 * call for the customer's account page - no level, no subject, no amount, nothing for the back office,
 * and pruned by row count. The old rows are carried over and the old table is dropped, so there is one
 * record of what agents did and not two.
 *
 * `agent_id` is there for the agent registry that comes later and stays NULL until then; today a row
 * is keyed by the token, the OAuth client and the shop user.
 *
 * The settings: what is recorded (`agent_log_level`, default 2 = changes and commitments), how long it
 * is kept (`agent_activity_retention_days`, which existed - now 0 means forever and the default is 90),
 * and how long the finest level is kept (`agent_log_detail_retention_days`, default 14).
 *
 * @see ConfigboxAgentLogHelper
 * @see docs/technical/com_configbox_agent_activity_log.md
 */

$db = KenedoPlatform::getDb();

// ----------------------------------------------------------------------------------------------------
// 1. The table
// ----------------------------------------------------------------------------------------------------

if (ConfigboxUpdateHelper::tableExists('#__configbox_agent_log') == false) {

	$db->setQuery("
		CREATE TABLE `#__configbox_agent_log` (
			`id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
			`occurred` DATETIME NOT NULL,
			`cb_user_id` INT UNSIGNED NULL DEFAULT NULL,
			`party_id` INT UNSIGNED NULL DEFAULT NULL,
			`user_name` VARCHAR(190) NULL DEFAULT NULL,
			`company_id` INT UNSIGNED NULL DEFAULT NULL,
			`company_name` VARCHAR(190) NULL DEFAULT NULL,
			`token_id` INT UNSIGNED NULL DEFAULT NULL,
			`client_id` VARCHAR(64) NULL DEFAULT NULL,
			`connection_key` VARCHAR(120) NULL DEFAULT NULL,
			`connection_name` VARCHAR(190) NOT NULL DEFAULT '',
			`agent_id` INT UNSIGNED NULL DEFAULT NULL,
			`surface` VARCHAR(16) NOT NULL DEFAULT 'storefront',
			`tool` VARCHAR(96) NOT NULL DEFAULT '',
			`kind` VARCHAR(24) NOT NULL DEFAULT '',
			`level` TINYINT UNSIGNED NOT NULL DEFAULT 2,
			`outcome` VARCHAR(16) NOT NULL DEFAULT 'ok',
			`summary` VARCHAR(500) NOT NULL DEFAULT '',
			`reason` TEXT NULL,
			`subject_type` VARCHAR(24) NULL DEFAULT NULL,
			`subject_id` INT UNSIGNED NULL DEFAULT NULL,
			`subject_label` VARCHAR(190) NULL DEFAULT NULL,
			`amount` DECIMAL(20,4) NULL DEFAULT NULL,
			`currency` VARCHAR(3) NULL DEFAULT NULL,
			`duration_ms` INT UNSIGNED NULL DEFAULT NULL,
			`request_id` VARCHAR(64) NULL DEFAULT NULL,
			`detail` MEDIUMTEXT NULL,
			PRIMARY KEY (`id`),
			KEY `occurred` (`occurred`),
			KEY `user_occurred` (`cb_user_id`, `occurred`),
			KEY `company_occurred` (`company_id`, `occurred`),
			KEY `token_occurred` (`token_id`, `occurred`),
			KEY `client_occurred` (`client_id`, `occurred`),
			KEY `connection_occurred` (`connection_key`, `occurred`),
			KEY `level_occurred` (`level`, `occurred`),
			KEY `outcome_occurred` (`outcome`, `occurred`),
			KEY `kind_occurred` (`kind`, `occurred`),
			KEY `subject` (`subject_type`, `subject_id`),
			KEY `agent` (`agent_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
	");
	$db->query();

}

// ----------------------------------------------------------------------------------------------------
// 2. What the old table holds comes along, then the old table goes.
// ----------------------------------------------------------------------------------------------------

if (ConfigboxUpdateHelper::tableExists('#__configbox_api_token_activity')) {

	// The level and kind each old action gets, from the one map the recorder reads. An action the
	// map does not know (a site's own tool) is carried as a change.
	$tools = array();

	try {
		$tools = ConfigboxAgentLogHelper::getToolMap();
	}
	catch (Throwable $e) {
		$tools = array();
	}

	$db->setQuery("SELECT DISTINCT `action` FROM `#__configbox_api_token_activity`");
	$actions = (array) $db->loadResultList();

	foreach ($actions as $action) {

		$tool = ($action === 'access_revoked') ? 'connection_revoked' : 'cbx_shop_'.$action;
		$level = isset($tools[$tool]) ? (int) $tools[$tool]['level'] : 2;
		$kind = isset($tools[$tool]) ? (string) $tools[$tool]['kind'] : 'other';
		$surface = ($action === 'access_revoked') ? 'account' : 'storefront';

		$db->setPreparedQuery("
			INSERT INTO `#__configbox_agent_log`
				(`occurred`, `cb_user_id`, `token_id`, `client_id`, `connection_key`, `connection_name`, `surface`, `tool`, `kind`, `level`, `outcome`, `summary`)
			SELECT COALESCE(a.`occurred`, UTC_TIMESTAMP()), NULLIF(a.`cb_user_id`, 0), NULLIF(a.`token_id`, 0), NULLIF(t.`client_id`, ''),
				-- The connection as ConfigboxApiTokenHelper::getConnectionKey() names it: client x customer, or the token by itself.
				IF(COALESCE(t.`client_id`, '') <> '', CONCAT('client:', t.`client_id`, '|user:', a.`cb_user_id`), IF(a.`token_id` > 0, CONCAT('token:', a.`token_id`), NULL)),
				COALESCE(t.`name`, ''), ?, ?, ?, ?, a.`outcome`, a.`summary`
			FROM `#__configbox_api_token_activity` AS a
			LEFT JOIN `#__configbox_api_tokens` AS t ON t.`id` = a.`token_id`
			WHERE a.`action` = ?
			ORDER BY a.`id`",
			array($surface, $tool, $kind, $level, $action)
		);
		$db->query();

	}

	$db->setQuery("DROP TABLE `#__configbox_api_token_activity`");
	$db->query();

}

// ----------------------------------------------------------------------------------------------------
// 3. The settings
// ----------------------------------------------------------------------------------------------------

if (ConfigboxUpdateHelper::tableExists('#__configbox_config_storefront_mcp')) {

	if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_config_storefront_mcp', 'agent_log_level') == false) {

		$db->setQuery("ALTER TABLE `#__configbox_config_storefront_mcp`
			ADD `agent_log_level` TINYINT UNSIGNED NOT NULL DEFAULT 2,
			ADD `agent_log_detail_retention_days` INT UNSIGNED NOT NULL DEFAULT 14");
		$db->query();

		// The retention was "at least 1, default 180" and only cut the customer's own list. It now
		// decides how long the store keeps the whole log: 90 days unless somebody chose otherwise.
		// 180 was the untouched default, so those become the new default; any other figure stays.
		$db->setQuery("ALTER TABLE `#__configbox_config_storefront_mcp` MODIFY `agent_activity_retention_days` INT UNSIGNED NOT NULL DEFAULT 90");
		$db->query();

		$db->setQuery("UPDATE `#__configbox_config_storefront_mcp` SET `agent_activity_retention_days` = 90 WHERE `agent_activity_retention_days` = 180");
		$db->query();

	}

}
