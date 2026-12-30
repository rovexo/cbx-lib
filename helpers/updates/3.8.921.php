<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();
/**
 * 3.8.921 - the setting "Shop address" (`cbx_config`.`site_address`): what the links in e-mails of scheduled jobs start
 * with on Joomla, whose console does not know the site's address. Empty for every store: see Store\SiteAddress.
 *
 * Guarded; can run again.
 */

if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_config', 'site_address') == false) {
	$db = KenedoPlatform::getDb();
	$db->setQuery("ALTER TABLE `#__cbx_config` ADD `site_address` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT ''");
	$db->query();
}
