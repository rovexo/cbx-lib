<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.320 - the dealer locator (ConfigboxPartnerLocator).
 *
 * A sales partner's place on the storefront's "find a dealer" page:
 *   locator_listed  whether the partner shows on it at all (a store keeps test or dormant partners off it)
 *   logo            its logo (the image property keeps the original and a resized copy next to it)
 *   latitude, longitude  where the pin goes - found from the address, or entered by hand
 *   geo_source      how the coordinates came about: `manual`, `google`, `osm` - a hand-set pair is never
 *                   overwritten by the geocoder
 *   geo_hash        a hash of the address the coordinates were found for: a changed address is looked up again
 *
 * And the geocoder's cache: one row per address or postal code asked about, so a visitor's search for
 * a postal code that was searched before costs no request to the geocoding service.
 *
 * Every column is nullable (a direct customer has none of it). Guarded; can run again.
 */

$db = KenedoPlatform::getDb();

$columns = array(
	'locator_listed' => "TINYINT(1) UNSIGNED NOT NULL DEFAULT 1",
	'logo'           => "VARCHAR(255) NULL DEFAULT NULL",
	'latitude'       => "DECIMAL(9,6) NULL DEFAULT NULL",
	'longitude'      => "DECIMAL(9,6) NULL DEFAULT NULL",
	'geo_source'     => "VARCHAR(16) NULL DEFAULT NULL",
	'geo_hash'       => "CHAR(40) NULL DEFAULT NULL",
);

if (ConfigboxUpdateHelper::tableExists('#__cbx_company')) {
	foreach ($columns as $column => $definition) {
		if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_company', $column) == false) {
			$db->setQuery("ALTER TABLE `#__cbx_company` ADD `".$column."` ".$definition);
			$db->query();
		}
	}
}

if (ConfigboxUpdateHelper::tableExists('#__cbx_geocode_cache') == false) {
	$db->setQuery("
		CREATE TABLE `#__cbx_geocode_cache` (
			`query_hash` CHAR(40) NOT NULL,
			`query` VARCHAR(500) NOT NULL DEFAULT '',
			`provider` VARCHAR(16) NOT NULL DEFAULT '',
			`found` TINYINT(1) UNSIGNED NOT NULL DEFAULT 0,
			`latitude` DECIMAL(9,6) NULL DEFAULT NULL,
			`longitude` DECIMAL(9,6) NULL DEFAULT NULL,
			`country_code` CHAR(2) NULL DEFAULT NULL,
			`postal_code` VARCHAR(32) NULL DEFAULT NULL,
			`place` VARCHAR(255) NULL DEFAULT NULL,
			`created_at` DATETIME NOT NULL,
			PRIMARY KEY (`query_hash`),
			KEY `created_at` (`created_at`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
	");
	$db->query();
}
