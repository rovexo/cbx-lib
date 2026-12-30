<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.43 - agentic procurement, stages 3-6: mandates and approvals, a catalogue an agent can find,
 * configuration codes that resolve, and PunchOut.
 *
 * Every block is guarded and independent, so the script can be re-run after a partial failure.
 *
 * @see docs/internal/specs/com_configbox_agentic_procurement_spec.md
 */

$db = KenedoPlatform::getDb();

/**
 * Add the columns of $columns (name => "ADD ..." clause) that $table does not have yet, in one ALTER.
 */
$addColumns = function($table, array $columns) use ($db) {

	if (ConfigboxUpdateHelper::tableExists($table) == false) {
		return;
	}

	$missing = array();

	foreach ($columns as $column => $ddl) {
		if (ConfigboxUpdateHelper::tableFieldExists($table, $column) == false) {
			$missing[] = $ddl;
		}
	}

	if ($missing) {
		$db->setQuery("ALTER TABLE `".$table."` ".implode(', ', $missing));
		$db->query();
	}
};

// ----------------------------------------------------------------------------------------------------
// 1. Buying companies: a works_at relationship with a role is a membership, with what the member may order.
// ----------------------------------------------------------------------------------------------------

$addColumns('#__cbx_party_relationship', array(
	'role'                  => "ADD `role` VARCHAR(16) NULL DEFAULT NULL",
	'order_limit_net'       => "ADD `order_limit_net` DECIMAL(20,4) NULL DEFAULT NULL",
	'order_limit_month_net' => "ADD `order_limit_month_net` DECIMAL(20,4) NULL DEFAULT NULL",
));

// ----------------------------------------------------------------------------------------------------
// 2. What a connection may order by itself - on the token, and on everything a token is issued from.
// ----------------------------------------------------------------------------------------------------

$limit = array('order_limit_net' => "ADD `order_limit_net` DECIMAL(20,4) NULL DEFAULT NULL");

$addColumns('#__configbox_api_tokens', $limit);
$addColumns('#__configbox_oauth_auth_codes', $limit);
$addColumns('#__configbox_oauth_refresh_tokens', $limit);

// A machine client: a confidential OAuth client bound to one customer (client_credentials grant).
$addColumns('#__configbox_oauth_clients', array(
	'client_secret_hash' => "ADD `client_secret_hash` CHAR(64) NULL DEFAULT NULL",
	'cb_user_id'         => "ADD `cb_user_id` INT UNSIGNED NULL DEFAULT NULL",
	'scopes'             => "ADD `scopes` VARCHAR(512) NULL DEFAULT NULL",
	'order_limit_net'    => "ADD `order_limit_net` DECIMAL(20,4) NULL DEFAULT NULL",
	'revoked'            => "ADD `revoked` TINYINT(1) NOT NULL DEFAULT 0",
));

// ----------------------------------------------------------------------------------------------------
// 3. A quote that waits for an approval; the cost centre on quotes and orders.
// ----------------------------------------------------------------------------------------------------

$addColumns('#__cbx_quote', array(
	'cost_center'                    => "ADD `cost_center` VARCHAR(64) NULL DEFAULT NULL",
	'approval_status'                => "ADD `approval_status` VARCHAR(16) NULL DEFAULT NULL",
	'approval_reason'                => "ADD `approval_reason` VARCHAR(32) NULL DEFAULT NULL",
	'approval_limit_net'             => "ADD `approval_limit_net` DECIMAL(20,4) NULL DEFAULT NULL",
	'approval_requested_by_party_id' => "ADD `approval_requested_by_party_id` INT UNSIGNED NULL DEFAULT NULL",
	'approval_requested_at'          => "ADD `approval_requested_at` DATETIME NULL DEFAULT NULL",
	'approval_decided_by_party_id'   => "ADD `approval_decided_by_party_id` INT UNSIGNED NULL DEFAULT NULL",
	'approval_decided_at'            => "ADD `approval_decided_at` DATETIME NULL DEFAULT NULL",
	'approval_note'                  => "ADD `approval_note` TEXT NULL",
	'approval_decision_note'         => "ADD `approval_decision_note` TEXT NULL",
));

if (ConfigboxUpdateHelper::tableExists('#__cbx_quote') && ConfigboxUpdateHelper::keyExists('#__cbx_quote', 'idx_approval_status') == false) {
	$db->setQuery("ALTER TABLE `#__cbx_quote` ADD KEY `idx_approval_status` (`approval_status`)");
	$db->query();
}

$addColumns('#__cbx_order', array(
	'cost_center'                  => "ADD `cost_center` VARCHAR(64) NULL DEFAULT NULL",
	'approved_by_party_id'         => "ADD `approved_by_party_id` INT UNSIGNED NULL DEFAULT NULL",
));

// The configuration code of a line, frozen with it, so a code on a document resolves back to what was configured.
$code = array('configuration_code' => "ADD `configuration_code` VARCHAR(255) NULL DEFAULT NULL");

foreach (array('#__cbx_quote_line', '#__cbx_order_line') as $table) {

	$addColumns($table, $code);

	if (ConfigboxUpdateHelper::tableExists($table) && ConfigboxUpdateHelper::keyExists($table, 'idx_configuration_code') == false) {
		$db->setQuery("ALTER TABLE `".$table."` ADD KEY `idx_configuration_code` (`configuration_code`(64))");
		$db->query();
	}
}

// ----------------------------------------------------------------------------------------------------
// 4. What a purchasing system identifies a product by.
// ----------------------------------------------------------------------------------------------------

$addColumns('#__configbox_products', array(
	'gtin'         => "ADD `gtin` VARCHAR(32) NULL DEFAULT NULL",
	'mpn'          => "ADD `mpn` VARCHAR(64) NULL DEFAULT NULL",
	'brand'        => "ADD `brand` VARCHAR(128) NULL DEFAULT NULL",
	'eclass_code'  => "ADD `eclass_code` VARCHAR(32) NULL DEFAULT NULL",
	'unspsc_code'  => "ADD `unspsc_code` VARCHAR(32) NULL DEFAULT NULL",
	'order_unit'   => "ADD `order_unit` VARCHAR(8) NULL DEFAULT NULL",
));

// ----------------------------------------------------------------------------------------------------
// 5. Rate limiting for the endpoints that answer without a login.
// ----------------------------------------------------------------------------------------------------

if (ConfigboxUpdateHelper::tableExists('#__configbox_rate_limits') == false) {
	$db->setQuery("CREATE TABLE `#__configbox_rate_limits` (
		`bucket` VARCHAR(120) NOT NULL,
		`window_start` INT UNSIGNED NOT NULL,
		`hits` INT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (`bucket`, `window_start`),
		KEY `idx_window_start` (`window_start`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();
}

// ----------------------------------------------------------------------------------------------------
// 6. PunchOut: the procurement systems that may open a session, and the sessions they opened.
// ----------------------------------------------------------------------------------------------------

if (ConfigboxUpdateHelper::tableExists('#__cbx_punchout_account') == false) {
	$db->setQuery("CREATE TABLE `#__cbx_punchout_account` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`title` VARCHAR(255) NOT NULL DEFAULT '',
		`protocol` VARCHAR(8) NOT NULL DEFAULT 'oci',
		`identity` VARCHAR(190) NOT NULL DEFAULT '',
		`secret_hash` CHAR(64) NOT NULL DEFAULT '',
		`cb_user_id` INT UNSIGNED NOT NULL DEFAULT 0,
		`published` TINYINT(1) NOT NULL DEFAULT 1,
		`last_used` DATETIME NULL DEFAULT NULL,
		`created_at` DATETIME NULL DEFAULT NULL,
		`updated_at` DATETIME NULL DEFAULT NULL,
		PRIMARY KEY (`id`),
		UNIQUE KEY `uniq_protocol_identity` (`protocol`, `identity`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();
}

if (ConfigboxUpdateHelper::tableExists('#__cbx_punchout_session') == false) {
	$db->setQuery("CREATE TABLE `#__cbx_punchout_session` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`account_id` INT UNSIGNED NOT NULL,
		`token_hash` CHAR(64) NOT NULL DEFAULT '',
		`protocol` VARCHAR(8) NOT NULL DEFAULT 'oci',
		`cb_user_id` INT UNSIGNED NOT NULL DEFAULT 0,
		`return_url` VARCHAR(2000) NOT NULL DEFAULT '',
		`return_target` VARCHAR(64) NOT NULL DEFAULT '',
		`buyer_cookie` VARCHAR(255) NOT NULL DEFAULT '',
		`created_at` DATETIME NULL DEFAULT NULL,
		`expires_at` DATETIME NULL DEFAULT NULL,
		`started_at` DATETIME NULL DEFAULT NULL,
		`returned_at` DATETIME NULL DEFAULT NULL,
		PRIMARY KEY (`id`),
		KEY `idx_token_hash` (`token_hash`),
		KEY `idx_account` (`account_id`),
		CONSTRAINT `fk_cbx_punchout_session_account` FOREIGN KEY (`account_id`) REFERENCES `#__cbx_punchout_account` (`id`) ON DELETE CASCADE
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();
}
