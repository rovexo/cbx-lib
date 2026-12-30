<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.435 - the record of what a customer accepted keeps the words on the button they ordered with
 * (#__cbx_legal_acceptance.order_button, e.g. "Order with obligation to pay" or "Pay € 112.00"): the button wording is
 * part of what the law asks a shop to prove (Art. 8(2) of Directive 2011/83/EU, § 312j BGB). NULL where there was no
 * button - an AI assistant, an integration, the rows from before this version.
 *
 * Guarded; can run again.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbx_legal_acceptance') && !ConfigboxUpdateHelper::tableFieldExists('#__cbx_legal_acceptance', 'order_button')) {
	$db->setQuery("ALTER TABLE `#__cbx_legal_acceptance` ADD `order_button` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL AFTER `made_to_spec_products`");
	$db->query();
}
