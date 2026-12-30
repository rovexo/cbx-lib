<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * The configurator can be for signed-in customers only.
 *
 * One switch on the settings record, `configurator_requires_login`, read by
 * ConfigboxPermissionHelper::canUseConfigurator() and asked by every way into the configurator
 * (the storefront fragment, the configurator page tasks, the Magento add-to-cart). Default '0':
 * nothing changes for an existing store until its admin turns it on.
 *
 * `VARCHAR(1) NOT NULL DEFAULT '0'` is what every boolean on this table is (page_nav_show_tabs and
 * friends) - the settings record is stored whole by the form, so NOT NULL is fine here, unlike
 * the side tables (see 3.8.25).
 *
 * @see ConfigboxPermissionHelper::canUseConfigurator()
 * @see ConfigboxUserHelper::syncWithPlatformUser()
 */

defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_config') == true
	&& ConfigboxUpdateHelper::tableFieldExists('#__configbox_config', 'configurator_requires_login') == false) {

	$db->setQuery("ALTER TABLE `#__configbox_config` ADD `configurator_requires_login` VARCHAR(1) NOT NULL DEFAULT '0'");
	$db->query();

}
