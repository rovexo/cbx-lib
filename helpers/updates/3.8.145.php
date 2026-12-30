<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * System accesses: purchasing and ERP systems that order without a person (ConfigboxMachineAccess).
 *
 * One row is the request AND, once approved, the access: who asked for it (a company's administrator,
 * a sales partner's person, a customer for themselves), which system it is, what it may do, its limits,
 * the OAuth client it signs in with, an optional PunchOut account, and the status from `pending` to
 * `active` / `declined` / `revoked`. Keeping both on one row is what gives the back office the history.
 *
 * `service_cb_user_id` / `service_party_id`: the account the system shops as. For a company or a sales
 * partner it is an account of its own without a sign-in (a member of the company, with its own role and
 * limits); for a personal access it is the person's own account.
 *
 * Idempotent: guarded by tableExists / keyExists.
 */

defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbx_machine_access') == false) {
	$db->setQuery("
		CREATE TABLE `#__cbx_machine_access` (
			`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
			`kind` VARCHAR(16) NOT NULL DEFAULT 'personal',
			`company_party_id` INT UNSIGNED NULL DEFAULT NULL,
			`owner_cb_user_id` INT UNSIGNED NOT NULL,
			`owner_party_id` INT UNSIGNED NULL DEFAULT NULL,
			`name` VARCHAR(100) NOT NULL,
			`software` VARCHAR(255) NULL DEFAULT NULL,
			`purpose` TEXT NULL,
			`contact_name` VARCHAR(255) NULL DEFAULT NULL,
			`contact_email` VARCHAR(255) NULL DEFAULT NULL,
			`volume` VARCHAR(255) NULL DEFAULT NULL,
			`powers` VARCHAR(16) NOT NULL DEFAULT 'read',
			`order_limit_net` DECIMAL(20,4) NULL DEFAULT NULL,
			`order_limit_month_net` DECIMAL(20,4) NULL DEFAULT NULL,
			`ip_allowlist` TEXT NULL,
			`punchout_protocol` VARCHAR(8) NULL DEFAULT NULL,
			`status` VARCHAR(16) NOT NULL DEFAULT 'pending',
			`service_cb_user_id` INT UNSIGNED NULL DEFAULT NULL,
			`service_party_id` INT UNSIGNED NULL DEFAULT NULL,
			`client_id` VARCHAR(64) NULL DEFAULT NULL,
			`punchout_account_id` INT UNSIGNED NULL DEFAULT NULL,
			`decision_note` TEXT NULL,
			`decided_at` DATETIME NULL DEFAULT NULL,
			`decided_by_user_id` INT UNSIGNED NULL DEFAULT NULL,
			`language_tag` VARCHAR(10) NULL DEFAULT NULL,
			`requested_at` DATETIME NULL DEFAULT NULL,
			`activated_at` DATETIME NULL DEFAULT NULL,
			`secret_set_at` DATETIME NULL DEFAULT NULL,
			`revoked_at` DATETIME NULL DEFAULT NULL,
			`revoked_by` VARCHAR(16) NULL DEFAULT NULL,
			`created_at` DATETIME NULL DEFAULT NULL,
			`updated_at` DATETIME NULL DEFAULT NULL,
			PRIMARY KEY (`id`),
			KEY `status` (`status`),
			KEY `company_party_id` (`company_party_id`),
			KEY `owner_cb_user_id` (`owner_cb_user_id`),
			KEY `service_cb_user_id` (`service_cb_user_id`),
			KEY `client_id` (`client_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
	");
	$db->query();
}

// For the party bridge (ConfigboxCommerce2Party::getPartyIdForCbUser()), asked on every call.
if (ConfigboxUpdateHelper::keyExists('#__cbx_machine_access', 'service_party_id') == false) {
	$db->setQuery("ALTER TABLE `#__cbx_machine_access` ADD KEY `service_party_id` (`service_party_id`)");
	$db->query();
}

/**
 * Adds the columns a table lacks, in ONE statement per table.
 *
 * @param string   $table
 * @param string[] $columns name => definition
 */
$addColumns = function($table, array $columns) use ($db) {
	$missing = array();
	foreach ($columns as $name => $definition) {
		if (ConfigboxUpdateHelper::tableFieldExists($table, $name) == false) {
			$missing[] = "ADD COLUMN `".$name."` ".$definition;
		}
	}
	if ($missing) {
		$db->setQuery("ALTER TABLE `".$table."` ".implode(', ', $missing));
		$db->query();
	}
};

// How the system signs in: a client secret (two may live at once while one is being replaced), a key
// pair (private_key_jwt, RFC 7523) or an API key (for Power Automate and other tools that cannot fetch
// a token). The API key is a token row of its own (#__configbox_api_tokens), bound to the access.
$addColumns('#__cbx_machine_access', array(
	'auth_method'           => "VARCHAR(24) NOT NULL DEFAULT 'client_secret'",
	'api_key_token_id'      => "INT UNSIGNED NULL DEFAULT NULL",
	'api_key_set_at'        => "DATETIME NULL DEFAULT NULL",
	'secret_prev_until'     => "DATETIME NULL DEFAULT NULL",
	'punchout_prev_until'   => "DATETIME NULL DEFAULT NULL",
));

// The OAuth client: the secret that is being replaced keeps working until `client_secret_prev_until`;
// a key-pair client has a public key or a JWKS URL (with its last copy) instead of a secret.
$addColumns('#__configbox_oauth_clients', array(
	'client_secret_prev_hash'  => "CHAR(64) NULL DEFAULT NULL",
	'client_secret_prev_until' => "DATETIME NULL DEFAULT NULL",
	'auth_method'              => "VARCHAR(24) NULL DEFAULT NULL",
	'public_key_pem'           => "TEXT NULL",
	'jwks_url'                 => "VARCHAR(500) NULL DEFAULT NULL",
	'jwks_cache'               => "MEDIUMTEXT NULL",
	'jwks_cached_at'           => "DATETIME NULL DEFAULT NULL",
));

// The PunchOut account: the replaced secret's overlap, the buyer's network id (an Ariba ANID, or the
// From identity of another network), the HOOK_URL / return addresses it may send carts to, whether its
// purchase orders were approved in the buyer's system, and where the documents back go.
$addColumns('#__cbx_punchout_account', array(
	'secret_prev_hash'         => "VARCHAR(255) NULL DEFAULT NULL",
	'secret_prev_until'        => "DATETIME NULL DEFAULT NULL",
	'network_id'               => "VARCHAR(190) NULL DEFAULT NULL",
	'return_url_prefixes'      => "TEXT NULL",
	'orders_approved_upstream' => "TINYINT(1) NOT NULL DEFAULT 1",
	'outbound_url'             => "VARCHAR(500) NULL DEFAULT NULL",
	'outbound_identity'        => "VARCHAR(190) NULL DEFAULT NULL",
	'outbound_secret'          => "TEXT NULL",
	'outbound_documents'       => "VARCHAR(64) NULL DEFAULT NULL",
	'oci_vendor_id'            => "VARCHAR(64) NULL DEFAULT NULL",
));

if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_punchout_account', 'secret_hash')) {
	// bcrypt is 60 characters today; password_hash() may give longer ones later.
	$db->setQuery("ALTER TABLE `#__cbx_punchout_account` MODIFY `secret_hash` VARCHAR(255) NOT NULL DEFAULT ''");
	$db->query();
}

if (ConfigboxUpdateHelper::keyExists('#__cbx_punchout_account', 'network_id') == false) {
	$db->setQuery("ALTER TABLE `#__cbx_punchout_account` ADD KEY `network_id` (`network_id`)");
	$db->query();
}

// The session: what the buyer's system asked (create, edit, inspect), the quote the returned cart was
// frozen into, and secure OCI's transmission id (the cart is fetched by the buyer's server with it).
$addColumns('#__cbx_punchout_session', array(
	'operation'            => "VARCHAR(16) NOT NULL DEFAULT 'create'",
	'quote_id'             => "INT UNSIGNED NULL DEFAULT NULL",
	'transmission_id_hash' => "CHAR(64) NULL DEFAULT NULL",
	'retrieved_at'         => "DATETIME NULL DEFAULT NULL",
	'oci_charset'          => "VARCHAR(32) NULL DEFAULT NULL",
	'oci_version'          => "VARCHAR(8) NULL DEFAULT NULL",
	'reopen_aux_ids'       => "TEXT NULL",
	'cart_payload'         => "MEDIUMTEXT NULL",
));

// One row per line that went back to a purchasing system: its random auxiliary id (what the buyer's
// system sends back in an OrderRequest or an edit) and exactly what was sent - the frozen quote line,
// the part id, the price and the quantity. The order intake compares against it.
if (ConfigboxUpdateHelper::tableExists('#__cbx_punchout_line') == false) {
	$db->setQuery("
		CREATE TABLE `#__cbx_punchout_line` (
			`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
			`aux_id` VARCHAR(40) NOT NULL,
			`account_id` INT UNSIGNED NOT NULL,
			`session_id` INT UNSIGNED NOT NULL,
			`quote_id` INT UNSIGNED NOT NULL,
			`quote_line_id` INT UNSIGNED NOT NULL,
			`part_id` VARCHAR(255) NOT NULL DEFAULT '',
			`quantity` INT UNSIGNED NOT NULL DEFAULT 1,
			`unit_price_net` DECIMAL(20,4) NOT NULL DEFAULT 0,
			`currency` CHAR(3) NOT NULL DEFAULT '',
			`created_at` DATETIME NULL DEFAULT NULL,
			PRIMARY KEY (`id`),
			UNIQUE KEY `aux_id` (`aux_id`),
			KEY `quote_id` (`quote_id`),
			KEY `session_id` (`session_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
	");
	$db->query();
}

// The purchase orders a buyer's system sent (cXML OrderRequest): one row per payloadID, with the answer
// that was given - a resend of the same document gets the same answer, never a second order.
if (ConfigboxUpdateHelper::tableExists('#__cbx_punchout_order_request') == false) {
	$db->setQuery("
		CREATE TABLE `#__cbx_punchout_order_request` (
			`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
			`account_id` INT UNSIGNED NOT NULL,
			`payload_id` VARCHAR(255) NOT NULL,
			`order_ref` VARCHAR(190) NOT NULL DEFAULT '',
			`request_type` VARCHAR(16) NOT NULL DEFAULT 'new',
			`content_hash` CHAR(64) NOT NULL DEFAULT '',
			`quote_id` INT UNSIGNED NULL DEFAULT NULL,
			`order_id` INT UNSIGNED NULL DEFAULT NULL,
			`status_code` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
			`status_text` VARCHAR(64) NOT NULL DEFAULT '',
			`message` TEXT NULL,
			`lines_json` MEDIUMTEXT NULL,
			`order_date` VARCHAR(40) NULL DEFAULT NULL,
			`response` MEDIUMTEXT NULL,
			`received_at` DATETIME NULL DEFAULT NULL,
			PRIMARY KEY (`id`),
			UNIQUE KEY `account_payload` (`account_id`, `payload_id`(190)),
			KEY `order_ref` (`account_id`, `order_ref`),
			KEY `order_id` (`order_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
	");
	$db->query();
}

// The documents back to a buyer's system (ConfirmationRequest, ShipNoticeRequest, InvoiceDetailRequest):
// a queue with retries, and the delivery log the back office shows. `dedupe_key` makes each document
// once per occasion (an order confirmed twice is confirmed once).
if (ConfigboxUpdateHelper::tableExists('#__cbx_punchout_document') == false) {
	$db->setQuery("
		CREATE TABLE `#__cbx_punchout_document` (
			`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
			`account_id` INT UNSIGNED NOT NULL,
			`order_id` INT UNSIGNED NULL DEFAULT NULL,
			`document_type` VARCHAR(24) NOT NULL,
			`occasion` VARCHAR(64) NOT NULL DEFAULT '',
			`dedupe_key` VARCHAR(190) NOT NULL,
			`payload_id` VARCHAR(255) NOT NULL DEFAULT '',
			`body` MEDIUMTEXT NULL,
			`status` VARCHAR(16) NOT NULL DEFAULT 'pending',
			`attempts` SMALLINT UNSIGNED NOT NULL DEFAULT 0,
			`next_attempt_at` DATETIME NULL DEFAULT NULL,
			`last_attempt_at` DATETIME NULL DEFAULT NULL,
			`http_status` SMALLINT UNSIGNED NULL DEFAULT NULL,
			`cxml_status` SMALLINT UNSIGNED NULL DEFAULT NULL,
			`response_excerpt` TEXT NULL,
			`created_at` DATETIME NULL DEFAULT NULL,
			`sent_at` DATETIME NULL DEFAULT NULL,
			PRIMARY KEY (`id`),
			UNIQUE KEY `dedupe_key` (`dedupe_key`),
			KEY `account_id` (`account_id`),
			KEY `order_id` (`order_id`),
			KEY `due` (`status`, `next_attempt_at`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
	");
	$db->query();
}

// Shipping on the Commerce 2 order: what a ship notice tells the buyer's system.
$addColumns('#__cbx_order', array(
	'carrier'         => "VARCHAR(64) NULL DEFAULT NULL",
	'tracking_number' => "VARCHAR(128) NULL DEFAULT NULL",
	'shipped_at'      => "DATETIME NULL DEFAULT NULL",
));
