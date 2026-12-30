<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.368 - the settings screens' second round: display fine-tuning of the configurator, the price
 * bar, the product lists and the gallery.
 *
 *   #__configbox_questions.answer_layout        grid | row | compact | pictures (radio buttons and pictures).
 *                                               'grid' is how every question looked before.
 *   #__configbox_questions.textarea_rows        lines a multi-line text field shows; NULL keeps its height.
 *   #__configbox_config.answer_price_display    full | surcharge - what an answer's price says.
 *   #__configbox_config.pricebar_sticky         the price bar stays at the bottom of the screen (1, as before).
 *   #__configbox_config.pricebar_second_line    the small line under the bar's price (1, as before).
 *   #__configbox_config.pricebar_summary_link   "View selections" in the bar on phones (1, as before).
 *   #__configbox_config.product_list_sort_price "Price, low to high" among a list's sort choices (1, as before).
 *   #__configbox_config.product_list_sort_name  "Name" among a list's sort choices (1, as before).
 *   #__configbox_config.product_list_chip_order name | ordering - the order of a list's category chips.
 *   #__configbox_lists.ordering                 the lists' own order, for the chips.
 *   #__configbox_products.gallery_ratio         4-3 | 1-1 | 3-2 | 16-9 - the shape of the gallery's pictures.
 *
 * Nothing changes for a store after the update. Guarded; can run again.
 *
 * (Numbered against every branch on 2026-12-18: 3.8.362-367 are reserved for other work.)
 */

$db = KenedoPlatform::getDb();

$text = "CHARACTER SET ".ConfigboxUpdateHelper::TARGET_CHARSET." COLLATE ".ConfigboxUpdateHelper::TARGET_COLLATION;

$columns = array(
	array('#__configbox_questions', 'answer_layout', "VARCHAR(16) ".$text." NOT NULL DEFAULT 'grid'"),
	array('#__configbox_questions', 'textarea_rows', "TINYINT UNSIGNED NULL DEFAULT NULL"),
	array('#__configbox_config', 'answer_price_display', "VARCHAR(16) ".$text." NOT NULL DEFAULT 'full'"),
	array('#__configbox_config', 'pricebar_sticky', "VARCHAR(1) ".$text." NOT NULL DEFAULT '1'"),
	array('#__configbox_config', 'pricebar_second_line', "VARCHAR(1) ".$text." NOT NULL DEFAULT '1'"),
	array('#__configbox_config', 'pricebar_summary_link', "VARCHAR(1) ".$text." NOT NULL DEFAULT '1'"),
	array('#__configbox_config', 'product_list_sort_price', "VARCHAR(1) ".$text." NOT NULL DEFAULT '1'"),
	array('#__configbox_config', 'product_list_sort_name', "VARCHAR(1) ".$text." NOT NULL DEFAULT '1'"),
	array('#__configbox_config', 'product_list_chip_order', "VARCHAR(16) ".$text." NOT NULL DEFAULT 'name'"),
	array('#__configbox_lists', 'ordering', "INT NOT NULL DEFAULT 0"),
	array('#__configbox_products', 'gallery_ratio', "VARCHAR(8) ".$text." NOT NULL DEFAULT '4-3'"),
);

foreach ($columns as $column) {
	list($table, $name, $definition) = $column;
	if (ConfigboxUpdateHelper::tableExists($table) && ConfigboxUpdateHelper::tableFieldExists($table, $name) == false) {
		$db->setQuery("ALTER TABLE `".$table."` ADD `".$name."` ".$definition);
		$db->query();
	}
}

// The lists' own order starts as their order by id, so "the lists' own order" means something at once
if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_lists', 'ordering')) {
	$db->setQuery("SELECT COUNT(*) FROM `#__configbox_lists` WHERE `ordering` <> 0");
	if ((int) $db->loadResult() === 0) {
		$db->setQuery("UPDATE `#__configbox_lists` SET `ordering` = `id`");
		$db->query();
	}
}

// The records and the settings are cached with their columns
ConfigboxCacheHelper::purgeCache();
