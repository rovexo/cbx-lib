<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();
/**
 * When the owner of a personal key was told that it ends (KeyReminders).
 */
$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbx_api_tokens') && ConfigboxUpdateHelper::tableFieldExists('#__cbx_api_tokens', 'end_told_at') == false) {
	$db->setQuery("ALTER TABLE `#__cbx_api_tokens` ADD `end_told_at` DATETIME NULL DEFAULT NULL");
	$db->query();
}
