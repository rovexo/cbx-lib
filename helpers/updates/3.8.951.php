<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();
/**
 * 3.8.951 - keys use the permissions of the staff roles, and are personal, of the store, or of the server's command line.
 *
 * Every API key made before this update ends, with the connections of AI assistants over OAuth: they hold the old scope
 * names, and nobody can say for them which of the new permissions they were meant to have. The keys stay in the list with
 * the reason, and the dashboard tells the administrators (`keys_notice`: how many were in use).
 *
 * System accesses of sales partners and companies stay: they were approved by the store and hold customer permissions
 * only, whose names change one to one.
 *
 * The limits of the back-office assistant become one level per area.
 */

$db = KenedoPlatform::getDb();
$text = 'CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci';

$tables = array(
	'#__cbx_api_tokens' => array(
		'owner_account_id'   => "INT UNSIGNED NOT NULL DEFAULT 0",
		'holds_everything'   => "TINYINT UNSIGNED NOT NULL DEFAULT 0",
		'contact_account_id' => "INT UNSIGNED NOT NULL DEFAULT 0",
	),
	'#__cbx_config_admin_assistant' => array(
		'ai_admin_areas'     => "VARCHAR(1000) ".$text." NULL DEFAULT NULL",
		'ai_admin_decisions' => "VARCHAR(1) ".$text." NULL DEFAULT '0'",
	),
);

$isFirstRun = (ConfigboxUpdateHelper::tableFieldExists('#__cbx_api_tokens', 'owner_account_id') == false);

foreach ($tables as $table => $fields) {
	$add = array();
	foreach ($fields as $name => $definition) {
		if (ConfigboxUpdateHelper::tableFieldExists($table, $name) == false) {
			$add[] = "ADD `".$name."` ".$definition;
		}
	}
	if ($table === '#__cbx_api_tokens' && $isFirstRun) {
		$add[] = "MODIFY `scopes` VARCHAR(2000) ".$text." NOT NULL DEFAULT ''";
		$add[] = "ADD KEY `idx_owner` (`owner_account_id`)";
	}
	if ($add) {
		$db->setQuery("ALTER TABLE `".$table."` ".implode(', ', $add));
		$db->query();
	}
}

// ---- The keys made before ----------------------------------------------------------------------------------------

if (ConfigboxSystemVars::getVar('keys_converted') !== '1') {

	$now = gmdate('Y-m-d H:i:s');
	// A key of before says so by its scopes; one made by a command between two attempts of this update is spared
	$old = "`revoked` = 0 AND `kind` IN ('', 'customer')";

	// What the owners are told about: keys that still worked. The hour-long tokens of assistants and systems do not count.
	$db->setQuery("SELECT COUNT(*) FROM `#__cbx_api_tokens` WHERE ".$old." AND `client_id` = '' AND (`expires` IS NULL OR `expires` > '".$now."')");
	$inUse = (int) $db->loadResult();

	$db->setQuery("SELECT COUNT(DISTINCT `client_id`, `cb_user_id`) FROM `#__cbx_oauth_refresh_tokens` WHERE `revoked` = 0 AND (`expires` IS NULL OR `expires` > '".$now."')");
	$assistants = (int) $db->loadResult();

	$db->setPreparedQuery("UPDATE `#__cbx_api_tokens` SET `revoked` = 1, `revoked_at` = :now, `revoked_by` = 'update', `revoke_reason` = :reason WHERE ".$old, array(
		'now'    => $now,
		'reason' => 'Ended by the update to the new permissions. Make a new key.',
	));
	$db->query();

	$db->setQuery("UPDATE `#__cbx_oauth_refresh_tokens` SET `revoked` = 1 WHERE `revoked` = 0");
	$db->query();
	$db->setQuery("DELETE FROM `#__cbx_oauth_auth_codes`");
	$db->query();

	// The system accesses: the same permissions under their new names
	$db->setQuery("SELECT `client_id`, `scopes` FROM `#__cbx_oauth_clients` WHERE `scopes` IS NOT NULL AND `scopes` <> ''");
	$clients = $db->loadObjectList();
	$names = array(
		'storefront:read' => 'shop:view', 'storefront:write' => 'shop:manage', 'storefront:order' => 'shop:order',
		'account:read' => 'account:view', 'account:write' => 'account:manage',
		'partner:read' => 'partner:view', 'partner:write' => 'partner:manage',
	);

	foreach ($clients ? $clients : array() as $client) {
		$scopes = array();
		foreach (preg_split('/[\s,]+/', (string) $client->scopes, -1, PREG_SPLIT_NO_EMPTY) as $scope) {
			$scopes[] = isset($names[$scope]) ? $names[$scope] : $scope;
		}
		// Reading the account read the company with it; that has a permission of its own now
		if (array_intersect(array('account:view', 'account:manage'), $scopes)) {
			$scopes[] = 'company:view';
		}
		$db->setPreparedQuery("UPDATE `#__cbx_oauth_clients` SET `scopes` = :scopes WHERE `client_id` = :id", array(
			'scopes' => implode(',', array_unique($scopes)),
			'id'     => $client->client_id,
		));
		$db->query();
	}

	if ($inUse || $assistants) {
		ConfigboxSystemVars::setVar('keys_notice', json_encode(array('keys' => $inUse, 'assistants' => $assistants)));
		KLog::log('The update to the new permissions ended '.$inUse.' API keys and '.$assistants.' connections of AI assistants. New ones are made under Keys.', 'upgrade');
	}

	ConfigboxSystemVars::setVar('keys_converted', '1');
}

// ---- What the back-office assistant may do -------------------------------------------------------------------------

if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_config_admin_assistant', 'ai_admin_reach')) {

	$hasReadAlso = ConfigboxUpdateHelper::tableFieldExists('#__cbx_config_admin_assistant', 'ai_admin_read_also');
	$db->setQuery("SELECT `config_id`, `ai_admin_reach`, ".($hasReadAlso ? "`ai_admin_read_also`" : "'' AS `ai_admin_read_also`")." FROM `#__cbx_config_admin_assistant` WHERE `ai_admin_areas` IS NULL");
	$rows = $db->loadObjectList();

	foreach ($rows ? $rows : array() as $row) {

		$levels = array('catalog' => 'manage', 'materials' => 'manage', 'conversations' => 'manage', 'settings' => 'view');

		if ($row->ai_admin_reach === 'store') {
			$levels['settings'] = 'manage';
		}
		elseif ($row->ai_admin_reach === 'everything') {
			$levels = array_fill_keys(array('catalog', 'materials', 'quotes', 'orders', 'payments', 'customers', 'conversations', 'settings', 'connections'), 'manage');
		}

		// "Quotes, orders and payments" was one area
		$also = array('orders' => array('quotes', 'orders', 'payments'), 'customers' => array('customers'));
		foreach (array_map('trim', explode(',', (string) $row->ai_admin_read_also)) as $area) {
			foreach (isset($also[$area]) ? $also[$area] : array() as $one) {
				$levels += array($one => 'view');
			}
		}

		$permissions = array();
		foreach ($levels as $area => $level) {
			$permissions[] = $area.':'.$level;
		}

		$db->setPreparedQuery("UPDATE `#__cbx_config_admin_assistant` SET `ai_admin_areas` = :areas WHERE `config_id` = :id", array(
			'areas' => implode(',', $permissions),
			'id'    => $row->config_id,
		));
		$db->query();
	}

	$db->setQuery("ALTER TABLE `#__cbx_config_admin_assistant` DROP `ai_admin_reach`".($hasReadAlso ? ", DROP `ai_admin_read_also`" : ""));
	$db->query();
}

ConfigboxCacheHelper::purgeCache();
