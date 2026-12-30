<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/*
 * The recommendation backlog - snapshot Insights reports give way to durable recommendations.
 *
 * See docs/internal/specs/com_configbox_chat_recommendation_backlog_proposal.md for the argument.
 * Three tables and one column:
 *
 * - chat_recommendations: one row per distinct problem, owned by one stakeholder, with a status
 *   lifecycle (open -> sent -> done | dismissed | regressed). What used to be re-derived into every
 *   report now lives once, with identity.
 * - chat_recommendation_evidence: the conversations backing a recommendation. The CADV reference
 *   and the visitor's quote are captured here so the justification SURVIVES retention pruning;
 *   conversation_id is SET NULL on delete, so journal links simply stop rendering.
 * - chat_outreach (+ join): every email sent about recommendations - recipient, exact approved
 *   text, and which recommendations it covered. The audit trail sends never had.
 * - chat_conversations.reconciled_at: the reconciler's watermark - which analysed conversations
 *   have been folded into the backlog.
 *
 * The old chat_insight_reports/_items tables STAY (read-only legacy - old snapshots remain
 * viewable). The newest report seeds the backlog once, so nobody starts from zero, and every
 * conversation already analysed is stamped reconciled - it is represented by the seed, and the
 * first cron run must not re-pay for the whole corpus.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_chat_recommendations') == false) {

	$db->setQuery("
	CREATE TABLE `#__configbox_chat_recommendations` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`stakeholder` VARCHAR(32) NOT NULL,
		`root_cause` VARCHAR(64) NULL DEFAULT NULL,
		`title` VARCHAR(255) NOT NULL,
		`body` MEDIUMTEXT NULL,
		`customer_question` VARCHAR(500) NULL DEFAULT NULL,
		`dev_brief` MEDIUMTEXT NULL,
		`tag` VARCHAR(32) NULL DEFAULT NULL,
		`severity` VARCHAR(20) NULL DEFAULT NULL,
		`fix_complexity` VARCHAR(32) NULL DEFAULT NULL,
		`effect` TINYINT UNSIGNED NOT NULL DEFAULT 0,
		`effort` TINYINT UNSIGNED NOT NULL DEFAULT 0,
		`ratio` DECIMAL(5,2) NOT NULL DEFAULT 0,
		`blocks_purchase` VARCHAR(1) NOT NULL DEFAULT '0',
		`status` VARCHAR(20) NOT NULL DEFAULT 'open',
		`status_note` TEXT NULL,
		`status_changed_at` DATETIME NULL DEFAULT NULL,
		`status_source` VARCHAR(20) NULL DEFAULT NULL,
		`occurrences` INT UNSIGNED NOT NULL DEFAULT 1,
		`first_seen_at` DATETIME NULL DEFAULT NULL,
		`last_evidenced_at` DATETIME NULL DEFAULT NULL,
		`created_at` DATETIME NULL DEFAULT NULL,
		`updated_at` DATETIME NULL DEFAULT NULL,
		PRIMARY KEY (`id`),
		KEY `stakeholder` (`stakeholder`),
		KEY `status` (`status`),
		KEY `root_cause` (`root_cause`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();

}

if (ConfigboxUpdateHelper::tableExists('#__configbox_chat_recommendation_evidence') == false) {

	$db->setQuery("
	CREATE TABLE `#__configbox_chat_recommendation_evidence` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`recommendation_id` INT UNSIGNED NOT NULL,
		`conversation_ref` VARCHAR(32) NOT NULL,
		`conversation_id` INT UNSIGNED NULL DEFAULT NULL,
		`quote` TEXT NULL,
		`note` TEXT NULL,
		`created_at` DATETIME NULL DEFAULT NULL,
		PRIMARY KEY (`id`),
		KEY `recommendation_id` (`recommendation_id`),
		KEY `conversation_ref` (`conversation_ref`),
		KEY `conversation_id` (`conversation_id`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();

}

if (ConfigboxUpdateHelper::getFkConstraintName('#__configbox_chat_recommendation_evidence', 'recommendation_id') == '') {
	$db->setQuery("ALTER TABLE `#__configbox_chat_recommendation_evidence`
		ADD FOREIGN KEY (`recommendation_id`) REFERENCES `#__configbox_chat_recommendations` (`id`) ON DELETE CASCADE");
	$db->query();
}

if (ConfigboxUpdateHelper::getFkConstraintName('#__configbox_chat_recommendation_evidence', 'conversation_id') == '') {
	$db->setQuery("ALTER TABLE `#__configbox_chat_recommendation_evidence`
		ADD FOREIGN KEY (`conversation_id`) REFERENCES `#__configbox_chat_conversations` (`id`) ON DELETE SET NULL");
	$db->query();
}

if (ConfigboxUpdateHelper::tableExists('#__configbox_chat_outreach') == false) {

	$db->setQuery("
	CREATE TABLE `#__configbox_chat_outreach` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`stakeholder` VARCHAR(32) NOT NULL,
		`sent_to` VARCHAR(255) NOT NULL,
		`sent_to_name` VARCHAR(255) NOT NULL DEFAULT '',
		`subject` VARCHAR(255) NOT NULL,
		`body` MEDIUMTEXT NULL,
		`sent_at` DATETIME NULL DEFAULT NULL,
		PRIMARY KEY (`id`),
		KEY `stakeholder` (`stakeholder`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();

}

if (ConfigboxUpdateHelper::tableExists('#__configbox_chat_outreach_recommendations') == false) {

	$db->setQuery("
	CREATE TABLE `#__configbox_chat_outreach_recommendations` (
		`outreach_id` INT UNSIGNED NOT NULL,
		`recommendation_id` INT UNSIGNED NOT NULL,
		PRIMARY KEY (`outreach_id`, `recommendation_id`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();

}

if (ConfigboxUpdateHelper::getFkConstraintName('#__configbox_chat_outreach_recommendations', 'outreach_id') == '') {
	$db->setQuery("ALTER TABLE `#__configbox_chat_outreach_recommendations`
		ADD FOREIGN KEY (`outreach_id`) REFERENCES `#__configbox_chat_outreach` (`id`) ON DELETE CASCADE");
	$db->query();
}

if (ConfigboxUpdateHelper::getFkConstraintName('#__configbox_chat_outreach_recommendations', 'recommendation_id') == '') {
	$db->setQuery("ALTER TABLE `#__configbox_chat_outreach_recommendations`
		ADD FOREIGN KEY (`recommendation_id`) REFERENCES `#__configbox_chat_recommendations` (`id`) ON DELETE CASCADE");
	$db->query();
}

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_chat_conversations', 'reconciled_at') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_chat_conversations` ADD `reconciled_at` DATETIME NULL DEFAULT NULL");
	$db->query();
}

// --- Seed from the newest snapshot report, once -------------------------------------------------
// Only on an empty backlog: re-running this script must not duplicate, and an install that never
// generated a report simply starts empty.

$db->setQuery("SELECT COUNT(*) FROM `#__configbox_chat_recommendations`");
$backlogCount = (int) $db->loadResult();

if ($backlogCount === 0 && ConfigboxUpdateHelper::tableExists('#__configbox_chat_insight_reports')) {

	$db->setQuery("SELECT * FROM `#__configbox_chat_insight_reports` ORDER BY `created_at` DESC, `id` DESC LIMIT 1");
	$report = $db->loadObject();

	if ($report) {

		// The section -> stakeholder mapping matches ConfigboxChatOutreachHelper::STAKEHOLDERS.
		$sectionToStakeholder = array(
			'product-explanation' => 'catalog',
			'unfulfilled'         => 'product-owner',
			'bug'                 => 'developers',
			'proposal'            => 'vendor',
			'frustration'         => 'team',
		);

		$db->setQuery("SELECT * FROM `#__configbox_chat_insight_items` WHERE `report_id` = ".(int) $report->id);
		$items = (array) $db->loadObjectList();

		foreach ($items as $item) {

			if (!isset($sectionToStakeholder[$item->section])) {
				continue;
			}

			$rec = new stdClass();
			$rec->stakeholder = $sectionToStakeholder[$item->section];
			$rec->root_cause = $item->root_cause;
			$rec->title = $item->title;
			$rec->body = $item->body;
			$rec->customer_question = $item->customer_question;
			$rec->dev_brief = $item->dev_brief;
			$rec->tag = $item->tag;
			$rec->severity = $item->severity;
			$rec->fix_complexity = $item->fix_complexity;
			$rec->effect = (int) $item->effect;
			$rec->effort = (int) $item->effort;
			$rec->ratio = (float) $item->ratio;
			$rec->blocks_purchase = $item->blocks_purchase;
			$rec->status = 'open';
			$rec->occurrences = max(1, (int) $item->occurrences);
			$rec->first_seen_at = $report->created_at;
			$rec->last_evidenced_at = $report->created_at;
			$rec->created_at = date('Y-m-d H:i:s');
			$rec->updated_at = date('Y-m-d H:i:s');

			$db->insertObject('#__configbox_chat_recommendations', $rec, 'id');

			// One evidence row per cited conversation. The item carries one visitor quote for the
			// whole finding, so it goes on the first reference only - attributing it to every
			// conversation would claim words nobody said there.
			$refs = array_values(array_filter(array_map('trim', explode(',', (string) $item->conversation_refs))));

			foreach ($refs as $index => $ref) {

				$db->setQuery("SELECT `id` FROM `#__configbox_chat_conversations` WHERE `reference` = '".$db->getEscaped($ref)."'");
				$conversationId = (int) $db->loadResult();

				$evidence = new stdClass();
				$evidence->recommendation_id = (int) $rec->id;
				$evidence->conversation_ref = $ref;
				$evidence->conversation_id = $conversationId ? $conversationId : null;
				$evidence->quote = ($index === 0 && $item->customer_question !== null && $item->customer_question !== '') ? $item->customer_question : null;
				$evidence->note = 'Seeded from Insights report #'.(int) $report->id;
				$evidence->created_at = date('Y-m-d H:i:s');

				$db->insertObject('#__configbox_chat_recommendation_evidence', $evidence, 'id');

			}

		}

		// Everything analysed so far is represented by the seed; the reconciler starts at new work.
		$db->setQuery("UPDATE `#__configbox_chat_conversations`
			SET `reconciled_at` = NOW() WHERE `lessons_learned` IS NOT NULL AND `reconciled_at` IS NULL");
		$db->query();

	}

}
