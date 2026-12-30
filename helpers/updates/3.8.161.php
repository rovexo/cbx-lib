<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * Agent commerce protocols: ACP and UCP checkout sessions, verified agent identities, protocol webhooks.
 *
 * 1. #__cbx_agent_checkout: one row per checkout session an AI agent opened through the Agentic
 *    Commerce Protocol (ACP) or the Universal Commerce Protocol (UCP). The session's working state
 *    (line items, buyer, address, purchase order, messages) is JSON in `state`; the cart, quote and
 *    order it became are real ids. Read and written by ConfigboxAgentCommerce only.
 * 2. #__cbx_agent_signature_nonce: the nonces of signed agent requests (RFC 9421 - Visa Trusted Agent
 *    Protocol, Mastercard Agent Pay / Web Bot Auth) seen within their validity, so a captured request
 *    cannot be replayed. Pruned by ConfigboxAgentSignature.
 * 3. #__cbx_agent_key_directory: the public keys of agent key directories (JWKS) fetched from the
 *    addresses the store trusts, cached between requests.
 * 4. `agent_protocol`, `agent_identity`, `agent_verified` on #__configbox_agent_log: which protocol an
 *    entry came through and the agent identity a signature proved (or merely claimed).
 * 5. `payload_format` on #__configbox_webhooks: `cbx` (the store's own envelope, the default), `acp` or `ucp`
 *    (the order events an agent platform expects, signed the way that protocol says).
 *
 * Idempotent: guarded by tableExists / tableFieldExists.
 */

defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbx_agent_checkout') == false) {
	$db->setQuery("
		CREATE TABLE `#__cbx_agent_checkout` (
			`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
			`public_id` VARCHAR(64) NOT NULL,
			`protocol` VARCHAR(8) NOT NULL,
			`protocol_version` VARCHAR(20) NOT NULL DEFAULT '',
			`status` VARCHAR(32) NOT NULL DEFAULT 'not_ready_for_payment',
			`cb_user_id` INT UNSIGNED NULL DEFAULT NULL,
			`party_id` INT UNSIGNED NULL DEFAULT NULL,
			`token_id` INT UNSIGNED NULL DEFAULT NULL,
			`connection_key` VARCHAR(120) NULL DEFAULT NULL,
			`cart_id` INT UNSIGNED NULL DEFAULT NULL,
			`quote_id` INT UNSIGNED NULL DEFAULT NULL,
			`order_id` INT UNSIGNED NULL DEFAULT NULL,
			`currency` VARCHAR(3) NOT NULL DEFAULT '',
			`state` MEDIUMTEXT NULL,
			`agent_identity` VARCHAR(255) NULL DEFAULT NULL,
			`mandates` MEDIUMTEXT NULL,
			`created_at` DATETIME NULL DEFAULT NULL,
			`updated_at` DATETIME NULL DEFAULT NULL,
			`expires_at` DATETIME NULL DEFAULT NULL,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uq_agent_checkout_public_id` (`public_id`),
			KEY `idx_agent_checkout_user` (`cb_user_id`),
			KEY `idx_agent_checkout_quote` (`quote_id`),
			KEY `idx_agent_checkout_order` (`order_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
	");
	$db->query();
}

if (ConfigboxUpdateHelper::tableExists('#__cbx_agent_signature_nonce') == false) {
	$db->setQuery("
		CREATE TABLE `#__cbx_agent_signature_nonce` (
			`nonce_hash` CHAR(64) NOT NULL,
			`seen_at` DATETIME NOT NULL,
			`valid_until` DATETIME NOT NULL,
			PRIMARY KEY (`nonce_hash`),
			KEY `idx_agent_nonce_valid` (`valid_until`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
	");
	$db->query();
}

if (ConfigboxUpdateHelper::tableExists('#__cbx_agent_key_directory') == false) {
	$db->setQuery("
		CREATE TABLE `#__cbx_agent_key_directory` (
			`url_hash` CHAR(64) NOT NULL,
			`url` VARCHAR(1000) NOT NULL,
			`keys_json` MEDIUMTEXT NULL,
			`fetched_at` DATETIME NULL DEFAULT NULL,
			`last_error` VARCHAR(500) NULL DEFAULT NULL,
			PRIMARY KEY (`url_hash`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
	");
	$db->query();
}

if (ConfigboxUpdateHelper::tableExists('#__configbox_agent_log')) {

	if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_agent_log', 'agent_protocol') == false) {
		$db->setQuery("ALTER TABLE `#__configbox_agent_log`
			ADD `agent_protocol` VARCHAR(16) NULL DEFAULT NULL,
			ADD `agent_identity` VARCHAR(255) NULL DEFAULT NULL,
			ADD `agent_verified` TINYINT UNSIGNED NULL DEFAULT NULL");
		$db->query();
	}
}

// Named payload_format, not format: Joomla's request `format` is overwritten on every admin form post.
// A development database that ran an earlier draft of this script has the column as `format`.
if (ConfigboxUpdateHelper::tableExists('#__configbox_webhooks') && ConfigboxUpdateHelper::tableFieldExists('#__configbox_webhooks', 'payload_format') == false) {
	if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_webhooks', 'format')) {
		$db->setQuery("ALTER TABLE `#__configbox_webhooks` CHANGE `format` `payload_format` VARCHAR(16) NOT NULL DEFAULT 'cbx'");
	}
	else {
		$db->setQuery("ALTER TABLE `#__configbox_webhooks` ADD `payload_format` VARCHAR(16) NOT NULL DEFAULT 'cbx'");
	}
	$db->query();
}
