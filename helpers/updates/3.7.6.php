<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * The AI configurator assistant's settings move into the store settings form, in their own group
 * backed by their own table: #__configbox_config_ai.
 *
 * Kenedo's `storeExternally` property option keeps them out of the wide #__configbox_config row -
 * a feature's settings live in the feature's own table, joined in for the form. The API key stops
 * living in a hand-edited JSON file (which no operator could discover, and which one person
 * deleting a directory could take with it).
 *
 * The existing chatadvisor.json is imported once, so an install that was already configured keeps
 * working without anyone re-typing the key.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_config_ai') == false) {

	$db->setQuery("
	CREATE TABLE `#__configbox_config_ai` (
		`config_id` INT UNSIGNED NOT NULL,
		`ai_advisor_enabled` VARCHAR(1) NULL DEFAULT '0',
		`ai_api_key` VARCHAR(255) NULL DEFAULT '',
		`ai_model` VARCHAR(64) NULL DEFAULT 'claude-sonnet-5',
		`ai_max_tokens` INT UNSIGNED NULL DEFAULT 700,
		`ai_persona` VARCHAR(20) NULL DEFAULT 'advisor',
		`ai_greeting` TEXT NULL,
		`ai_house_rules` TEXT NULL,
		`ai_may_add_to_cart` VARCHAR(1) NULL DEFAULT '1',
		`ai_may_drive_page` VARCHAR(1) NULL DEFAULT '1',
		`ai_rate_limit_per_hour` INT UNSIGNED NULL DEFAULT 60,
		`ai_journal_enabled` VARCHAR(1) NULL DEFAULT '1',
		`ai_journal_to_file` VARCHAR(1) NULL DEFAULT '0',
		`ai_auto_analyze` VARCHAR(1) NULL DEFAULT '1',
		PRIMARY KEY (`config_id`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();

}

// One row per config row, so the LEFT JOIN always finds its counterpart.
$db->setQuery("SELECT `id` FROM `#__configbox_config`");
$configIds = $db->loadResultList();

foreach ((array) $configIds as $configId) {

	$db->setQuery("SELECT COUNT(*) FROM `#__configbox_config_ai` WHERE `config_id` = ".(int) $configId);

	if ((int) $db->loadResult() === 0) {
		$db->setQuery("INSERT INTO `#__configbox_config_ai` (`config_id`) VALUES (".(int) $configId.")");
		$db->query();
	}

}

// --- Import the file-based settings once, so a configured install keeps working ------------------

$settingsFile = KenedoPlatform::p()->getDirCustomizationSettings().'/chatadvisor.json';

if (is_file($settingsFile) && count((array) $configIds)) {

	$db->setQuery("SELECT `ai_api_key` FROM `#__configbox_config_ai` WHERE `config_id` = ".(int) $configIds[0]);

	if ((string) $db->loadResult() === '') {

		$decoded = json_decode((string) file_get_contents($settingsFile), true);

		if (is_array($decoded) && !empty($decoded['apiKey'])) {

			$updates = array(
				"`ai_advisor_enabled` = '1'",
				"`ai_api_key` = '".$db->getEscaped((string) $decoded['apiKey'])."'",
			);

			if (!empty($decoded['model'])) {
				$updates[] = "`ai_model` = '".$db->getEscaped((string) $decoded['model'])."'";
			}
			if (!empty($decoded['maxTokens'])) {
				$updates[] = "`ai_max_tokens` = ".(int) $decoded['maxTokens'];
			}
			if (!empty($decoded['persona'])) {
				$updates[] = "`ai_persona` = '".$db->getEscaped((string) $decoded['persona'])."'";
			}

			$db->setQuery("UPDATE `#__configbox_config_ai` SET ".implode(', ', $updates)." WHERE `config_id` = ".(int) $configIds[0]);
			$db->query();

			KLog::log('Imported the chat advisor settings from chatadvisor.json into the store settings. The file is no longer read and can be deleted.', 'upgrade_errors');

		}

	}

}
