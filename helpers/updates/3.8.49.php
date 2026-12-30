<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * Two settings are gone, with what they stored.
 *
 * - "Secure Checkout" routed the checkout over https on a site that otherwise ran on http. Sites run
 *   on https throughout now; links keep the scheme of the request.
 * - "Block Headings" were five translatable headings above the configurator blocks (cart, currencies,
 *   navigation, price overview, visualization), kept in #__configbox_strings as types 70 to 74.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_config', 'securecheckout')) {
	$db->setQuery("ALTER TABLE `#__configbox_config` DROP COLUMN `securecheckout`");
	$db->query();
}

if (ConfigboxUpdateHelper::tableExists('#__configbox_strings')) {
	$db->setQuery("DELETE FROM `#__configbox_strings` WHERE `type` IN (70, 71, 72, 73, 74)");
	$db->query();
}
