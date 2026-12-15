<?php
defined('CB_VALID_ENTRY') or die();
/**
 * 3.7.9 — A retention window for the chat journal.
 *
 * The journal stores what visitors typed, and nothing has ever pruned it: an install that runs the
 * advisor accumulates transcripts indefinitely, which is a privacy liability before it is a disk
 * one. The column holds a number of DAYS; 0 keeps everything, which stays the default so an upgrade
 * never silently deletes an existing corpus.
 *
 * Idempotent: guarded on the column, like every other script here.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_config_ai')
	&& ConfigboxUpdateHelper::tableFieldExists('#__configbox_config_ai', 'ai_journal_retention_days') == false) {

	$db->setQuery("ALTER TABLE `#__configbox_config_ai`
		ADD `ai_journal_retention_days` INT UNSIGNED NOT NULL DEFAULT 0");
	$db->query();

}
