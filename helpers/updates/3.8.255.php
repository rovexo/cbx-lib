<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * API keys: who made a key and who revoked it (the back office's overview of every key).
 *
 *   created_via         how the key came about: backoffice | cli | customer | system, '' = not recorded
 *                       (back-office and CLI keys made before this migration, and the hourly OAuth
 *                       access tokens of agents and systems, which are sign-ins, not keys)
 *   created_by_user_id  the back-office user (platform user id) who made a `backoffice` key
 *   revoked_at          when it was revoked (UTC); NULL for keys revoked before this migration
 *   revoked_by          store | owner | company_admin, '' = not recorded
 *   revoked_by_user_id  `store`: the back-office user (platform user id); otherwise the customer
 *                       account (cb user id) who revoked it
 *   revoke_reason       what the store wrote when it revoked the key; the owner sees it
 *
 * Fills `created_via` for the keys where it is knowable: a customer key was made in the customer or
 * partner area (issued_by_user_id names the person), a system access's API key by whoever set up the
 * access. Back-office and CLI keys made before today stay empty - nothing recorded who made them,
 * and the overview says so.
 */

$db = KenedoPlatform::getDb();

$columns = array(
	'created_via'        => "VARCHAR(16) NOT NULL DEFAULT ''",
	'created_by_user_id' => "INT UNSIGNED NOT NULL DEFAULT 0",
	'revoked_at'         => "DATETIME NULL DEFAULT NULL",
	'revoked_by'         => "VARCHAR(16) NOT NULL DEFAULT ''",
	'revoked_by_user_id' => "INT UNSIGNED NOT NULL DEFAULT 0",
	'revoke_reason'      => "VARCHAR(500) NOT NULL DEFAULT ''",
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

// What can be known about the keys already there.
$db->setQuery("UPDATE `#__configbox_api_tokens` SET `created_via` = 'customer' WHERE `created_via` = '' AND `kind` = 'customer'");
$db->query();

if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_machine_access', 'api_key_token_id')) {
	$db->setQuery("UPDATE `#__configbox_api_tokens` AS t
		JOIN `#__cbx_machine_access` AS a ON a.`api_key_token_id` = t.`id`
		SET t.`created_via` = 'system'
		WHERE t.`created_via` = ''");
	$db->query();
}

