<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();
/**
 * 3.8.840 - adding a language to the catalogue with AI (Rovexo\CbxCore\Catalog\Translation).
 *
 * - `cbx_translation_language`: per language that is translated by machine, what was asked for (from which language,
 *   which kinds of texts, the tone) and who does the work: CBX's own AI or an agent of the store.
 * - `cbx_translation_text`: what is known of a text a machine translated: the source it was made from and the
 *   translation it stored, both as a hash. A text in #__cbx_strings that has no row here, or another hash, was
 *   written by a person and is never overwritten. Also who is working on a text at the moment, which translation a person
 *   approved, and which one was sent back to be made again, with what the person wants different.
 * - `cbx_translation_word`: names that stay as they are and terms with a fixed translation.
 *
 * - `ai_translation_model` in the AI settings: the model CBX translates with. Empty is the recommended one.
 *
 * - `cbx_builder_link`.`language_tag`: a link of the storefront builder's kind that opens the shop in a language
 *   customers do not see yet, for checking it.
 *
 * The texts themselves are in #__cbx_strings, as all are. Those of a language that is not active are not shown.
 *
 * Nothing changes for a store until a language is added. Can run again.
 */

$db = KenedoPlatform::getDb();

$end = ") ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

if (ConfigboxUpdateHelper::tableExists('#__cbx_config_ai') && ConfigboxUpdateHelper::tableFieldExists('#__cbx_config_ai', 'ai_translation_model') == false) {
	$db->setQuery("ALTER TABLE `#__cbx_config_ai` ADD `ai_translation_model` VARCHAR(64) NULL DEFAULT ''");
	$db->query();
}

if (ConfigboxUpdateHelper::tableExists('#__cbx_translation_language') == false) {
	$db->setQuery("
	CREATE TABLE `#__cbx_translation_language` (
		`language_tag` VARCHAR(5) NOT NULL,
		`source_tag` VARCHAR(5) NOT NULL,
		`text_groups` VARCHAR(500) NOT NULL DEFAULT '' COMMENT 'Kinds of texts, separated by commas',
		`is_formal` TINYINT UNSIGNED NOT NULL DEFAULT 1,
		`about` TEXT NULL COMMENT 'What the store says about itself to the translator',
		`translator` VARCHAR(16) NOT NULL DEFAULT 'cbx' COMMENT 'cbx: the AI model of the store, agent: an agent of the store over MCP',
		`status` VARCHAR(16) NOT NULL DEFAULT 'ready' COMMENT 'ready, running, paused',
		`message` VARCHAR(500) NOT NULL DEFAULT '' COMMENT 'Why it is paused',
		`created` DATETIME NOT NULL,
		`worked` DATETIME NULL DEFAULT NULL COMMENT 'When the last text came in',
		PRIMARY KEY (`language_tag`)
	".$end);
	$db->query();
}

if (ConfigboxUpdateHelper::tableExists('#__cbx_translation_text') == false) {
	$db->setQuery("
	CREATE TABLE `#__cbx_translation_text` (
		`type` INT UNSIGNED NOT NULL,
		`key` INT UNSIGNED NOT NULL,
		`language_tag` VARCHAR(5) NOT NULL,
		`state` VARCHAR(16) NOT NULL DEFAULT 'open' COMMENT 'open, done, failed',
		`source_tag` VARCHAR(5) NOT NULL DEFAULT '',
		`source_hash` CHAR(40) NOT NULL DEFAULT '',
		`text_hash` CHAR(40) NOT NULL DEFAULT '',
		`approved_hash` CHAR(40) NOT NULL DEFAULT '' COMMENT 'The translation a person approved. Another one is not approved',
		`is_again` TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'A person sent it back',
		`wish` VARCHAR(500) NOT NULL DEFAULT '' COMMENT 'What the person wants different',
		`note` VARCHAR(500) NOT NULL DEFAULT '' COMMENT 'Why a person should look at it',
		`problem` VARCHAR(32) NOT NULL DEFAULT '',
		`attempts` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
		`translated_by` VARCHAR(100) NOT NULL DEFAULT '',
		`translated` DATETIME NULL DEFAULT NULL,
		`claimed_by` VARCHAR(40) NOT NULL DEFAULT '',
		`claimed_hash` CHAR(40) NOT NULL DEFAULT '',
		`claimed_until` INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (`type`, `key`, `language_tag`),
		KEY `language_state` (`language_tag`, `state`)
	".$end);
	$db->query();
}

if (ConfigboxUpdateHelper::tableExists('#__cbx_translation_word') == false) {
	$db->setQuery("
	CREATE TABLE `#__cbx_translation_word` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`word` VARCHAR(190) NOT NULL,
		`stays` TINYINT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'Not translated in any language',
		`translations` TEXT NULL COMMENT 'JSON: language tag => fixed translation',
		PRIMARY KEY (`id`),
		UNIQUE KEY `word` (`word`)
	".$end);
	$db->query();
}

if (ConfigboxUpdateHelper::tableExists('#__cbx_builder_link') && ConfigboxUpdateHelper::tableFieldExists('#__cbx_builder_link', 'language_tag') == false) {
	$db->setQuery("ALTER TABLE `#__cbx_builder_link` ADD `language_tag` VARCHAR(5) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT ''");
	$db->query();
}
