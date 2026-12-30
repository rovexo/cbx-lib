<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.330 - an entered 0 % on a state, county or city is a real tax rate; an empty field is no rate.
 *
 * #__configbox_tax_class_rates.tax_rate becomes NULL-able, NULL being "no rate of its own". Until now an
 * empty field with a tax code next to it, a 0 somebody typed and a place saved through the API were all
 * stored as 0.00, and a 0.00 below the country was ignored: the broader place's rate applied. Every such
 * 0.00 becomes NULL here, so no place turns tax-free by this update. A country's 0.00 always counted as a
 * rate and stays one.
 *
 * THE CONVERSION MUST HAPPEN ONCE. Afterwards a 0.00 on a state is something the store entered, and a
 * second run would take it away. The column's default is the marker: it becomes NULL only after the rows
 * are converted, and taxRatesTellEmptyFromZero() reads exactly that. A run that breaks off in between
 * starts over with nothing lost, and the store keeps the old reading until then.
 *
 * #__cbcheckout_order_tax_class_rates (the rates frozen with each classic order) can hold NULL as well, and
 * `most_specific_wins` says by which rule an order's rates are read: 1 - the most specific place's rate,
 * as everywhere else - on orders from now on; 0 on the orders already there, whose totals are worked out
 * from these rows on every view and must stay what they were (state rate plus county and city).
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_tax_class_rates') && ConfigboxUpdateHelper::taxRatesTellEmptyFromZero() == false) {

	$db->setQuery("ALTER TABLE `#__configbox_tax_class_rates` MODIFY `tax_rate` DECIMAL(4,2) UNSIGNED NULL DEFAULT '0.00'");
	$db->query();

	$db->setQuery("UPDATE `#__configbox_tax_class_rates` SET `tax_rate` = NULL WHERE `tax_rate` = 0 AND `country_id` IS NULL");
	$db->query();

	$db->setQuery("ALTER TABLE `#__configbox_tax_class_rates` MODIFY `tax_rate` DECIMAL(4,2) UNSIGNED NULL DEFAULT NULL");
	$db->query();

}

if (ConfigboxUpdateHelper::tableExists('#__cbcheckout_order_tax_class_rates') && ConfigboxUpdateHelper::tableFieldExists('#__cbcheckout_order_tax_class_rates', 'most_specific_wins') == false) {
	$db->setQuery("
		ALTER TABLE `#__cbcheckout_order_tax_class_rates`
		MODIFY `tax_rate` DECIMAL(4,2) UNSIGNED NULL DEFAULT NULL,
		ADD `most_specific_wins` TINYINT UNSIGNED NOT NULL DEFAULT 0
	");
	$db->query();
}

ConfigboxCacheHelper::purgeCache();
