<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.58 - who may use AI agents, and what happens to the orders they place.
 *
 *   1. `agent_use` on the shop account: default (as the store setting says) | enabled | blocked.
 *   2. `#__cbx_agent_request`: a person's request to use an AI agent, and the store's decision.
 *   3. `#__cbx_agent_connection`: what the customer set for one connection (client x customer) -
 *      the largest single order and the total per calendar month, both optional.
 *   4. The agent's stamp on quotes and orders (`agent_client_id`, `agent_token_id`, `agent_label`),
 *      and on quotes when an agent asked to turn it into an order (`agent_accepted_at`).
 *   5. The store's own approval of an agent's order, on the parked quote (`store_approval_*`).
 *
 * Every block is guarded and independent, so the script can be re-run after a partial failure. The
 * stamp columns may exist already (the agent activity log names the same ones): only the missing
 * ones are added.
 *
 * @see ConfigboxAgentAccess
 * @see docs/technical/com_configbox_agent_access_and_order_approval.md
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
// 1. The account's field
// ----------------------------------------------------------------------------------------------------

$addColumns('#__configbox_users', array(
	'agent_use' => "ADD `agent_use` VARCHAR(16) NOT NULL DEFAULT 'default'",
));

// ----------------------------------------------------------------------------------------------------
// 2. Requests to use an AI agent
// ----------------------------------------------------------------------------------------------------

if (ConfigboxUpdateHelper::tableExists('#__cbx_agent_request') == false) {

	$db->setQuery("
		CREATE TABLE `#__cbx_agent_request` (
			`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
			`cb_user_id` INT UNSIGNED NOT NULL,
			`company_name` VARCHAR(255) NULL DEFAULT NULL,
			`software` VARCHAR(255) NULL DEFAULT NULL,
			`purpose` TEXT NULL,
			`intent` VARCHAR(16) NOT NULL DEFAULT 'read',
			`status` VARCHAR(16) NOT NULL DEFAULT 'pending',
			`decision_note` TEXT NULL,
			`language_tag` VARCHAR(10) NULL DEFAULT NULL,
			`requested_at` DATETIME NOT NULL,
			`decided_at` DATETIME NULL DEFAULT NULL,
			`decided_by_user_id` INT UNSIGNED NULL DEFAULT NULL,
			PRIMARY KEY (`id`),
			KEY `idx_agent_request_user` (`cb_user_id`),
			KEY `idx_agent_request_status` (`status`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
	");
	$db->query();
}

// ----------------------------------------------------------------------------------------------------
// 3. What the customer set for a connection
// ----------------------------------------------------------------------------------------------------

if (ConfigboxUpdateHelper::tableExists('#__cbx_agent_connection') == false) {

	$db->setQuery("
		CREATE TABLE `#__cbx_agent_connection` (
			`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
			`connection_key` VARCHAR(191) NOT NULL,
			`cb_user_id` INT UNSIGNED NOT NULL,
			`order_limit_net` DECIMAL(20,4) NULL DEFAULT NULL,
			`order_limit_month_net` DECIMAL(20,4) NULL DEFAULT NULL,
			`updated_at` DATETIME NULL DEFAULT NULL,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uniq_agent_connection_key` (`connection_key`),
			KEY `idx_agent_connection_user` (`cb_user_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
	");
	$db->query();
}

// ----------------------------------------------------------------------------------------------------
// 4. + 5. The agent's stamp, and the store's approval of an agent's order
// ----------------------------------------------------------------------------------------------------

$stamp = array(
	'agent_client_id' => "ADD `agent_client_id` VARCHAR(64) NULL DEFAULT NULL",
	'agent_token_id'  => "ADD `agent_token_id` INT UNSIGNED NULL DEFAULT NULL",
	'agent_label'     => "ADD `agent_label` VARCHAR(255) NULL DEFAULT NULL",
);

$addColumns('#__cbx_order', $stamp + array(
	'store_approval_note'               => "ADD `store_approval_note` TEXT NULL",
	'store_approval_decided_at'         => "ADD `store_approval_decided_at` DATETIME NULL DEFAULT NULL",
	'store_approval_decided_by_user_id' => "ADD `store_approval_decided_by_user_id` INT UNSIGNED NULL DEFAULT NULL",
));

$addColumns('#__cbx_quote', $stamp + array(
	'agent_accepted_at'                 => "ADD `agent_accepted_at` DATETIME NULL DEFAULT NULL",
	'store_approval_status'             => "ADD `store_approval_status` VARCHAR(16) NULL DEFAULT NULL",
	'store_approval_requested_at'       => "ADD `store_approval_requested_at` DATETIME NULL DEFAULT NULL",
	'store_approval_decided_at'         => "ADD `store_approval_decided_at` DATETIME NULL DEFAULT NULL",
	'store_approval_decided_by_user_id' => "ADD `store_approval_decided_by_user_id` INT UNSIGNED NULL DEFAULT NULL",
	'store_approval_note'               => "ADD `store_approval_note` TEXT NULL",
));

if (ConfigboxUpdateHelper::tableExists('#__cbx_quote') && ConfigboxUpdateHelper::keyExists('#__cbx_quote', 'idx_store_approval_status') == false) {
	$db->setQuery("ALTER TABLE `#__cbx_quote` ADD KEY `idx_store_approval_status` (`store_approval_status`)");
	$db->query();
}

if (ConfigboxUpdateHelper::tableExists('#__cbx_order') && ConfigboxUpdateHelper::keyExists('#__cbx_order', 'idx_order_agent_client') == false) {
	$db->setQuery("ALTER TABLE `#__cbx_order` ADD KEY `idx_order_agent_client` (`agent_client_id`)");
	$db->query();
}
