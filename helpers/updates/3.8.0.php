<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.0 — The API token store, for the REST surface at /cbx-api/v1/.
 *
 * NUMBERED 3.8.0 RATHER THAN THE NEXT FREE 3.7.x ON PURPOSE. Another line of work is filling
 * 3.7.2-3.7.8 with the chat advisor's journal tables, and a migration's filename IS its version -
 * two branches picking the same number is an add/add conflict where the careless resolution silently
 * drops one of them. Stepping to the next minor keeps this out of that sequence entirely rather than
 * racing for the next free slot in it.
 *
 * The task-style endpoints authenticate by SESSION: the admin UI is logged into the host, and
 * `KenedoController::isAuthorized()` asks the host whether that user holds `core.manage`. That works
 * for a browser and for nothing else. A script, a headless storefront or an MCP client over HTTP has
 * no session to present, and giving one a superuser PASSWORD to replay per request - which is what
 * `controllers/testautomation.php` does, correctly, for a test-only endpoint - is not something to
 * put in front of the whole catalog.
 *
 * So: bearer tokens (RFC 6750), one row each.
 *
 * WHAT IS STORED IS A HASH, NOT THE TOKEN. The secret half is shown once, at mint time, and never
 * again - the column holds its SHA-256. A leaked database therefore does not hand over working
 * credentials.
 *
 * SHA-256 rather than password_hash(), deliberately. A password is low-entropy and human-chosen, so
 * it needs a deliberately slow KDF to survive being guessed. These secrets are 32 random bytes from
 * the CSPRNG: there is nothing to guess, and a slow hash on a token verified on EVERY request buys
 * no security while costing real latency. The lookup is by indexed id and the comparison is
 * hash_equals(), so neither a table scan nor a timing side channel is on the table.
 *
 * @see helpers/apitokens.php               minting, verification and revocation
 * @see controllers/apiv1.php               the surface it guards
 * @see docs/technical/com_configbox_entity_api.md
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_api_tokens') == false) {

	// utf8mb4 across the board: a token's NAME is free text a human types ("Martin's laptop",
	// "staging import 🔁") and the rest of the schema moved to utf8mb4 for exactly this reason.
	$query = "
	CREATE TABLE `#__configbox_api_tokens` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`name` VARCHAR(255) NOT NULL DEFAULT '',
		`token_hash` CHAR(64) NOT NULL DEFAULT '',
		`scopes` VARCHAR(255) NOT NULL DEFAULT 'read',
		`created` DATETIME NULL DEFAULT NULL,
		`expires` DATETIME NULL DEFAULT NULL,
		`last_used` DATETIME NULL DEFAULT NULL,
		`revoked` TINYINT(1) NOT NULL DEFAULT '0',
		PRIMARY KEY (`id`),
		KEY `idx_token_hash` (`token_hash`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci";

	$db->setQuery($query);
	$db->query();

}

// Each column guarded on its own, so a table created by an earlier partial run - or by a variant
// platform mid-way through its own schema history - is brought up to date rather than skipped
// wholesale. Migrations are not transactional; half-applied is a state that has to be survivable.
$columns = array(
	'name'       => "ALTER TABLE `#__configbox_api_tokens` ADD `name` VARCHAR(255) NOT NULL DEFAULT ''",
	'token_hash' => "ALTER TABLE `#__configbox_api_tokens` ADD `token_hash` CHAR(64) NOT NULL DEFAULT ''",
	'scopes'     => "ALTER TABLE `#__configbox_api_tokens` ADD `scopes` VARCHAR(255) NOT NULL DEFAULT 'read'",
	'created'    => "ALTER TABLE `#__configbox_api_tokens` ADD `created` DATETIME NULL DEFAULT NULL",
	'expires'    => "ALTER TABLE `#__configbox_api_tokens` ADD `expires` DATETIME NULL DEFAULT NULL",
	'last_used'  => "ALTER TABLE `#__configbox_api_tokens` ADD `last_used` DATETIME NULL DEFAULT NULL",
	'revoked'    => "ALTER TABLE `#__configbox_api_tokens` ADD `revoked` TINYINT(1) NOT NULL DEFAULT '0'",
);

foreach ($columns as $column => $query) {

	if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_api_tokens', $column)) {
		continue;
	}

	$db->setQuery($query);
	$db->query();

}

// The hash index is what keeps verification off a table scan. Guarded separately because a table
// created before this block existed would have the columns but not the key.
if (ConfigboxUpdateHelper::keyExists('#__configbox_api_tokens', 'idx_token_hash') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_api_tokens` ADD KEY `idx_token_hash` (`token_hash`)");
	$db->query();
}
