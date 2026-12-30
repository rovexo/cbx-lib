<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.326 - settings for the storefront design's list, product and configurator pages.
 *
 *   #__configbox_config.storefront_color_scheme  host | light | dark | device (ConfigboxStorefrontSchemeHelper).
 *                                                'host' is what every storefront did before.
 *   #__configbox_config.product_list_page_size   cards per page of a product list; 12 was the fixed number.
 *   #__configbox_products.show_buy_as_shown      "Buy" beside "Configure" for a configurable product. 1:
 *                                                it keeps following "Show buy button" alone, as before.
 *   #__configbox_lists.featured_product_id       the product shown large above a list's cards; NULL for none.
 *
 * Nothing changes for a store after the update. Guarded; can run again.
 */

$db = KenedoPlatform::getDb();

$text = "CHARACTER SET ".ConfigboxUpdateHelper::TARGET_CHARSET." COLLATE ".ConfigboxUpdateHelper::TARGET_COLLATION;

$columns = array(
	array('#__configbox_config', 'storefront_color_scheme', "VARCHAR(10) ".$text." NOT NULL DEFAULT 'host'"),
	array('#__configbox_config', 'product_list_page_size', "INT UNSIGNED NOT NULL DEFAULT 12"),
	array('#__configbox_products', 'show_buy_as_shown', "VARCHAR(1) ".$text." NOT NULL DEFAULT '1'"),
	array('#__configbox_lists', 'featured_product_id', "INT UNSIGNED NULL DEFAULT NULL"),
);

foreach ($columns as $column) {
	list($table, $name, $definition) = $column;
	if (ConfigboxUpdateHelper::tableExists($table) && ConfigboxUpdateHelper::tableFieldExists($table, $name) == false) {
		$db->setQuery("ALTER TABLE `".$table."` ADD `".$name."` ".$definition);
		$db->query();
	}
}

// A deleted product takes its place above the cards with it.
if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_lists', 'featured_product_id')
	&& ConfigboxUpdateHelper::getFkConstraintName('#__configbox_lists', 'featured_product_id') == '') {
	$db->setQuery("ALTER TABLE `#__configbox_lists` ADD FOREIGN KEY (`featured_product_id`) REFERENCES `#__configbox_products` (`id`) ON DELETE SET NULL ON UPDATE CASCADE");
	$db->query();
}

// The records and the settings are cached with their columns
ConfigboxCacheHelper::purgeCache();
