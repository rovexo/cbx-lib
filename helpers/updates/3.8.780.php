<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();
/**
 * 3.8.780 - generated visualizations (ConfigboxVisualization, docs/technical/com_configbox_visualization_endpoint.md).
 *
 * - #__configbox_products: who makes the picture of a product with the visualization type `generated` ('store': the
 *   store's own choice in the Settings), and that renderer's settings.
 * - #__configbox_config: the store's choice for all of them, and its settings.
 *
 * No product changes: `generated` is a new value of `visualization_type`. Guarded; can run again. (Numbered against every
 * branch and worktree on 2026-12-24: the highest was 3.8.750.)
 */
$db = KenedoPlatform::getDb();

$columns = array(
	'#__configbox_products' => array(
		'visualization_renderer' => "VARCHAR(64) NOT NULL DEFAULT 'store'",
		'visualization_settings' => 'MEDIUMTEXT NULL',
	),
	'#__configbox_config' => array(
		'visualization_renderer' => "VARCHAR(64) NOT NULL DEFAULT 'endpoint'",
		'visualization_settings' => 'MEDIUMTEXT NULL',
	),
);

foreach ($columns as $table => $definitions) {
	foreach ($definitions as $column => $type) {
		if (ConfigboxUpdateHelper::tableFieldExists($table, $column) == false) {
			$db->setQuery("ALTER TABLE `".$table."` ADD `".$column."` ".$type);
			$db->query();
		}
	}
}
