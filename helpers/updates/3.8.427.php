<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.427 - the One-Stop Shop setting as the approved board has it (Settings › One-Stop Shop):
 *
 *   oss_registered_since   the day the store's OSS registration took effect (#__configbox_config, DATE, NULL = not
 *                          said). Shown in the settings, on the dashboard and in the OSS report; destination-country
 *                          VAT applies to orders from that day on when the store is registered.
 *
 * Guarded; can run again. (Numbered against every branch on 2026-12-21.)
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_config', 'oss_registered_since') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_config` ADD `oss_registered_since` DATE NULL DEFAULT NULL");
	$db->query();
}
