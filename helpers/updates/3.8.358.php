<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.358 - how a classic order's tax is rounded (ConfigboxOrderTaxRounding).
 *
 *   #__cbcheckout_order_records.tax_rounding  'line'  the tax of a position's whole quantity, rounded once -
 *                                                     every order made from this version on
 *                                             NULL    made before: the tax of one piece, rounded, times the
 *                                                     quantity. Those orders keep every amount they had
 *                                             'piece' a checkout of a quotation sent before: that rule, too
 *
 * One nullable column; no data is touched. Guarded; can run again.
 *
 * @see docs/technical/com_configbox_tax_treatment.md
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbcheckout_order_records') && ConfigboxUpdateHelper::tableFieldExists('#__cbcheckout_order_records', 'tax_rounding') == false) {
	$db->setQuery("ALTER TABLE `#__cbcheckout_order_records` ADD COLUMN `tax_rounding` VARCHAR(8) CHARACTER SET ".ConfigboxUpdateHelper::TARGET_CHARSET." COLLATE ".ConfigboxUpdateHelper::TARGET_COLLATION." NULL DEFAULT NULL AFTER `tax_treatment`");
	$db->query();
}
