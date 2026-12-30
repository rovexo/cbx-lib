<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.404 - a second tax on any tax rate, and where a line is taxed (ConfigboxTaxRates).
 *
 *  - #__configbox_tax_classes (the class's default rate) and #__configbox_tax_class_rates (a country's, state's,
 *    county's or city's rate) may carry a name for their tax (GST, HST, VAT ... - empty: the store's usual name)
 *    and a second tax: name (PST, QST, RST ...), rate, and whether it is charged on the net plus the first tax
 *    (compounded) instead of on the net. tax2_rate NULL is "no second tax" - every rate stored before stays one tax.
 *  - #__cbcheckout_order_tax_class_rates: the classic order's frozen copy carries the same.
 *  - #__cbx_quote_line / #__cbx_order_line: tax_components - the taxes the line's rate is made of (JSON, NULL for one
 *    tax); taxation_country - the country whose rate the line was taxed at (ISO alpha-2).
 *  - #__cbx_quote_tax_rate / #__cbx_order_tax_rate: taxation_country.
 *
 * Guarded; can run again. Numbered against every branch on 2026-12-21: 3.8.404 - 3.8.409 are compliance package C's.
 */

$db = KenedoPlatform::getDb();

$addColumns = function ($table, array $columns) use ($db) {
	if (ConfigboxUpdateHelper::tableExists($table) == false) {
		return;
	}
	foreach ($columns as $name => $definition) {
		if (ConfigboxUpdateHelper::tableFieldExists($table, $name) == false) {
			$db->setQuery("ALTER TABLE `".$table."` ADD `".$name."` ".$definition);
			$db->query();
		}
	}
};

$text = "CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci";

$addColumns('#__configbox_tax_classes', array(
	'tax_name'      => "VARCHAR(64) ".$text." NULL DEFAULT NULL",
	'tax2_name'     => "VARCHAR(64) ".$text." NULL DEFAULT NULL",
	'tax2_rate'     => "DECIMAL(6,3) UNSIGNED NULL DEFAULT NULL",
	'tax2_compound' => "TINYINT UNSIGNED NOT NULL DEFAULT '0'",
));

$addColumns('#__configbox_tax_class_rates', array(
	'tax_name'      => "VARCHAR(64) ".$text." NULL DEFAULT NULL",
	'tax2_name'     => "VARCHAR(64) ".$text." NULL DEFAULT NULL",
	'tax2_rate'     => "DECIMAL(6,3) UNSIGNED NULL DEFAULT NULL",
	'tax2_compound' => "TINYINT UNSIGNED NOT NULL DEFAULT '0'",
));

$addColumns('#__cbcheckout_order_tax_class_rates', array(
	'tax_name'              => "VARCHAR(64) ".$text." NULL DEFAULT NULL",
	'tax2_name'             => "VARCHAR(64) ".$text." NULL DEFAULT NULL",
	'tax2_rate'             => "DECIMAL(6,3) UNSIGNED NULL DEFAULT NULL",
	'tax2_compound'         => "TINYINT UNSIGNED NOT NULL DEFAULT '0'",
	'default_tax_name'      => "VARCHAR(64) ".$text." NULL DEFAULT NULL",
	'default_tax2_name'     => "VARCHAR(64) ".$text." NULL DEFAULT NULL",
	'default_tax2_rate'     => "DECIMAL(6,3) UNSIGNED NULL DEFAULT NULL",
	'default_tax2_compound' => "TINYINT UNSIGNED NOT NULL DEFAULT '0'",
));

foreach (array('#__cbx_quote_line', '#__cbx_order_line') as $table) {
	$addColumns($table, array(
		'tax_components'   => "TEXT ".$text." NULL DEFAULT NULL",
		'taxation_country' => "CHAR(2) ".$text." NULL DEFAULT NULL",
	));
}

foreach (array('#__cbx_quote_tax_rate', '#__cbx_order_tax_rate') as $table) {
	$addColumns($table, array(
		'taxation_country' => "CHAR(2) ".$text." NULL DEFAULT NULL",
	));
}
