<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * Account requests say what is asked for.
 *
 * Until now every row of `cbx_company_user` that waits for a decision was a request for a sales
 * partner account. A store can now also let companies that buy for themselves ASK for their company
 * account instead of setting it up at once (setting `company_accounts_mode` = `request`), and both
 * kinds of request wait in the same back-office queue. `request_type` tells them apart:
 *
 *   sales_partner    the person asks to sell the store's products on (as before - the default, so
 *                    every existing row keeps its meaning)
 *   direct_customer  the person asks for a company account to buy with
 *
 * @see ConfigboxCommerce2CustomerArea::apply()
 * @see ConfigboxCommerce2Partner::apply()
 */

defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbx_company_user') == true) {

	if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_company_user', 'request_type') == false) {
		$db->setQuery("ALTER TABLE `#__cbx_company_user` ADD `request_type` VARCHAR(16) NOT NULL DEFAULT 'sales_partner' AFTER `status`");
		$db->query();
	}

	if (ConfigboxUpdateHelper::keyExists('#__cbx_company_user', 'idx_company_user_request_type') == false) {
		$db->setQuery("ALTER TABLE `#__cbx_company_user` ADD INDEX `idx_company_user_request_type` (`request_type`)");
		$db->query();
	}

	// The people of a company that buys for itself never asked for a sales partner account.
	if (ConfigboxUpdateHelper::tableExists('#__cbx_company') == true) {
		$db->setQuery("UPDATE `#__cbx_company_user` AS cu
			JOIN `#__cbx_company` AS c ON c.`id` = cu.`company_id`
			SET cu.`request_type` = 'direct_customer'
			WHERE c.`company_type` = 'direct_customer' AND cu.`request_type` != 'direct_customer'");
		$db->query();
	}

}
