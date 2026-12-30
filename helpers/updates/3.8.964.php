<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();
/**
 * 3.8.964 - the trial of WebMCP: the assistant in the visitor's own browser works on the configurator page.
 *
 *   cbx_config_storefront_mcp.webmcp_enabled       '1' offers the page's tools to the browser. Off by default.
 *   cbx_config_storefront_mcp.webmcp_trial_tokens  The store's own trial tokens of the browsers' makers, one per line.
 *
 * Idempotent: each column is added only when it is missing.
 */
$db = KenedoPlatform::getDb();

$table = '#__cbx_config_storefront_mcp';

$columns = array(
	'webmcp_enabled' => "VARCHAR(1) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT '0'",
	'webmcp_trial_tokens' => "TEXT CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL",
);

if (ConfigboxUpdateHelper::tableExists($table)) {
	foreach ($columns as $column => $definition) {
		if (ConfigboxUpdateHelper::tableFieldExists($table, $column) == false) {
			$db->setQuery("ALTER TABLE `".$table."` ADD `".$column."` ".$definition);
			$db->query();
		}
	}
}
