<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();
/**
 * 3.8.870 - the size of a configured product, for shipping (Rovexo\CbxCore\Sales\Shipping\Parcels).
 *
 * - Settings: `dimensionunits`, the unit every size in the store is given in (cm).
 * - Products: `size_length`, `size_width`, `size_height`, and how pieces are packed: `parcel_pieces` (pieces in one
 *   parcel), `parcel_padding` (packaging on every side), `parcel_weight` (what the packaging weighs).
 * - Answers: the same three sides, or a calculation for each (`size_length_calc` ...).
 * - Questions: a calculation for each side, for questions without answers.
 * - Answers and questions: `size_mode` - the sides are added to the product's ('adds'), or the piece is at least that
 *   large ('at_least').
 *
 * Nothing changes for a store until sizes are entered. Can run again: columns and keys are added only where missing.
 *
 * (Numbered against every branch and worktree on 2026-12-26: the highest was 3.8.840.)
 */

$db = KenedoPlatform::getDb();

$text = "CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci";
$side = "DECIMAL(20,4) NOT NULL DEFAULT 0";
$calc = "INT UNSIGNED NULL DEFAULT NULL";
$mode = "VARCHAR(16) ".$text." NOT NULL DEFAULT 'adds'";

$tables = array(
	'#__cbx_config' => array(
		'dimensionunits' => "VARCHAR(16) ".$text." NOT NULL DEFAULT 'cm'",
	),
	'#__cbx_products' => array(
		'size_length' => $side, 'size_width' => $side, 'size_height' => $side,
		'parcel_pieces' => "INT UNSIGNED NOT NULL DEFAULT 1", 'parcel_padding' => $side, 'parcel_weight' => $side,
	),
	'#__cbx_answers' => array(
		'size_mode' => $mode,
		'size_length' => $side, 'size_width' => $side, 'size_height' => $side,
		'size_length_calc' => $calc, 'size_width_calc' => $calc, 'size_height_calc' => $calc,
	),
	'#__cbx_questions' => array(
		'size_mode' => $mode,
		'size_length_calc' => $calc, 'size_width_calc' => $calc, 'size_height_calc' => $calc,
	),
);

// One ALTER per table
foreach ($tables as $table => $columns) {
	$add = array();
	foreach ($columns as $name => $definition) {
		if (ConfigboxUpdateHelper::tableFieldExists($table, $name) == false) {
			$add[] = "ADD `".$name."` ".$definition;
		}
	}
	if ($add) {
		$db->setQuery("ALTER TABLE `".$table."` ".implode(', ', $add));
		$db->query();
	}
}

// As the key of the weight calculation; the back office refuses to delete a calculation in use (CalculationsModel)
foreach (array('#__cbx_answers', '#__cbx_questions') as $table) {
	$add = array();
	foreach (array('size_length_calc', 'size_width_calc', 'size_height_calc') as $name) {
		if (ConfigboxUpdateHelper::getFkConstraintName($table, $name) == '') {
			$add[] = "ADD FOREIGN KEY (`".$name."`) REFERENCES `#__cbx_calculations` (`id`) ON DELETE SET NULL ON UPDATE CASCADE";
		}
	}
	if ($add) {
		$db->setQuery("ALTER TABLE `".$table."` ".implode(', ', $add));
		$db->query();
	}
}

// Products, prices and settings are remembered with their columns
ConfigboxCacheHelper::purgeCache();
