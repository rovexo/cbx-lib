<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.600 - an administrator's own Claude app works in the back office (ConfigboxAssistantApp):
 *
 *   #__cbx_assistant_app          one row per connected app and administrator. Holds hashes of its tokens, never the
 *                                 tokens. It names no permissions: they are the administrator's, asked on every call.
 *   #__cbx_assistant_app_request  a sign-in on its way: what the app asked for, and the code it gets after "Connect".
 *   #__cbx_assistant_tab          the open tabs of an administrator (back office, builder): what each shows, and how far
 *                                 it has carried out what the app asked (ConfigboxAssistantTabs).
 *   #__configbox_chat_events.created_at   when a step was journalled: a browser tab that slept does not run old steps.
 *   ai_admin_apps_allowed         Settings > AI Backend Assistant: whether administrators may connect their app.
 *
 * Guarded; can run again.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbx_assistant_app') == false) {
	$db->setQuery("
		CREATE TABLE `#__cbx_assistant_app` (
			`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
			`user_id` INT UNSIGNED NOT NULL,
			`client_id` VARCHAR(80) NOT NULL,
			`client_name` VARCHAR(120) NOT NULL DEFAULT '',
			`access_hash` CHAR(64) NULL DEFAULT NULL,
			`access_expires_at` DATETIME NULL DEFAULT NULL,
			`refresh_hash` CHAR(64) NULL DEFAULT NULL,
			`refresh_expires_at` DATETIME NULL DEFAULT NULL,
			`used_refresh_hash` CHAR(64) NULL DEFAULT NULL,
			`conversation_id` INT UNSIGNED NULL DEFAULT NULL,
			`created_at` DATETIME NOT NULL,
			`last_used_at` DATETIME NULL DEFAULT NULL,
			`paused_at` DATETIME NULL DEFAULT NULL,
			`ended_at` DATETIME NULL DEFAULT NULL,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uniq_assistant_app_access` (`access_hash`),
			KEY `idx_assistant_app_refresh` (`refresh_hash`),
			KEY `idx_assistant_app_used_refresh` (`used_refresh_hash`),
			KEY `idx_assistant_app_user` (`user_id`, `ended_at`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();
}

if (ConfigboxUpdateHelper::tableExists('#__cbx_assistant_app_request') == false) {
	$db->setQuery("
		CREATE TABLE `#__cbx_assistant_app_request` (
			`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
			`request_hash` CHAR(64) NOT NULL,
			`request` TEXT NOT NULL,
			`code_hash` CHAR(64) NULL DEFAULT NULL,
			`user_id` INT UNSIGNED NULL DEFAULT NULL,
			`expires_at` DATETIME NOT NULL,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uniq_assistant_app_request` (`request_hash`),
			UNIQUE KEY `uniq_assistant_app_code` (`code_hash`),
			KEY `idx_assistant_app_request_expiry` (`expires_at`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();
}

if (ConfigboxUpdateHelper::tableExists('#__cbx_assistant_tab') == false) {
	$db->setQuery("
		CREATE TABLE `#__cbx_assistant_tab` (
			`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
			`user_id` INT UNSIGNED NOT NULL,
			`tab_key` CHAR(32) NOT NULL,
			`surface` VARCHAR(16) NOT NULL,
			`screen` MEDIUMTEXT NULL,
			`place` TEXT NULL,
			`last_event_id` INT UNSIGNED NOT NULL DEFAULT 0,
			`focused_at` DATETIME(3) NOT NULL,
			`seen_at` DATETIME(3) NOT NULL,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uniq_assistant_tab` (`user_id`, `tab_key`),
			KEY `idx_assistant_tab_seen` (`seen_at`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();
}

if (ConfigboxUpdateHelper::tableExists('#__configbox_chat_events')
	&& ConfigboxUpdateHelper::tableFieldExists('#__configbox_chat_events', 'created_at') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_chat_events` ADD `created_at` DATETIME NULL DEFAULT NULL");
	$db->query();
}

if (ConfigboxUpdateHelper::tableExists('#__configbox_config_admin_assistant')
	&& ConfigboxUpdateHelper::tableFieldExists('#__configbox_config_admin_assistant', 'ai_admin_apps_allowed') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_config_admin_assistant` ADD `ai_admin_apps_allowed` VARCHAR(1) NULL DEFAULT '1'");
	$db->query();
}
