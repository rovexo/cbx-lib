<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * What led to a quote or an order: the agent activity entries an agent made on the way there.
 *
 * 1. `#__configbox_agent_log_link` - one row per entry and quote/order it led to (an entry can lead to
 *    several: a product look-up before two quotes, a quote's run-up that became an order). Removed
 *    with the entry (FK, ON DELETE CASCADE), so pruning needs nothing extra.
 * 2. The history so far is linked once (ConfigboxAgentLogHelper::linkAllLeadUps()). That part never
 *    fails the update: a store whose history cannot be linked keeps working, logs a warning, and can
 *    run `configbox:agentlog:link` later.
 */
defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_agent_log_link') == false) {

	$db->setQuery("
		CREATE TABLE `#__configbox_agent_log_link` (
			`log_id` BIGINT UNSIGNED NOT NULL,
			`target_type` VARCHAR(16) NOT NULL,
			`target_id` INT UNSIGNED NOT NULL,
			`target_label` VARCHAR(190) NOT NULL DEFAULT '',
			PRIMARY KEY (`log_id`, `target_type`, `target_id`),
			KEY `target` (`target_type`, `target_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();
}

if (ConfigboxUpdateHelper::getFkConstraintName('#__configbox_agent_log_link', 'log_id') == '') {

	$db->setQuery("
		ALTER TABLE `#__configbox_agent_log_link`
		ADD FOREIGN KEY (`log_id`) REFERENCES `#__configbox_agent_log` (`id`) ON DELETE CASCADE ON UPDATE CASCADE");
	$db->query();
}

try {
	ConfigboxAgentLogHelper::linkAllLeadUps();
}
catch (Throwable $e) {
	KLog::log('Linking what led to earlier quotes and orders failed - run configbox:agentlog:link: '.$e->getMessage(), 'warning');
}
