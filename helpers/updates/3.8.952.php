<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();
/**
 * Whether staff may have personal keys (Settings, next to the switch for their own Claude apps). On, as designed: a
 * personal key never does more than its owner may do.
 */
$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbx_config_admin_assistant')
	&& ConfigboxUpdateHelper::tableFieldExists('#__cbx_config_admin_assistant', 'personal_keys_allowed') == false) {
	$db->setQuery("ALTER TABLE `#__cbx_config_admin_assistant` ADD `personal_keys_allowed` VARCHAR(1) NULL DEFAULT '1'");
	$db->query();
}
