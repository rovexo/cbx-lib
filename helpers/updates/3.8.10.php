<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/*
 * Drops the snapshot Insights report tables. Nothing reads them any more.
 *
 * The report pipeline they belonged to is gone - ConfigboxChatInsightsHelper, the report partial,
 * the analyze tasks and the picker were all removed when the recommendation backlog replaced it.
 * Keeping two unread tables around only invites a future reader to wonder which of the two lists
 * is the real one.
 *
 * SAFE BECAUSE OF THE ORDERING, and only because of it: 3.8.9 seeds the backlog FROM the newest
 * report, and update scripts run in version order, so every install gets its seed before this
 * script removes the source. Renaming this file below 3.8.9 would silently throw away the history
 * of every site upgrading in one hop.
 *
 * Child before parent: chat_insight_items carries an ON DELETE CASCADE foreign key onto
 * chat_insight_reports, and dropping the parent first fails on it.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_chat_insight_items')) {
	$db->setQuery("DROP TABLE `#__configbox_chat_insight_items`");
	$db->query();
}

if (ConfigboxUpdateHelper::tableExists('#__configbox_chat_insight_reports')) {
	$db->setQuery("DROP TABLE `#__configbox_chat_insight_reports`");
	$db->query();
}
