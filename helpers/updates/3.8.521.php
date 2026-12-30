<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();
/**
 * 3.8.521 - Store information gets the company's legal name (shopcompanyname: invoices, the seller block of
 * order e-mails and documents, e-invoices - the store's name where it is empty) and an address for the store's
 * copies of new orders and quote requests (shopemailcopies: the store's e-mail address where it is empty). The
 * setup assistant's Your business asks both.
 *
 * Idempotent: each column is added only when it is missing.
 */
$db = KenedoPlatform::getDb();

$columns = array(
	'shopcompanyname' => "VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL AFTER `shopname`",
	'shopemailcopies' => "VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL AFTER `shopemailsales`",
);

foreach ($columns as $column => $definition) {
	if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_shopdata', $column) == false) {
		$db->setQuery("ALTER TABLE `#__configbox_shopdata` ADD `".$column."` ".$definition);
		$db->query();
	}
}
