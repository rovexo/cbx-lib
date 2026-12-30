<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();
/**
 * 3.8.570 - who released a quote's prices, where the back office has users of its own (Magento):
 *
 *   cbx_quote.released_in_back_office  1 when released_by_user_id is a back-office user (Magento's admin user), 0 when it is
 *                                      the platform's account (a customer deciding on the Approvals page, or any user on
 *                                      Joomla and WordPress, where both are one). The names are looked up accordingly
 *                                      (ConfigboxQuotePricing::getReleaserName()).
 *
 * Idempotent: the column is added only when it is missing.
 */
$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_quote', 'released_in_back_office') == false) {
	$db->setQuery("ALTER TABLE `#__cbx_quote` ADD `released_in_back_office` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0 AFTER `released_by_user_id`");
	$db->query();
}
