<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.366 - an order says whether it was placed on account.
 *
 *   #__cbx_order.ordered_on_account   1: placed without paying first, an invoice follows (ConfigboxBuyingOptions::
 *                                     ordersOnAccount() said so when it was placed). 0: the buyer chose a payment
 *                                     method. NULL: not recorded - every order placed before this version, and orders
 *                                     placed where the question does not arise (staff, imports). The back office's
 *                                     order page shows the way of payment from it; today's customer group setting is
 *                                     never asked for an order that exists.
 *
 * Nothing changes for existing orders (they stay NULL). Guarded; can run again.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbx_order') && ConfigboxUpdateHelper::tableFieldExists('#__cbx_order', 'ordered_on_account') == false) {
	$db->setQuery("ALTER TABLE `#__cbx_order` ADD `ordered_on_account` TINYINT UNSIGNED NULL DEFAULT NULL");
	$db->query();
}
