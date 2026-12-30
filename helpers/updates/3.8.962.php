<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();
/**
 * 3.8.962 - who declined a quote request or sent it back, where the back office has users of its own (Magento):
 *
 *   cbx_quote.declined_in_back_office           1 when declined_by_user_id is a back-office user (Magento's admin user),
 *   cbx_quote_revision.declined_in_back_office  0 when it is a website account, NULL for answers from before.
 *
 * The names are looked up accordingly (ConfigboxQuotePricing::getDeclinerName()).
 *
 * Idempotent: each column is added only when it is missing.
 */
$db = KenedoPlatform::getDb();

foreach (array('#__cbx_quote', '#__cbx_quote_revision') as $table) {

	if (ConfigboxUpdateHelper::tableExists($table) == false || ConfigboxUpdateHelper::tableFieldExists($table, 'declined_in_back_office')) {
		continue;
	}

	$db->setQuery("ALTER TABLE `".$table."` ADD `declined_in_back_office` TINYINT(1) UNSIGNED NULL DEFAULT NULL AFTER `declined_by_user_id`");
	$db->query();
}
