<?php
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.290 - Recommendations become work: people, a supervisor, statuses, deadlines and a history.
 *
 *   Martin: "Make them similar to picking approvers - let the admin pick user accounts [...] a setting
 *   where you can pick that all goes to a supervisor [...] Each recommendation shall have a status
 *   (open, in progress, ready for review and completed) and notes from the person working on it."
 *
 *   1. The recommendations get the columns of the workflow: a deadline, who created one by hand
 *      (`created_by_id` / `created_by_name`; NULL = written by the analysis), the evidence notes of a
 *      hand-made one, when it came back after being completed (`reopened_at`), when its assignee was
 *      last reminded, and the software vendor's review (`vendor_review`: pending, sent or dismissed,
 *      with who and when). A visitor quote cut for privacy before it went to the vendor is marked on
 *      its evidence row (`redacted_at`).
 *   2. A history of every change (status, assignee, deadline, created, sent to the vendor):
 *      #__configbox_chat_recommendation_history. The notes thread stays where it was
 *      (#__configbox_chat_recommendation_notes).
 *   3. The statuses move to the workflow's words: done -> completed; sent (it only said "e-mailed")
 *      and regressed (visitors hit it again after done) -> open, the latter with `reopened_at` and a
 *      history row. dismissed stays.
 *   4. The recipients per audience become user accounts (ConfigboxRecommendationWorkflow, Commerce
 *      settings key `recommendation_recipients`): an address of an account becomes that account;
 *      others are dropped, logged and listed once in Settings (same as 3.8.285 for approvals). The
 *      software vendor's contact is not converted - that audience is the Insights Hub relay.
 *   5. The permission "See all recommendations" (configbox.recommendations) is DECIDED - granted to
 *      nobody - so a new action does not let every back-office user in (an undecided action passes
 *      everybody who can manage ConfigBox). Before, only Super Users saw the list; that stays so
 *      until the site's administrator grants it.
 *
 * Idempotent: every statement is guarded or only matches rows of before.
 *
 * @see ConfigboxRecommendationWorkflow
 * @see docs/technical/com_configbox_recommendation_workflow.md
 */

$db = KenedoPlatform::getDb();

// ---------------------------------------------------------------------------------------------------
// 1. The columns
// ---------------------------------------------------------------------------------------------------

$columns = array(
	'deadline'                => "DATE NULL DEFAULT NULL",
	'created_by_id'           => "INT UNSIGNED NULL DEFAULT NULL",
	'created_by_name'         => "VARCHAR(255) NOT NULL DEFAULT ''",
	'evidence_notes'          => "TEXT NULL",
	'reopened_at'             => "DATETIME NULL DEFAULT NULL",
	'last_reminded_at'        => "DATETIME NULL DEFAULT NULL",
	'vendor_review'           => "VARCHAR(16) NULL DEFAULT NULL",
	'vendor_reviewed_by_id'   => "INT UNSIGNED NULL DEFAULT NULL",
	'vendor_reviewed_by_name' => "VARCHAR(255) NOT NULL DEFAULT ''",
	'vendor_reviewed_at'      => "DATETIME NULL DEFAULT NULL",
);

$add = array();
foreach ($columns as $column => $definition) {
	if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_chat_recommendations', $column) == false) {
		$add[] = "ADD `".$column."` ".$definition;
	}
}

// One ALTER for the table, not one per column.
if ($add) {
	$db->setQuery("ALTER TABLE `#__configbox_chat_recommendations` ".implode(', ', $add));
	$db->query();
}

if (ConfigboxUpdateHelper::keyExists('#__configbox_chat_recommendations', 'deadline') === false) {
	$db->setQuery("ALTER TABLE `#__configbox_chat_recommendations` ADD KEY `deadline` (`deadline`)");
	$db->query();
}

if (ConfigboxUpdateHelper::keyExists('#__configbox_chat_recommendations', 'created_by_id') === false) {
	$db->setQuery("ALTER TABLE `#__configbox_chat_recommendations` ADD KEY `created_by_id` (`created_by_id`)");
	$db->query();
}

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_chat_recommendation_evidence', 'redacted_at') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_chat_recommendation_evidence` ADD `redacted_at` DATETIME NULL DEFAULT NULL");
	$db->query();
}

// ---------------------------------------------------------------------------------------------------
// 2. The history
// ---------------------------------------------------------------------------------------------------

if (ConfigboxUpdateHelper::tableExists('#__configbox_chat_recommendation_history') == false) {

	$db->setQuery("
	CREATE TABLE `#__configbox_chat_recommendation_history` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`recommendation_id` INT UNSIGNED NOT NULL,
		`user_id` INT UNSIGNED NOT NULL DEFAULT 0,
		`user_name` VARCHAR(255) NOT NULL DEFAULT '',
		`event` VARCHAR(24) NOT NULL,
		`from_value` VARCHAR(255) NULL DEFAULT NULL,
		`to_value` VARCHAR(255) NULL DEFAULT NULL,
		`note` TEXT NULL,
		`created_at` DATETIME NULL DEFAULT NULL,
		PRIMARY KEY (`id`),
		KEY `recommendation_id` (`recommendation_id`),
		KEY `event` (`event`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();

}

if (ConfigboxUpdateHelper::getFkConstraintName('#__configbox_chat_recommendation_history', 'recommendation_id') == '') {
	$db->setQuery("ALTER TABLE `#__configbox_chat_recommendation_history`
		ADD FOREIGN KEY (`recommendation_id`) REFERENCES `#__configbox_chat_recommendations` (`id`) ON DELETE CASCADE");
	$db->query();
}

// ---------------------------------------------------------------------------------------------------
// 3. The statuses
// ---------------------------------------------------------------------------------------------------

// Came back: the history keeps why, then the row is open again. The INSERT only finds rows still
// 'regressed', so a re-run writes nothing twice.
$db->setQuery("
	INSERT INTO `#__configbox_chat_recommendation_history`
		(`recommendation_id`, `user_id`, `user_name`, `event`, `from_value`, `to_value`, `note`, `created_at`)
	SELECT `id`, 0, '', 'status', 'completed', 'open', COALESCE(`status_note`, 'Visitors hit it again after it was completed.'), COALESCE(`status_changed_at`, UTC_TIMESTAMP())
	FROM `#__configbox_chat_recommendations` WHERE `status` = 'regressed'");
$db->query();

$db->setQuery("UPDATE `#__configbox_chat_recommendations` SET `status` = 'open', `reopened_at` = COALESCE(`status_changed_at`, UTC_TIMESTAMP()) WHERE `status` = 'regressed'");
$db->query();

$db->setQuery("UPDATE `#__configbox_chat_recommendations` SET `status` = 'completed' WHERE `status` = 'done'");
$db->query();

// "sent" only said that the group had been e-mailed about it - it is still to be done.
$db->setQuery("UPDATE `#__configbox_chat_recommendations` SET `status` = 'open' WHERE `status` = 'sent'");
$db->query();

// ---------------------------------------------------------------------------------------------------
// 4. Recipients as accounts, 5. the permission - may not freeze the updates
// ---------------------------------------------------------------------------------------------------

try {
	if (ConfigboxUpdateHelper::tableExists('#__cbx_commerce2_sysvar')) {
		ConfigboxCommerce2Settings::flushCache();
		$result = ConfigboxRecommendationWorkflow::convertContactsToAccounts();
		KLog::log('3.8.290: recommendation recipients converted to accounts: '.count($result['converted']).', addresses dropped: '.implode(', ', $result['dropped']).'.', 'info');
	}
}
catch (Throwable $e) {
	KLog::log('3.8.290: moving the recommendation recipients to accounts failed: '.$e->getMessage(), 'upgrade_errors');
}

try {
	$decided = ConfigboxRecommendationWorkflow::decidePermission();
	KLog::log('3.8.290: the permission to see all recommendations was '.($decided ? 'decided (granted to nobody)' : 'left as it was').'.', 'info');
}
catch (Throwable $e) {
	KLog::log('3.8.290: deciding the permission to see all recommendations failed: '.$e->getMessage(), 'upgrade_errors');
}
