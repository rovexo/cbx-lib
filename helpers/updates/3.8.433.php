<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.433 - Store information: the store's registration number for a tax outside the EU VAT, e.g. its GST/HST number
 * in Canada (#__configbox_shopdata.shoptaxregno). An invoice prints it beside that tax: "GST 5 % on 2,380.00 (GST no.
 * 123456789 RT0001)" (compliance boards, Tax storefront). Empty by default: nothing changes for a store that has none.
 *
 * Guarded; can run again.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_shopdata') && !ConfigboxUpdateHelper::tableFieldExists('#__configbox_shopdata', 'shoptaxregno')) {
	$db->setQuery("ALTER TABLE `#__configbox_shopdata` ADD `shoptaxregno` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL AFTER `shopuid`");
	$db->query();
}
