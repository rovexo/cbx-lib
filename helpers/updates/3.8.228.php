<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * #__cbx_punchout_session.host_cart_id: where the host shop has the cart (Magento), the host cart a PunchOut
 * session fills. Magento takes a customer's newest active cart for THEIR cart; a session's cart belongs to
 * the purchasing system's user only, so the module leaves the carts named here out of that, and lets none
 * of them be ordered in the shop. NULL where ConfigBox's own cart is the cart.
 *
 * Idempotent. #__cbx_* is owned by the commerce pack and never in the fresh-install baseline.
 */
defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbx_punchout_session') && ConfigboxUpdateHelper::tableFieldExists('#__cbx_punchout_session', 'host_cart_id') == false) {
	$db->setQuery("ALTER TABLE `#__cbx_punchout_session` ADD `host_cart_id` INT UNSIGNED NULL DEFAULT NULL, ADD KEY `host_cart_id` (`host_cart_id`)");
	$db->query();
}
