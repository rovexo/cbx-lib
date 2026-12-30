<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.376 - the setting "Public address for payment messages" (#__configbox_config.payment_public_address): the scheme,
 * host and base path that take the place of the site's own in the webhook address handed to payment providers
 * (ConfigboxPaymentUrls::publicWebhookUrl()). Empty for every store: the site's own address, as before.
 *
 * Guarded; can run again. (Numbered against every branch on 2026-12-21.)
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_config', 'payment_public_address') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_config` ADD `payment_public_address` VARCHAR(255) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT ''");
	$db->query();
}
