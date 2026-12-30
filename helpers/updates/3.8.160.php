<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * Customer API keys: what customers and sales partners issue themselves in their area.
 *
 * They live in the one tokens table (hashed like every other key, verified by the same code) and
 * are told apart by `kind`:
 *
 *   kind               '' = a key the store issued (CLI, back office, OAuth) - as before
 *                      'customer' = issued in the customer or partner area; reaches /cbx-api/v1/my/*
 *                      and the storefront MCP tools only (ConfigboxControllerApiv1 refuses it anywhere
 *                      else, before any scope is looked at)
 *   level              read | configure | quotes | orders - what the key may do, cumulative; the
 *                      scopes are derived from it (ConfigboxCustomerApiKeys::getScopesForLevel)
 *   allowed_ips        optional, comma-separated addresses / CIDR ranges the key is accepted from
 *   issued_by_user_id  who issued it - the holder, or a company admin for a colleague
 */

$db = KenedoPlatform::getDb();

$columns = array(
	'kind'              => "VARCHAR(16) NOT NULL DEFAULT ''",
	'level'             => "VARCHAR(16) NOT NULL DEFAULT ''",
	'allowed_ips'       => "VARCHAR(1024) NOT NULL DEFAULT ''",
	'issued_by_user_id' => "INT UNSIGNED NOT NULL DEFAULT 0",
);

$missing = array();

foreach ($columns as $name => $definition) {
	if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_api_tokens', $name) == false) {
		$missing[] = "ADD `".$name."` ".$definition;
	}
}

// One ALTER for all columns - a table rebuild per column is what makes migrations slow.
if ($missing) {
	$db->setQuery("ALTER TABLE `#__configbox_api_tokens` ".implode(', ', $missing));
	$db->query();
}

if (ConfigboxUpdateHelper::keyExists('#__configbox_api_tokens', 'idx_kind_user') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_api_tokens` ADD KEY `idx_kind_user` (`kind`, `cb_user_id`)");
	$db->query();
}
