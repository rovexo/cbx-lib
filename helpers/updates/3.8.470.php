<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.470 - "I'm buying as: a private person / a company" (ConfigboxBuyerType, package P of the compliance wave).
 *
 * On the customer (#__cbx_party):
 *   buyer_type             private | company | NULL (not chosen yet - asked at the next checkout)
 *   buyer_company_name     the company name given with "a company" (printed on the billing address)
 *   buyer_type_source      who set it last: checkout, quote, account, staff, store (a store's observer)
 *   buyer_type_changed_at  when (UTC)
 *
 * Frozen on every order and quote (#__cbx_order, #__cbx_quote), so a placed document never changes with the customer:
 *   buyer_type             private | company | NULL (made before this feature: the old guess applies, labelled so)
 *   buyer_type_source      checkout, quote_request, quote, account, company_account, partner, punchout, store_fixed,
 *                          staff, store, correction
 *   buyer_type_note        orders only: the reason a staff member gave when correcting the value
 *
 * No data is written: old documents keep the computed guess (ConfigboxWithdrawal::isConsumerOrder()) - a migration
 * would make a guess look like a choice (Martin, 2026-12-21). All columns nullable. Guarded; can run again.
 */

$db = KenedoPlatform::getDb();

$columns = array(
	'#__cbx_party' => array(
		'buyer_type'            => "VARCHAR(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL",
		'buyer_company_name'    => "VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL",
		'buyer_type_source'     => "VARCHAR(24) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL",
		'buyer_type_changed_at' => "DATETIME NULL DEFAULT NULL",
	),
	'#__cbx_order' => array(
		'buyer_type'        => "VARCHAR(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL",
		'buyer_type_source' => "VARCHAR(24) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL",
		'buyer_type_note'   => "VARCHAR(500) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL",
	),
	'#__cbx_quote' => array(
		'buyer_type'        => "VARCHAR(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL",
		'buyer_type_source' => "VARCHAR(24) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL",
	),
);

foreach ($columns as $table => $fields) {
	if (ConfigboxUpdateHelper::tableExists($table) == false) {
		continue;
	}
	foreach ($fields as $field => $definition) {
		if (ConfigboxUpdateHelper::tableFieldExists($table, $field) == false) {
			$db->setQuery("ALTER TABLE `".$table."` ADD `".$field."` ".$definition);
			$db->query();
		}
	}
}
