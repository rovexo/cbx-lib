<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * A regional sales manager can be linked to a back-office user.
 *
 * `platform_user_id` is the id of the HOST's back-office user who is this manager: a Joomla user
 * id, a WordPress user id, a Magento ADMIN user id (not a Magento customer - that is another user
 * store). Empty for a manager who is a contact only. A back-office user is at most one manager,
 * hence the unique key (MySQL keeps any number of NULLs in one).
 *
 * The link is what narrows the Commerce screens to the manager's own sales partners - see
 * ConfigboxCommerce2ManagerScope and docs/technical/com_configbox_regional_manager_scope.md.
 * No foreign key: the user table is the host's.
 */

defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbx_regional_sales_manager') == true) {

	if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_regional_sales_manager', 'platform_user_id') == false) {
		$db->setQuery("ALTER TABLE `#__cbx_regional_sales_manager` ADD `platform_user_id` INT UNSIGNED NULL DEFAULT NULL AFTER `id`");
		$db->query();
	}

	if (ConfigboxUpdateHelper::keyExists('#__cbx_regional_sales_manager', 'uniq_regional_sales_manager_user') == false) {
		$db->setQuery("ALTER TABLE `#__cbx_regional_sales_manager` ADD UNIQUE KEY `uniq_regional_sales_manager_user` (`platform_user_id`)");
		$db->query();
	}

}
