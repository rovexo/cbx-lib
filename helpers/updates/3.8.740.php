<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();
/**
 * 3.8.740 - geolocation services (Settings > IP Geolocation tracking):
 *
 *   configbox_config.geolocation_settings   the settings of the services besides MaxMind's account (ini lines <service>.<setting>, secrets
 *                                           encrypted - ConfigboxProviderSettings)
 *   configbox_config.maxmind_license_key    64 -> 255 characters: the key is stored encrypted from its next save on
 *   configbox_states.fips_number            Mississippi had Kansas' code 20 since the first list of states; it is 28.
 *                                           A visitor from either state got one of the two by chance. Only the value we
 *                                           delivered is corrected.
 *
 * Idempotent.
 */
$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_config')) {

	if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_config', 'geolocation_settings') == false) {
		$db->setQuery("ALTER TABLE `#__configbox_config` ADD `geolocation_settings` MEDIUMTEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL");
		$db->query();
	}

	if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_config', 'maxmind_license_key')) {
		$db->setQuery("ALTER TABLE `#__configbox_config` MODIFY `maxmind_license_key` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT ''");
		$db->query();
	}
}

if (ConfigboxUpdateHelper::tableExists('#__configbox_states')) {
	$db->setQuery("UPDATE `#__configbox_states` SET `fips_number` = '28' WHERE `iso_code` = 'US-MS' AND `fips_number` = '20'");
	$db->query();
}
