<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.420 - #__cbx_legal_text_version: a dated, unchangeable copy of every version of the store's legal texts
 * (ConfigboxLegalTextVersions), per store, text and language - the terms (`terms`), the privacy notice (`privacy`), the
 * withdrawal policy (`withdrawal`), the model withdrawal form (`withdrawalform`) and the delivery information
 * (`deliveryinfo`). A new row is written whenever a text changes; rows are never changed or deleted. An acceptance
 * (#__cbx_legal_acceptance, 3.8.421) names the versions the customer accepted.
 *
 * The texts the store has now become version 1 (source `migration`).
 *
 * Guarded; can run again. (Numbered against every branch on 2026-12-21.)
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbx_legal_text_version') == false) {
	$db->setQuery("
		CREATE TABLE `#__cbx_legal_text_version` (
			`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
			`store_id` INT UNSIGNED NOT NULL DEFAULT 1,
			`text_key` VARCHAR(32) NOT NULL,
			`language_tag` VARCHAR(10) NOT NULL,
			`version_number` INT UNSIGNED NOT NULL DEFAULT 1,
			`content` MEDIUMTEXT NULL,
			`content_hash` CHAR(64) NOT NULL DEFAULT '',
			`created_at` DATETIME NOT NULL,
			`created_by` INT UNSIGNED NULL DEFAULT NULL,
			`created_by_name` VARCHAR(255) NULL DEFAULT NULL,
			`source` VARCHAR(16) NOT NULL DEFAULT 'admin',
			PRIMARY KEY (`id`),
			UNIQUE KEY `text_version` (`store_id`, `text_key`, `language_tag`, `version_number`),
			KEY `text_hash` (`store_id`, `text_key`, `language_tag`, `content_hash`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
	");
	$db->query();
}

// The texts as they stand become version 1 - for the texts that have no version yet
$langTypes = array('terms' => 33, 'privacy' => 160, 'withdrawal' => 35, 'withdrawalform' => 161, 'deliveryinfo' => 162);

foreach ($langTypes as $textKey => $langType) {

	$db->setPreparedQuery("SELECT `key` AS `store_id`, `language_tag`, `text` FROM `#__configbox_strings` WHERE `type` = :type", array('type' => $langType));
	$rows = (array) $db->loadObjectList();

	foreach ($rows as $row) {

		$html = (string) $row->text;
		if (trim(strip_tags($html)) === '') {
			continue;
		}

		$db->setPreparedQuery("SELECT COUNT(*) FROM `#__cbx_legal_text_version` WHERE `store_id` = :store AND `text_key` = :textKey AND `language_tag` = :lang",
			array('store' => (int) $row->store_id, 'textKey' => $textKey, 'lang' => (string) $row->language_tag));
		if ((int) $db->loadResult() > 0) {
			continue;
		}

		$db->setPreparedQuery("INSERT INTO `#__cbx_legal_text_version` (`store_id`, `text_key`, `language_tag`, `version_number`, `content`, `content_hash`, `created_at`, `source`)
			VALUES (:store, :textKey, :lang, 1, :content, :hash, UTC_TIMESTAMP(), 'migration')",
			array('store' => (int) $row->store_id, 'textKey' => $textKey, 'lang' => (string) $row->language_tag, 'content' => $html, 'hash' => hash('sha256', $html)));
		$db->query();
	}
}
