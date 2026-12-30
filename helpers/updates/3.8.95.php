<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * Several named AI agents per account, and who may use them: per kind of customer, customer group,
 * company or sales partner, and person.
 *
 * 1. `name` on #__cbx_agent_connection: what the customer calls one of their connected agents
 *    ("Claude", "Claude 2", "Purchasing bot"). NULL until named; ConfigboxAgentAccess::ensureConnection()
 *    gives every connection its default name.
 * 2. One row per existing connection (client x customer, or a store-made key by itself), with its
 *    default name - before, a row existed only once the customer had saved limits. The agent activity
 *    filter (`agents[]=<row id>`) and the names need one for every connection.
 * 3. The store's one setting "Who may use an AI agent" (`agent_access_mode`) becomes one per kind of
 *    customer: `agent_access_personal`, `agent_access_company` and `agent_access_partners` (everyone |
 *    on_request | none). Each starts with what the store had chosen. The old key stays in the store,
 *    unread except as their fallback.
 * 4. `agent_access` on #__configbox_groups and on #__cbx_company: the customer group's and the
 *    company's (or sales partner's) level of the cascade - inherit | everyone | on_request | none.
 *    Every existing row starts with inherit, so nothing decides differently than before.
 * 5. The person's own field `agent_use` takes the same words: default -> inherit, enabled -> everyone,
 *    blocked -> none (and on_request is new). Its column default becomes inherit.
 *
 * Idempotent: guarded by tableFieldExists, by "insert if missing" and by "set only if not set".
 */

defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

// 1. The name
if (ConfigboxUpdateHelper::tableExists('#__cbx_agent_connection') && ConfigboxUpdateHelper::tableFieldExists('#__cbx_agent_connection', 'name') == false) {
	$db->setQuery("ALTER TABLE `#__cbx_agent_connection` ADD `name` VARCHAR(100) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT NULL AFTER `cb_user_id`");
	$db->query();
}

// 2. A row, with its default name, for every connection there is - oldest first, so the first "Claude"
// of an account stays "Claude" and the second becomes "Claude 2".
if (ConfigboxUpdateHelper::tableExists('#__cbx_agent_connection') && ConfigboxUpdateHelper::tableExists('#__configbox_api_tokens')) {

	$db->setQuery("
		SELECT MIN(`id`) AS `id`
		FROM `#__configbox_api_tokens`
		WHERE `cb_user_id` > 0
		GROUP BY `cb_user_id`, CASE WHEN `client_id` = '' THEN CONCAT('token:', `id`) ELSE `client_id` END
		ORDER BY MIN(`id`)");
	$firstTokenIds = (array) $db->loadResultList();

	foreach ($firstTokenIds as $tokenId) {

		$db->setPreparedQuery("SELECT `id`, `name`, `client_id`, `cb_user_id` FROM `#__configbox_api_tokens` WHERE `id` = ?", array((int) $tokenId));
		$token = $db->loadObject();

		if ($token) {
			ConfigboxAgentAccess::ensureConnection($token);
		}
	}
}

// 3. The setting per kind of customer, from the one there was
if (ConfigboxUpdateHelper::tableExists('#__cbx_commerce2_sysvar')) {

	$db->setQuery("SELECT `v` FROM `#__cbx_commerce2_sysvar` WHERE `k` = 'agent_access_mode'");
	$legacy = (string) $db->loadResult();
	$legacy = ($legacy === 'on_request') ? 'on_request' : 'everyone';

	// A site that ran this script's earlier form has one setting for direct customers already.
	$db->setQuery("SELECT `v` FROM `#__cbx_commerce2_sysvar` WHERE `k` = 'agent_access_direct'");
	$direct = (string) $db->loadResult();
	$direct = in_array($direct, array('everyone', 'on_request', 'none'), true) ? $direct : $legacy;

	foreach (array('agent_access_personal' => $direct, 'agent_access_company' => $direct, 'agent_access_partners' => $legacy) as $key => $value) {
		$db->setPreparedQuery("INSERT IGNORE INTO `#__cbx_commerce2_sysvar` (`k`, `v`) VALUES (?, ?)", array($key, $value));
		$db->query();
	}

	ConfigboxCommerce2Settings::flushCache();
}

// 4. The customer group's and the company's level
foreach (array('#__configbox_groups', '#__cbx_company') as $table) {
	if (ConfigboxUpdateHelper::tableExists($table) && ConfigboxUpdateHelper::tableFieldExists($table, 'agent_access') == false) {
		$db->setQuery("ALTER TABLE `".$table."` ADD `agent_access` VARCHAR(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NULL DEFAULT 'inherit'");
		$db->query();
		$db->setQuery("UPDATE `".$table."` SET `agent_access` = 'inherit' WHERE `agent_access` IS NULL");
		$db->query();
	}
}

// 5. The person's field in the same words
if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_users', 'agent_use')) {

	$db->setQuery("ALTER TABLE `#__configbox_users` MODIFY `agent_use` VARCHAR(16) CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci NOT NULL DEFAULT 'inherit'");
	$db->query();

	foreach (array('default' => 'inherit', 'enabled' => 'everyone', 'blocked' => 'none') as $old => $new) {
		$db->setPreparedQuery("UPDATE `#__configbox_users` SET `agent_use` = ? WHERE `agent_use` = ?", array($new, $old));
		$db->query();
	}
}

ConfigboxAgentAccess::flushCache();
