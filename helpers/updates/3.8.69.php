<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * Which sign-in page the storefront uses: the platform's own or ConfigBox's.
 *
 * One setting on the settings record, `login_page` (`configbox` | `platform`), read by
 * ConfigboxLoginHelper::getLoginUrl() - every "please sign in" link and redirect of ConfigBox, the
 * LOGIN_REQUIRED answers of the endpoints, and on Joomla the system plugin that sends visitors of
 * com_users' login page (menu items with a registered-only access level end up there) to ConfigBox's.
 *
 * Every store keeps the page its partner and customer areas already sent people to:
 *  - Joomla, WordPress (and new installs): ConfigBox's page - the areas, the account request and the
 *    agent access page have always linked there. On Joomla it now also takes over com_users' login.
 *  - Magento: the platform's page - the areas already sent customers to Magento's customer login
 *    (KenedoPlatformMagento2::getPlatformLoginLinkTo()).
 *
 * `VARCHAR(16) NOT NULL DEFAULT 'configbox'` like the other choice columns of this table - the
 * settings record is stored whole by the form, so NOT NULL is fine here (see 3.8.39).
 *
 * @see ConfigboxLoginHelper
 */

defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_config') == true
	&& ConfigboxUpdateHelper::tableFieldExists('#__configbox_config', 'login_page') == false) {

	$db->setQuery("ALTER TABLE `#__configbox_config` ADD `login_page` VARCHAR(16) NOT NULL DEFAULT 'configbox'");
	$db->query();

	if (KenedoPlatform::getName() === 'magento2') {
		$db->setQuery("UPDATE `#__configbox_config` SET `login_page` = 'platform'");
		$db->query();
	}

}
