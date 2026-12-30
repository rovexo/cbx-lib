<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * Customer-visible activity for connected AI assistants.
 *
 * A customer can grant an agent standing permission to shop as them (the OAuth flow, 3.8.19), so they
 * need to be able to answer "what has it been doing?" and "make it stop". The token row already
 * carries who/when/what-scopes and a single `last_used`, which answers neither question: one
 * timestamp cannot show a history, and there is nowhere to see what was actually done.
 *
 * One row per tool call, pruned by age and count (see ConfigboxApiActivityHelper), because this grows
 * with agent traffic rather than with the catalog.
 *
 * `token_id` is deliberately NOT a foreign key onto the tokens table: revoking is a flag rather than a
 * delete precisely so the trail survives, and if a token row were ever removed the history of what it
 * did is the last thing that should go with it.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_api_token_activity') == false) {

	$db->setQuery("
		CREATE TABLE `#__configbox_api_token_activity` (
			`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
			`token_id` INT UNSIGNED NOT NULL DEFAULT '0',
			`cb_user_id` INT UNSIGNED NOT NULL DEFAULT '0',
			`occurred` DATETIME DEFAULT NULL,
			`action` VARCHAR(64) NOT NULL DEFAULT '',
			`summary` VARCHAR(255) NOT NULL DEFAULT '',
			`outcome` VARCHAR(16) NOT NULL DEFAULT 'ok',
			PRIMARY KEY (`id`),
			KEY `cb_user_id` (`cb_user_id`, `id`),
			KEY `token_id` (`token_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
	");

	$db->query();
}
