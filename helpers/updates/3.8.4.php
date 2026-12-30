<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * The missing foreign key from an answer to the question it belongs to.
 *
 * `#__configbox_answers.question_id` is the backbone of the CB4 domain model — Product → Pages →
 * Questions → Answers — and it was the one link in that chain with no constraint behind it. Pages
 * reference their product and questions reference their page (both `cbx_configbox_*_ibfk_1`);
 * answers referenced nothing, so a delete or a bad write could leave answers pointing at a question
 * that is gone. They are then invisible to the app and turn up only as odd totals, or as the
 * "orphaned strings" sweep finding translation rows for records nobody can reach.
 *
 * ON DELETE NO ACTION deliberately, matching pages→products and questions→pages. The ownership
 * chain in this schema RESTRICTS rather than cascades: deleting a question that still has answers
 * should be refused so the model's own delete path (which knows what else to clean up — strings,
 * assignments, rules) stays the only way records disappear. The SET NULL constraints elsewhere on
 * these tables are for optional calculation references, which is a different relationship.
 *
 * Orphans are deleted first, and they have to be: MySQL refuses to add a constraint that existing
 * rows already violate, so leaving them would fail the migration and freeze the update chain for
 * everyone. An answer whose question no longer exists is unreachable through the product tree — the
 * configurator walks pages → questions → answers — so nothing can select it, price it, or show it.
 * The count is logged rather than silently swallowed.
 *
 * Idempotent: guarded on getFkConstraintName(), so a re-run after a partial failure (or on an
 * install that already has it) does nothing. MySQL auto-names constraints and re-adding one throws
 * "Duplicate foreign key constraint name", which is exactly what that guard exists to prevent.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::getFkConstraintName('#__configbox_answers', 'question_id') === '') {

	// Count first, so the log says how much was removed rather than just that something was.
	$db->setQuery("
		SELECT COUNT(*)
		FROM `#__configbox_answers` a
		LEFT JOIN `#__configbox_questions` q ON q.`id` = a.`question_id`
		WHERE q.`id` IS NULL
	");
	$orphanCount = (int) $db->loadResult();

	if ($orphanCount) {

		KLog::log('Update 3.8.4: deleting '.$orphanCount.' answer(s) whose question no longer exists, '
			.'so the question_id foreign key can be added.', 'updates');

		$db->setQuery("
			DELETE a
			FROM `#__configbox_answers` a
			LEFT JOIN `#__configbox_questions` q ON q.`id` = a.`question_id`
			WHERE q.`id` IS NULL
		");
		$db->query();

	}

	// An index on the referencing column is required; this schema already ships one (`question_id`),
	// and InnoDB would create one implicitly anyway. Added explicitly only if it is somehow absent,
	// so the ALTER below cannot fail on an install whose index was dropped by hand.
	if (ConfigboxUpdateHelper::keyExists('#__configbox_answers', 'question_id') == false) {
		$db->setQuery("ALTER TABLE `#__configbox_answers` ADD INDEX `question_id` (`question_id`)");
		$db->query();
	}

	$db->setQuery("
		ALTER TABLE `#__configbox_answers`
		ADD CONSTRAINT FOREIGN KEY (`question_id`) REFERENCES `#__configbox_questions` (`id`)
		ON DELETE NO ACTION ON UPDATE NO ACTION
	");
	$db->query();

}
