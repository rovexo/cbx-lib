<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.359 - in the Commerce checkout, an order paid online exists only once the money is in.
 *
 *   #__cbx_order.awaiting_payment   1 while the order is provisional: the checkout froze the cart for an online
 *                                   payment that has not succeeded yet. Nobody sees such a row (no list, count,
 *                                   API answer or number); a paid outcome turns it into the order
 *                                   (ConfigboxCommerce2Provisional). 0 for every order there is today.
 *   #__cbx_order.checkout_state     JSON the provisional order needs: the cart it came from, the nonce of its
 *                                   cancel link, the cart's fingerprint when the customer pressed Pay.
 *   #__configbox_groups.order_on_account
 *                                   1: company accounts of this customer group order without paying first - the
 *                                   order is placed at once and invoiced (ConfigboxBuyingOptions::ordersOnAccount()).
 *                                   0 (the default) for every group there is.
 *
 * Nothing changes for existing orders. Guarded; can run again.
 */

$db = KenedoPlatform::getDb();

$text = "CHARACTER SET ".ConfigboxUpdateHelper::TARGET_CHARSET." COLLATE ".ConfigboxUpdateHelper::TARGET_COLLATION;

if (ConfigboxUpdateHelper::tableExists('#__cbx_order')) {

	if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_order', 'awaiting_payment') == false) {
		$db->setQuery("ALTER TABLE `#__cbx_order`
			ADD `awaiting_payment` TINYINT UNSIGNED NOT NULL DEFAULT 0,
			ADD `checkout_state` LONGTEXT ".$text." NULL DEFAULT NULL,
			ADD KEY `idx_order_awaiting_payment` (`awaiting_payment`)");
		$db->query();
	}
	elseif (ConfigboxUpdateHelper::tableFieldExists('#__cbx_order', 'checkout_state') == false) {
		$db->setQuery("ALTER TABLE `#__cbx_order` ADD `checkout_state` LONGTEXT ".$text." NULL DEFAULT NULL");
		$db->query();
	}

	if (ConfigboxUpdateHelper::keyExists('#__cbx_order', 'idx_order_awaiting_payment') == false) {
		$db->setQuery("ALTER TABLE `#__cbx_order` ADD KEY `idx_order_awaiting_payment` (`awaiting_payment`)");
		$db->query();
	}
}

if (ConfigboxUpdateHelper::tableExists('#__configbox_groups') && ConfigboxUpdateHelper::tableFieldExists('#__configbox_groups', 'order_on_account') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_groups` ADD `order_on_account` TINYINT UNSIGNED NOT NULL DEFAULT 0");
	$db->query();
}
