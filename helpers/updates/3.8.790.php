<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();
/**
 * 3.8.790 - links to a configuration (ConfigboxConfigurationLinks, docs/customization/com_configbox_configuration_links.md).
 *
 * - #__configbox_configuration_links: the short links. `selections` is what the link opens (the JSON of a link's payload),
 *   NULL once the link has expired: the row then only knows the product, so that the link still leads to it.
 * - #__configbox_config: the configuration in the address bar, the two buttons, and how many days a short link works.
 *
 * Guarded; can run again. (Numbered against every branch and worktree on 2026-12-24: the highest was 3.8.780.)
 */
$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_configuration_links') == false) {
	$db->setQuery("
		CREATE TABLE `#__configbox_configuration_links` (
			`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
			`code` VARCHAR(32) NOT NULL,
			`product_id` INT UNSIGNED NOT NULL,
			`selections` MEDIUMTEXT NULL,
			`content_hash` CHAR(64) NULL,
			`created_at` DATETIME NOT NULL,
			`expires_at` DATETIME NOT NULL,
			`open_count` INT UNSIGNED NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uniq_code` (`code`),
			UNIQUE KEY `uniq_content_hash` (`content_hash`),
			KEY `idx_expires_at` (`expires_at`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();
}

$text = "CHARACTER SET ".ConfigboxUpdateHelper::TARGET_CHARSET." COLLATE ".ConfigboxUpdateHelper::TARGET_COLLATION;

$columns = array(
	'configuration_link_in_url' => "VARCHAR(1) ".$text." NOT NULL DEFAULT '1'",
	'configuration_link_button' => "VARCHAR(1) ".$text." NOT NULL DEFAULT '1'",
	'configuration_short_links' => "VARCHAR(1) ".$text." NOT NULL DEFAULT '1'",
	'configuration_short_link_days' => "SMALLINT UNSIGNED NOT NULL DEFAULT 28",
);

foreach ($columns as $column => $type) {
	if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_config', $column) == false) {
		$db->setQuery("ALTER TABLE `#__configbox_config` ADD `".$column."` ".$type);
		$db->query();
	}
}
