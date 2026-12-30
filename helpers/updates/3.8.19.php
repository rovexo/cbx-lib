<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.19 - the OAuth 2.1 authorization server's storage (Phase 2, Stage 2).
 *
 * ConfigBox becomes its own OAuth 2.1 authorization server so a customer's AI agent can obtain a
 * storefront token by an interactive, consented flow instead of the store minting one by hand. This
 * migration lays the storage. The endpoints, PKCE and the flow live in ConfigboxOauthHelper and
 * controllers/oauth.php.
 *
 * THREE new tables plus TWO columns on the existing token table, and the split is deliberate:
 *
 * - Access tokens reuse `#__configbox_api_tokens`. They are bearer credentials with the same
 *   lifecycle verify() already knows, and cb_user_id (3.8.18) is already there. Two columns are
 *   added: `audience` (the resource the token is FOR - the MCP endpoint - so the server can validate
 *   a token was issued for it, per RFC 8707 / the MCP spec) and `client_id` (which OAuth client
 *   holds it, for the audit trail and revocation).
 *
 * - Authorization codes and refresh tokens get their OWN tables. They are NOT bearer credentials:
 *   a code is single-use and short-lived, a refresh token is long-lived and rotated. Keeping them
 *   out of the api_tokens table means a bug in verify() can never turn a spent code into an access
 *   token. A code is burned with a conditional `UPDATE ... WHERE used = 0` whose affected-row count
 *   is checked (ConfigboxOauthHelper::redeemCode), so two redemptions of one code cannot both win.
 *
 * - Clients are rows too (dynamic client registration, RFC 7591): a public client registers a
 *   redirect_uri and gets a client_id, with no secret (PKCE is the proof instead).
 *
 * Only hashes of secrets are stored, exactly as api_tokens does: code_hash, refresh_hash. The PKCE
 * code_challenge is stored in the clear (it is not a secret - it is a commitment; the verifier is
 * the secret and is never stored).
 *
 * @see helpers/oauth.php   the flow, PKCE, issuance and validation
 * @see controllers/oauth.php  the endpoints
 * @see docs/internal/specs/com_configbox_storefront_mcp_spec.md  §5.2
 */

$db = KenedoPlatform::getDb();

$charset = 'ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci';

// 1. api_tokens gains audience + client_id (for the OAuth-issued access tokens).
if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_api_tokens', 'audience') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_api_tokens` ADD `audience` VARCHAR(255) NOT NULL DEFAULT '' AFTER `cb_user_id`");
	$db->query();
}
if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_api_tokens', 'client_id') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_api_tokens` ADD `client_id` VARCHAR(64) NOT NULL DEFAULT '' AFTER `audience`");
	$db->query();
}

// 2. OAuth clients (dynamic client registration).
if (ConfigboxUpdateHelper::tableExists('#__configbox_oauth_clients') == false) {
	$db->setQuery("
		CREATE TABLE `#__configbox_oauth_clients` (
			`client_id` VARCHAR(64) NOT NULL,
			`client_name` VARCHAR(255) NOT NULL DEFAULT '',
			`redirect_uris` TEXT NOT NULL,
			`created` DATETIME NULL DEFAULT NULL,
			PRIMARY KEY (`client_id`)
		) $charset
	");
	$db->query();
}

// 3. Authorization codes (single-use, short-lived, burned on redemption).
if (ConfigboxUpdateHelper::tableExists('#__configbox_oauth_auth_codes') == false) {
	$db->setQuery("
		CREATE TABLE `#__configbox_oauth_auth_codes` (
			`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
			`code_hash` CHAR(64) NOT NULL DEFAULT '',
			`client_id` VARCHAR(64) NOT NULL DEFAULT '',
			`cb_user_id` INT UNSIGNED NOT NULL DEFAULT 0,
			`redirect_uri` VARCHAR(2000) NOT NULL DEFAULT '',
			`code_challenge` VARCHAR(128) NOT NULL DEFAULT '',
			`scope` VARCHAR(512) NOT NULL DEFAULT '',
			`resource` VARCHAR(255) NOT NULL DEFAULT '',
			`expires` DATETIME NULL DEFAULT NULL,
			`used` TINYINT(1) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			KEY `idx_code_hash` (`code_hash`)
		) $charset
	");
	$db->query();
}

// 4. Refresh tokens (long-lived, rotated on use).
if (ConfigboxUpdateHelper::tableExists('#__configbox_oauth_refresh_tokens') == false) {
	$db->setQuery("
		CREATE TABLE `#__configbox_oauth_refresh_tokens` (
			`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
			`refresh_hash` CHAR(64) NOT NULL DEFAULT '',
			`client_id` VARCHAR(64) NOT NULL DEFAULT '',
			`cb_user_id` INT UNSIGNED NOT NULL DEFAULT 0,
			`scope` VARCHAR(512) NOT NULL DEFAULT '',
			`audience` VARCHAR(255) NOT NULL DEFAULT '',
			`expires` DATETIME NULL DEFAULT NULL,
			`revoked` TINYINT(1) NOT NULL DEFAULT 0,
			PRIMARY KEY (`id`),
			KEY `idx_refresh_hash` (`refresh_hash`)
		) $charset
	");
	$db->query();
}
