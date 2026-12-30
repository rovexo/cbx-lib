<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.225 - Which website group memberships the store gave by itself.
 *
 *   #__cbx_website_group_auto: one row per account and website group that ConfigBox's own placement
 *   (ConfigboxSetupGroups::applyToAccount() at registration and sign-in, ConfigboxGroupBackfill) ADDED -
 *   the account was not in the group before. A membership with a row may be taken away again by the
 *   store when the account's kind changes (a direct customer approved as a sales partner leaves Direct
 *   customers); a membership without one - given by an administrator, or older than this table - is
 *   never touched. An administrator's own add or remove of that group clears the row.
 *
 * Nothing is backfilled: memberships from before this version count as given by hand.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbx_website_group_auto') == false) {
	$db->setQuery("CREATE TABLE `#__cbx_website_group_auto` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`platform_user_id` VARCHAR(64) NOT NULL,
		`group_id` VARCHAR(191) NOT NULL,
		`role` VARCHAR(32) NOT NULL,
		`added_at` DATETIME NOT NULL,
		PRIMARY KEY (`id`),
		UNIQUE KEY `user_group` (`platform_user_id`, `group_id`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();
}
