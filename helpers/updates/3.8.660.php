<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();
/**
 * 3.8.660 - configuration code generators (ConfigboxConfigurationCodes, docs/customization/com_configbox_configuration_codes.md).
 *
 * - #__configbox_products: which generator makes the product's code ('none' by default) and that generator's settings.
 *   A product that has a pattern keeps its codes: its generator becomes 'pattern'.
 * - #__configbox_cart_positions: the code made for the cart line, what it was made from, and why there is none.
 * - #__cbx_quote_line, #__cbx_order_line, #__cbcheckout_order_positions: why a line has no code, and since when.
 *
 * Codes on existing quotes and orders stay as they are. Guarded; can run again. (Numbered against every branch and
 * worktree on 2026-12-23: the highest was 3.8.650.)
 */
$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_products', 'configuration_code_settings') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_products` ADD `configuration_code_settings` MEDIUMTEXT NULL");
	$db->query();
}

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_products', 'configuration_code_generator') == false) {
	// NULL until the products with a pattern are done: a run that stops in between picks up where it was
	$db->setQuery("ALTER TABLE `#__configbox_products` ADD `configuration_code_generator` VARCHAR(64) NULL");
	$db->query();
}

$db->setQuery("UPDATE `#__configbox_products` SET `configuration_code_generator` = IF(TRIM(`configuration_code_pattern`) <> '', 'pattern', 'none') WHERE `configuration_code_generator` IS NULL");
$db->query();

$db->setQuery("ALTER TABLE `#__configbox_products` MODIFY `configuration_code_generator` VARCHAR(64) NOT NULL DEFAULT 'none'");
$db->query();

$columns = array(
	'#__configbox_cart_positions' => array(
		'configuration_code'            => 'VARCHAR(255) NULL',
		'configuration_code_key'        => 'CHAR(40) NULL',
		'configuration_code_problem'    => 'VARCHAR(500) NULL',
		'configuration_code_problem_at' => 'DATETIME NULL',
	),
	'#__cbx_quote_line' => array(
		'configuration_code_problem'    => 'VARCHAR(500) NULL',
		'configuration_code_problem_at' => 'DATETIME NULL',
	),
	'#__cbx_order_line' => array(
		'configuration_code_problem'    => 'VARCHAR(500) NULL',
		'configuration_code_problem_at' => 'DATETIME NULL',
	),
	'#__cbcheckout_order_positions' => array(
		'configuration_code_problem'    => 'VARCHAR(500) NULL',
		'configuration_code_problem_at' => 'DATETIME NULL',
	),
);

foreach ($columns as $table => $definitions) {

	if (ConfigboxUpdateHelper::tableExists($table) == false) {
		continue;
	}

	foreach ($definitions as $column => $type) {
		if (ConfigboxUpdateHelper::tableFieldExists($table, $column) == false) {
			$db->setQuery("ALTER TABLE `".$table."` ADD `".$column."` ".$type);
			$db->query();
		}
	}
}
