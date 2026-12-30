<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * Product import jobs.
 *
 * An import runs one product per request so no single request approaches the CDN timeout, which
 * means the state of a multi-product import has to live somewhere between requests. This is that
 * somewhere: the package it is working through, which products are done, and what came of each.
 *
 * The client polls with `token` rather than `id` - the handle travels in URLs and a guessable
 * sequential ID would let one administrator poll another's job.
 *
 * @see ConfigboxProductTransferJobHelper
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_product_import_jobs') == false) {

	$db->setQuery("
	CREATE TABLE `#__configbox_product_import_jobs` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`token` VARCHAR(64) NOT NULL,
		`user_id` INT UNSIGNED NULL DEFAULT NULL,
		`mode` VARCHAR(20) NOT NULL,
		`state` VARCHAR(20) NOT NULL,
		`package_path` VARCHAR(255) NOT NULL,
		`files_dir` VARCHAR(255) NOT NULL,
		`package_name` VARCHAR(255) NOT NULL DEFAULT '',
		`product_ids` TEXT NULL DEFAULT NULL,
		`done_ids` TEXT NULL DEFAULT NULL,
		`resolved_references` MEDIUMTEXT NULL DEFAULT NULL,
		`results` MEDIUMTEXT NULL DEFAULT NULL,
		`error` TEXT NULL DEFAULT NULL,
		`created` DATETIME NOT NULL,
		`modified` DATETIME NOT NULL,
		PRIMARY KEY (`id`),
		UNIQUE KEY `token` (`token`),
		KEY `state_created` (`state`, `created`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
	");

	$db->query();

}
