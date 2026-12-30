<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.374 - a payment has a random part for its idempotency keys (Commerce2PaymentService::getRequestKey()).
 *
 *   #__cbx_payment.request_key   random, made with the row. NULL: a payment from before this version, whose keys stay as
 *                                they were sent, so that a repeated capture or refund is still recognised.
 *
 * The payment's id alone would not do: two stores on one provider account (or a copy or restored backup of a store) reach
 * the same id, and the provider would take the second one's payment for a repetition of the first one's. Guarded; can run again.
 *
 * (Numbered against every branch on 2026-12-19.)
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbx_payment') && ConfigboxUpdateHelper::tableFieldExists('#__cbx_payment', 'request_key') == false) {
	$db->setQuery("ALTER TABLE `#__cbx_payment` ADD `request_key` VARCHAR(32) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL");
	$db->query();
}
