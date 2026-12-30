<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * Configuration codes on the documents.
 *
 * 1. Store setting `show_configuration_code` on #__configbox_config: print each line's configuration
 *    code (the product's code pattern filled from the selections) on quotes, orders, invoices and the
 *    order overview in mails. Off (0) for every existing and new install; the demo sample data turns
 *    it on.
 * 2. `configuration_code` on #__cbcheckout_order_positions: the code frozen with the position when the
 *    order record is written, as Commerce 2 freezes it on its quote and order lines (3.8.43) - so a
 *    document prints what was ordered even after the product's pattern changed. NULL for positions
 *    written before, and for products without a pattern.
 *
 * Idempotent: guarded by tableFieldExists.
 */

defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_config') && ConfigboxUpdateHelper::tableFieldExists('#__configbox_config', 'show_configuration_code') == false) {
	// varchar(1) like the table's other yes/no settings - the type Kenedo's boolean property declares.
	$db->setQuery("ALTER TABLE `#__configbox_config` ADD `show_configuration_code` VARCHAR(1) NOT NULL DEFAULT '0'");
	$db->query();
}

if (ConfigboxUpdateHelper::tableExists('#__cbcheckout_order_positions') && ConfigboxUpdateHelper::tableFieldExists('#__cbcheckout_order_positions', 'configuration_code') == false) {
	$db->setQuery("ALTER TABLE `#__cbcheckout_order_positions` ADD `configuration_code` VARCHAR(255) NULL DEFAULT NULL");
	$db->query();
}
