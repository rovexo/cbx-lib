<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.520 - the setup assistant in phases: the first-run wizard is its first phase, some steps were merged.
 *
 * The assistant's state (system var setup_assistant, JSON) keeps the keys of the steps a store finished or set up
 * later. Steps that were merged are stored under the step that asks it now:
 *
 *   notifications            -> business
 *   groups, companies        -> accounts
 *   approvals, recommendations -> roles
 *   accessibility            -> legal
 *
 * A store that existed before this version gets seenVersion 3.6.3 (see below): the steps of 3.8.520 (Your AI helper, Bill of
 * materials) are New for it, and its welcome is the upgrader's ("Welcome back"). A fresh install has no state and
 * no post_install_done, and gets the first-time welcome. Steps that were done in the first-run wizard (licence,
 * business, prices) count as Done from the shop data, nothing needs to be stored for them.
 *
 * Reads and writes the JSON only; can run again (resolving resolved keys changes nothing, seenVersion is set once).
 */

$db = KenedoPlatform::getDb();

$db->setQuery("SELECT `value` FROM `#__configbox_system_vars` WHERE `key` = 'setup_assistant'");
$stored = $db->loadResult();

$db->setQuery("SELECT `value` FROM `#__configbox_system_vars` WHERE `key` = 'post_install_done'");
$postInstallDone = ((string) $db->loadResult() === '1');

$state = json_decode((string) $stored, true);
$state = is_array($state) ? $state : array();

// A store that never set anything up: nothing to carry over.
if (!$state && !$postInstallDone) {
	return;
}

$aliases = array(
	'notifications' => 'business',
	'groups' => 'accounts',
	'companies' => 'accounts',
	'approvals' => 'roles',
	'recommendations' => 'roles',
	'accessibility' => 'legal',
);

foreach (array('done', 'skipped') as $list) {
	if (!isset($state[$list]) || !is_array($state[$list])) {
		$state[$list] = array();
		continue;
	}
	$keys = array();
	foreach ($state[$list] as $key) {
		$key = (string) $key;
		$keys[] = isset($aliases[$key]) ? $aliases[$key] : $key;
	}
	$state[$list] = array_values(array_unique($keys));
}

// A merged step counts as done only when it is not also set up later.
$state['skipped'] = array_values(array_diff($state['skipped'], $state['done']));

// Before this version the assistant did not record which steps a store had seen. So a store from before it counts as
// having seen the steps CBX 3 had (3.6.3, the CBX 4 baseline): every step dated later (`since`) that it has not done
// is new to it - the compliance wave's steps, Who handles what, Your AI helper.
if (empty($state['seenVersion'])) {
	$state['seenVersion'] = '3.6.3';
}

$json = json_encode($state);

$db->setQuery("SELECT COUNT(*) FROM `#__configbox_system_vars` WHERE `key` = 'setup_assistant'");
if ((int) $db->loadResult() > 0) {
	$db->setQuery("UPDATE `#__configbox_system_vars` SET `value` = '".$db->getEscaped($json)."' WHERE `key` = 'setup_assistant'");
}
else {
	$db->setQuery("INSERT INTO `#__configbox_system_vars` (`key`, `value`) VALUES ('setup_assistant', '".$db->getEscaped($json)."')");
}
$db->query();
