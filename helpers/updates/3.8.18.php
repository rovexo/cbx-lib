<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.18 - storefront MCP tokens: an identity a token acts AS, and a shared public user for the
 * anonymous tier.
 *
 * Two idempotent changes:
 *
 * 1. `#__configbox_api_tokens` gains `cb_user_id`. A token that carries a customer id is a STANDING
 *    IMPERSONATION CREDENTIAL: every storefront tool call runs as that customer, so pricing follows
 *    the customer's group exactly as it does in the browser. 0 (the default, and every existing
 *    token) means "acts as nobody in particular" - the entity/admin surface, unchanged.
 *
 *    The isolation that makes this safe is enforced in ConfigboxApiTokenHelper::normaliseScopes(),
 *    not here: a token may hold storefront scopes OR the entity/admin scopes, never both. So a
 *    customer-bound token can drive that customer's configurator and cannot read the customer table.
 *
 * 2. A single persistent PUBLIC user, is_temporary = 0 so the cleanup never reaps it, group =
 *    default_customer_group_id (the public group). The anonymous storefront tier impersonates this
 *    ONE user rather than minting a temporary row per request - bounded, and it gives stable
 *    public-group pricing. Its id is stored in the `storefront_public_user_id` system var. Reads
 *    only: the anonymous tier never writes a cart, so the shared identity carries no cross-talk.
 *
 * @see helpers/apitokens.php   the scope isolation and the cb_user_id binding
 * @see helpers/storefrontmcp.php the tools that impersonate cb_user_id
 */

$db = KenedoPlatform::getDb();

// 1. The column.
if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_api_tokens', 'cb_user_id') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_api_tokens` ADD `cb_user_id` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `scopes`");
	$db->query();
}

// 2. The shared public user. Guarded by the system var, so a second run does not make a second one.
$existingId = (int) ConfigboxSystemVars::getVar('storefront_public_user_id');

$stillThere = false;
if ($existingId) {
	$db->setQuery("SELECT `id` FROM `#__configbox_users` WHERE `id` = ".$existingId);
	$stillThere = (bool) $db->loadResult();
}

if (!$stillThere) {

	// Start from a normal user record so every required column is populated the way the storefront
	// expects (group from default_customer_group_id, country/language defaults, …), then flip the two
	// things that make it the PERSISTENT PUBLIC identity: is_temporary = 0 keeps ConfigboxModelCleanup's
	// reaper off it, and a marker email tells a human reading the users table what it is.
	$record = ConfigboxUserHelper::initUserRecord();
	$record->is_temporary = 0;
	$record->billing_email = 'storefront-public@configbox.invalid';

	// initUserRecord() is TODAY's code: it fills columns later scripts add (agent_use, 3.8.58). On a
	// fresh install this script runs before them, and inserting those fields failed the whole
	// migration ("Unknown column 'agent_use'"). Only the columns the table has now go in.
	$db->setQuery("SHOW COLUMNS FROM `#__configbox_users`");
	$columns = array_flip((array) $db->loadResultList());
	foreach (array_keys(get_object_vars($record)) as $field) {
		if (!isset($columns[$field])) {
			unset($record->$field);
		}
	}

	$db->insertObject('#__configbox_users', $record, 'id');

	$publicUserId = (int) $record->id;

	ConfigboxSystemVars::setVar('storefront_public_user_id', $publicUserId);

	KLog::log('3.8.18: created the shared storefront public user #'.$publicUserId.' (group '.(int) $record->group_id.').', 'debug');
}
