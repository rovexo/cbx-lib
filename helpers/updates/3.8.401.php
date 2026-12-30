<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.401 - #__cbx_legal_acceptance: what a customer accepted when ordering (ConfigboxLegalAcceptance). One row per
 * document: the order (or the quote an order waits on for an approval, copied to the order it becomes), when, through
 * which channel (storefront, agent, api, classic), in which language, and a hash of each text accepted (terms, privacy
 * notice, withdrawal policy) - the texts change, the hash proves which version it was. Also whether the checkout told
 * the customer that the right of withdrawal does not apply to products made to their specification, and for which.
 *
 * Guarded; can run again. (Numbered against every branch on 2026-12-21.)
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbx_legal_acceptance') == false) {
	$db->setQuery("
		CREATE TABLE `#__cbx_legal_acceptance` (
			`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
			`document_type` VARCHAR(16) NOT NULL DEFAULT 'order',
			`document_id` INT UNSIGNED NOT NULL,
			`party_id` INT UNSIGNED NULL DEFAULT NULL,
			`channel` VARCHAR(16) NOT NULL DEFAULT 'storefront',
			`accepted` TINYINT UNSIGNED NOT NULL DEFAULT 0,
			`accepted_at` DATETIME NOT NULL,
			`language_tag` VARCHAR(10) NOT NULL DEFAULT '',
			`texts_hash` CHAR(64) NOT NULL DEFAULT '',
			`texts` TEXT NULL,
			`made_to_spec_notice` TINYINT UNSIGNED NOT NULL DEFAULT 0,
			`made_to_spec_products` TEXT NULL,
			PRIMARY KEY (`id`),
			KEY `document` (`document_type`, `document_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
	");
	$db->query();
}
