<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * Invoice payment term.
 *
 * Store setting `invoice_payment_days` on #__configbox_config: the days between the invoice date and the
 * due date printed on the invoice of an order that is not paid yet (Settings, Invoicing). 0 for every
 * existing and new install: the invoice asks for payment on receipt, as before it named no term at all.
 *
 * Idempotent: guarded by tableFieldExists.
 */

defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_config') && ConfigboxUpdateHelper::tableFieldExists('#__configbox_config', 'invoice_payment_days') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_config` ADD `invoice_payment_days` INT UNSIGNED NOT NULL DEFAULT '0'");
	$db->query();
}
