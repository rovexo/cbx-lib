<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * Update 3.5.3 — collapse the option/xref pair into #__configbox_answers (CB4 breaking change, DB half).
 *
 * Before: an "answer" was two rows — a #__configbox_xref_element_option row (the assignment of an option
 * to a question: ordering, default, rules, calc models, …) plus a #__configbox_options row holding the
 * attributes that could be SHARED by several assignments (sku, price, images, …). After: one
 * #__configbox_answers row per assignment, with the option attributes merged in.
 *
 * IDENTITY — the load-bearing rule: an answer's id IS the old xref id, everywhere (cart/order
 * configurations, rule JSON "regarding" values, #__configbox_strings keys all point at it). The options
 * table is just shared attributes, so a shared option FANS OUT into one answer row per referencing xref.
 * Its id is not preserved as the answer id — it is recorded in answers.option_id instead.
 *
 * CUSTOMIZATIONS — a site may hang its own tables off option ids (a "*_option_appends" style table). Those
 * have no id-preserving target, and ConfigBox cannot know how their rows should follow the fan-out, so it
 * does not try: any foreign key into #__configbox_options is DROPPED and the referencing table is left
 * exactly as it is. answers.option_id records the old option id of every answer, which is all a
 * customization needs to re-link its rows from its own update script. ConfigBox never reads option_id;
 * it is a breadcrumb, not a relationship.
 *
 * Runs in this order (order matters):
 *   1. create #__configbox_answers (xref columns + the merged option columns + the legacy option_id)
 *   2. remap #__configbox_strings for the answer langTypes (5, 15, 28, 60, 61) from OPTION id to ANSWER id
 *   3. copy xref LEFT JOIN options -> answers, keyed on xref.id (last of the two: it seals the remap)
 *   4. (the frozen order layer is NOT done here — 3.6.3 owns it, for both fresh installs and upgrades;
 *      see the note at step 4 below)
 *   5. re-add the calcmodel FKs
 *   6. re-point inbound FKs on the xref at answers, then drop the xref
 *   7. drop inbound FKs on options (customizations only, by then), then drop options
 *
 * Runs AFTER 3.5.2 (which renamed elements -> questions and transformed the rule JSON in the xref's
 * `rules` column IN PLACE — that column is copied verbatim here, so this must not run before it).
 *
 * Retrofitting option_id onto a database that was collapsed WITHOUT it is 3.6.2's job, not this script's:
 * update scripts only run when their version is greater than the recorded one, so this file never executes
 * again on an install that is already past it.
 *
 * Idempotent: a no-op once #__configbox_xref_element_option is gone, and safe to resume after a failure
 * (a script that throws does not advance latest_update_version, so it re-runs from the top).
 */

defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

// Nothing to collapse — fresh CB4 install, or this already ran to completion.
if (ConfigboxUpdateHelper::tableExists('#__configbox_xref_element_option') == false) {
	return;
}

// ---------------------------------------------------------------------------------------------------
// 1) Create #__configbox_answers.
//
// Column set/order/types mirror the shipped CB4 schema. The xref carries the assignment columns, the
// options table the shared attribute columns; `question_id` replaces the xref's element_id (3.5.2 renamed
// the referenced table, not this column — the collapse creates it under the new name directly).
// ---------------------------------------------------------------------------------------------------

$db->setQuery("
CREATE TABLE IF NOT EXISTS `#__configbox_answers` (
	`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
	`question_id` INT UNSIGNED DEFAULT NULL,
	`option_id` INT UNSIGNED DEFAULT NULL COMMENT 'Legacy id of the pre-CB4 option this answer came from. Kept only so customizations that hung data off option ids can re-link it; nothing in ConfigBox reads it.',
	`ordering` INT DEFAULT NULL,
	`default` INT UNSIGNED NOT NULL DEFAULT '0',
	`published` INT UNSIGNED NOT NULL DEFAULT '1',
	`internal_name` VARCHAR(63) DEFAULT '',
	`sku` VARCHAR(60) NOT NULL DEFAULT '',
	`price` DECIMAL(20,4) NOT NULL DEFAULT '0.0000',
	`price_overrides` VARCHAR(1024) NOT NULL DEFAULT '[]',
	`price_recurring` DECIMAL(20,4) NOT NULL DEFAULT '0.0000',
	`price_recurring_overrides` VARCHAR(1024) NOT NULL DEFAULT '[]',
	`weight` DECIMAL(20,4) NOT NULL DEFAULT '0.0000',
	`was_price` DECIMAL(20,4) NOT NULL DEFAULT '0.0000',
	`was_price_recurring` DECIMAL(20,4) NOT NULL DEFAULT '0.0000',
	`option_custom_1` VARCHAR(255) NOT NULL DEFAULT '',
	`option_custom_2` VARCHAR(255) NOT NULL DEFAULT '',
	`option_custom_3` VARCHAR(255) NOT NULL DEFAULT '',
	`option_custom_4` VARCHAR(255) NOT NULL DEFAULT '',
	`available` VARCHAR(1) NOT NULL DEFAULT '0',
	`availibility_date` DATE DEFAULT NULL COMMENT 'UTC',
	`disable_non_available` VARCHAR(1) NOT NULL DEFAULT '0',
	`option_image` VARCHAR(200) NOT NULL DEFAULT '',
	`desc_display_method` VARCHAR(16) NOT NULL DEFAULT 'tooltip',
	`option_picker_image` VARCHAR(255) DEFAULT NULL,
	`visualization_image` VARCHAR(255) DEFAULT NULL,
	`visualization_stacking` INT DEFAULT '0',
	`visualization_view` VARCHAR(100) NOT NULL DEFAULT '',
	`confirm_deselect` INT DEFAULT '1',
	`calcmodel` INT UNSIGNED DEFAULT NULL,
	`price_calculation_overrides` VARCHAR(1024) NOT NULL DEFAULT '[]',
	`calcmodel_recurring` INT UNSIGNED DEFAULT NULL,
	`price_recurring_calculation_overrides` VARCHAR(1024) NOT NULL DEFAULT '[]',
	`calcmodel_weight` INT UNSIGNED DEFAULT NULL,
	`rules` TEXT NOT NULL,
	`assignment_custom_1` VARCHAR(255) NOT NULL DEFAULT '',
	`assignment_custom_2` VARCHAR(255) NOT NULL DEFAULT '',
	`assignment_custom_3` VARCHAR(255) NOT NULL DEFAULT '',
	`assignment_custom_4` VARCHAR(255) NOT NULL DEFAULT '',
	`shapediver_choice_value` VARCHAR(512) NOT NULL DEFAULT '',
	`display_while_disabled` VARCHAR(16) NOT NULL DEFAULT 'like_question',
	PRIMARY KEY (`id`),
	KEY `question_id` (`question_id`),
	KEY `option_id` (`option_id`),
	KEY `calcmodel` (`calcmodel`),
	KEY `calcmodel_recurring` (`calcmodel_recurring`),
	KEY `calcmodel_weight` (`calcmodel_weight`),
	KEY `published` (`published`),
	KEY `ordering` (`ordering`),
	KEY `sku` (`sku`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8 ROW_FORMAT=DYNAMIC");
$db->query();

// ---------------------------------------------------------------------------------------------------
// 2) Remap the strings, then 3) copy the data — both only while the answers table is still empty.
//
// The order is what makes a resumed run safe. The copy in step 3 is ONE InnoDB statement, so the answers
// table is either empty or complete, and it is filled LAST: "answers has rows" therefore means "the strings
// have moved too". The other way round (copy first) a run that died inside the remap would be skipped on
// resume for good, and running the remap a second time is not an option either — it would read the
// answer ids it just wrote as option ids and fan them out again.
// ---------------------------------------------------------------------------------------------------

$db->setQuery("SELECT COUNT(*) FROM `#__configbox_answers`");
$answersAreEmpty = ((int)$db->loadResult() === 0);

if ($answersAreEmpty) {

	// ------------------------------------------------------------------------------------------------
	// 2) Answer strings (name/description/…) are keyed by the OLD option id and must follow the fan-out.
	// ------------------------------------------------------------------------------------------------

	if (ConfigboxUpdateHelper::tableExists('#__configbox_strings')) {

		// The answer-keyed langTypes. 5/15/60/61 are what ConfigboxModelAdminAnswers declares; 28 (answer
		// contract) has no property definition on a stock install but IS answer-keyed — orderrecord.php
		// freezes it with $configuration->answer_id — so a site using it would keep option-keyed rows here.
		// Before this script every one of them is keyed by OPTION id and nothing else: the xref model never
		// had a translatable property, so no row of these types can legitimately carry an xref id yet.
		$answerLangTypes = '5, 15, 28, 60, 61';

		// Stage the new rows BEFORE deleting anything. Option ids and xref ids share one id space, so
		// reading #__configbox_strings while writing to it risks re-reading a row just written for
		// answer_id = N as if it were the source row for option_id = N, fanning it out twice.
		//
		// The staged table doubles as the resume marker. It is built under a scratch name and only RENAMED
		// to its final name once it is complete, so "the final name exists" means "everything legitimate is
		// safely staged, the strings table may already be half rewritten — do NOT stage again, finish from
		// here". Without it, a run that died after the DELETE below would re-stage from a strings table
		// that no longer holds the source rows, and lose every answer title.
		if (ConfigboxUpdateHelper::tableExists('#__cb_tmp_answer_strings_staged') == false) {

			$db->setQuery("DROP TABLE IF EXISTS `#__cb_tmp_answer_strings`");
			$db->query();

			// CREATE TABLE LIKE clones the live column types — restating them here would silently truncate
			// text or keys whenever the strings table's definition changes.
			$db->setQuery("CREATE TABLE `#__cb_tmp_answer_strings` LIKE `#__configbox_strings`");
			$db->query();

			// The join to the xref IS the fan-out: a shared option yields one staged row per answer. It
			// cannot trip the cloned UNIQUE key: an xref has one option_id, and the source rows are unique
			// per (type, option id, language_tag).
			$db->setQuery("
			INSERT INTO `#__cb_tmp_answer_strings` (`type`, `key`, `language_tag`, `text`)
			SELECT s.`type`, x.`id`, s.`language_tag`, s.`text`
			FROM `#__configbox_strings` AS s
			JOIN `#__configbox_xref_element_option` AS x ON x.`option_id` = s.`key`
			WHERE s.`type` IN (".$answerLangTypes.")");
			$db->query();

			// Strings whose option row is gone. Deleting an option did not always take its strings along,
			// so long-lived sites carry thousands of these. Counted only to be able to say so in the log.
			$db->setQuery("
			SELECT COUNT(*)
			FROM `#__configbox_strings` AS s
			LEFT JOIN `#__configbox_options` AS o ON o.`id` = s.`key`
			WHERE s.`type` IN (".$answerLangTypes.") AND o.`id` IS NULL");
			$orphanCount = (int)$db->loadResult();

			if ($orphanCount > 0) {
				KLog::log('3.5.3 collapse: '.$orphanCount.' answer string(s) (langTypes '.$answerLangTypes.') belong to options that no longer exist. They are discarded, not remapped - their key is a dead option id, and keeping them would let them pose as the string of whichever answer happens to get the same number.', 'upgrade_errors');
			}

			$db->setQuery("RENAME TABLE `#__cb_tmp_answer_strings` TO `#__cb_tmp_answer_strings_staged`");
			$db->query();

		}

		// Drop EVERY row of these langTypes, not just those whose option still exists. Everything that
		// has an answer to go to is staged; what is left over is keyed by a dead option id. Such a
		// leftover must not survive: xref ids come from the same number range, so a dead option's
		// key = N is indistinguishable from "the string of answer N" the moment the rows below arrive —
		// it would either collide with the staged row on the UNIQUE key (type, key, language_tag) or,
		// if allowed to win, give answer N the title of an unrelated, deleted option. The right text
		// would be gone by then, with nothing left to repair it from.
		$db->setQuery("DELETE FROM `#__configbox_strings` WHERE `type` IN (".$answerLangTypes.")");
		$db->query();

		// No guard against existing rows: the DELETE above left none of these types, and the staged rows
		// are unique among themselves. On a resumed run the DELETE also removes what an interrupted
		// INSERT had already written, so this always starts from zero.
		$db->setQuery("
		INSERT INTO `#__configbox_strings` (`type`, `key`, `language_tag`, `text`)
		SELECT t.`type`, t.`key`, t.`language_tag`, t.`text`
		FROM `#__cb_tmp_answer_strings_staged` AS t");
		$db->query();

		// The staged table is NOT dropped here — it goes after the copy below. Until answers has rows a
		// resumed run comes back into this block, and it is the staged table that tells it not to stage
		// from the already remapped strings.

	}

	// ------------------------------------------------------------------------------------------------
	// 3) Copy the data.
	//
	// LEFT JOIN, not INNER: an xref whose option_id is NULL/dangling must still become an answer (losing
	// it would silently drop a configurable answer from a live product). COALESCE supplies the column
	// defaults for that case. Options with no xref row are intentionally not carried over — they are
	// unreachable.
	// ------------------------------------------------------------------------------------------------

	$db->setQuery("
	INSERT INTO `#__configbox_answers` (
		`id`, `question_id`, `option_id`, `ordering`, `default`, `published`, `internal_name`,
		`sku`, `price`, `price_overrides`, `price_recurring`, `price_recurring_overrides`, `weight`,
		`was_price`, `was_price_recurring`,
		`option_custom_1`, `option_custom_2`, `option_custom_3`, `option_custom_4`,
		`available`, `availibility_date`, `disable_non_available`, `option_image`, `desc_display_method`,
		`option_picker_image`, `visualization_image`, `visualization_stacking`, `visualization_view`,
		`confirm_deselect`, `calcmodel`, `price_calculation_overrides`, `calcmodel_recurring`,
		`price_recurring_calculation_overrides`, `calcmodel_weight`, `rules`,
		`assignment_custom_1`, `assignment_custom_2`, `assignment_custom_3`, `assignment_custom_4`,
		`shapediver_choice_value`, `display_while_disabled`
	)
	SELECT
		x.`id`, x.`element_id`, x.`option_id`, x.`ordering`, x.`default`, x.`published`, x.`internal_name`,
		COALESCE(o.`sku`, ''), COALESCE(o.`price`, 0), COALESCE(o.`price_overrides`, '[]'),
		COALESCE(o.`price_recurring`, 0), COALESCE(o.`price_recurring_overrides`, '[]'), COALESCE(o.`weight`, 0),
		COALESCE(o.`was_price`, 0), COALESCE(o.`was_price_recurring`, 0),
		COALESCE(o.`option_custom_1`, ''), COALESCE(o.`option_custom_2`, ''),
		COALESCE(o.`option_custom_3`, ''), COALESCE(o.`option_custom_4`, ''),
		COALESCE(o.`available`, '0'), o.`availibility_date`, COALESCE(o.`disable_non_available`, '0'),
		COALESCE(o.`option_image`, ''), COALESCE(o.`desc_display_method`, 'tooltip'),
		x.`option_picker_image`, x.`visualization_image`, x.`visualization_stacking`, x.`visualization_view`,
		x.`confirm_deselect`, x.`calcmodel`, x.`price_calculation_overrides`, x.`calcmodel_recurring`,
		x.`price_recurring_calculation_overrides`, x.`calcmodel_weight`, x.`rules`,
		x.`assignment_custom_1`, x.`assignment_custom_2`, x.`assignment_custom_3`, x.`assignment_custom_4`,
		x.`shapediver_choice_value`, x.`display_while_disabled`
	FROM `#__configbox_xref_element_option` AS x
	LEFT JOIN `#__configbox_options` AS o ON o.`id` = x.`option_id`");
	$db->query();

}

// The remap is sealed by the rows in #__configbox_answers now, so the staging tables have done their job.
// Outside the block above on purpose: a run that died right after the copy comes back with answers filled.
$db->setQuery("DROP TABLE IF EXISTS `#__cb_tmp_answer_strings`");
$db->query();

$db->setQuery("DROP TABLE IF EXISTS `#__cb_tmp_answer_strings_staged`");
$db->query();

// ---------------------------------------------------------------------------------------------------
// 4) The frozen order layer — NOT here. It lives in 3.6.3.
//
// #__cbcheckout_order_configurations still carries the pre-CB4 xref_id/option_id at this point. Renaming
// it to answer_id is what makes checkout work again, but it deliberately does NOT happen in this script:
// every database collapsed before that migration was written is already past 3.5.3, and update scripts
// only run when their version is greater than the recorded one — so a copy here would reach fresh
// installs only and leave every upgraded site with a dead checkout.
//
// 3.6.3 owns it, for both paths: a fresh install replays this chain and reaches 3.6.3 a few scripts
// later, and the block only reads the frozen tables' own columns, so running it after the live collapse
// is equivalent. Keep it in one place — two copies of that SQL would be free to drift apart.
// ---------------------------------------------------------------------------------------------------

// ---------------------------------------------------------------------------------------------------
// 5) Re-add the calcmodel FKs the xref had. question_id and option_id are deliberately left as plain
//    indexed columns, matching the shipped CB4 schema.
// ---------------------------------------------------------------------------------------------------

$addCalcFk = function($column) use ($db) {
	if (ConfigboxUpdateHelper::getFkConstraintName('#__configbox_answers', $column) !== '') {
		return;
	}
	$db->setQuery("ALTER TABLE `#__configbox_answers` ADD FOREIGN KEY (`".$column."`) REFERENCES `#__configbox_calculations` (`id`) ON DELETE SET NULL ON UPDATE CASCADE");
	$db->query();
};

$addCalcFk('calcmodel');
$addCalcFk('calcmodel_recurring');
$addCalcFk('calcmodel_weight');

/**
 * Inbound foreign keys held by other tables on a retiring core table. No referential-action columns:
 * constraints found here only ever get DROPPED, never re-created (see the policy note below).
 * information_schema stores real table names, hence the live prefix.
 */
$findInboundFks = function($referencedTable) use ($db) {
	$liveName = $db->getEscaped(str_replace('#__', $db->getPrefix(), $referencedTable));
	$db->setQuery("
	SELECT k.`TABLE_NAME` AS tbl, k.`COLUMN_NAME` AS col, k.`CONSTRAINT_NAME` AS name
	FROM `information_schema`.`KEY_COLUMN_USAGE` AS k
	WHERE k.`CONSTRAINT_SCHEMA` = DATABASE()
	AND k.`REFERENCED_TABLE_NAME` = '".$liveName."'
	AND k.`TABLE_NAME` != '".$liveName."'");
	return $db->loadObjectList();
};

/**
 * The customization-table contract (see docs/migration-to-cb4/): `#__configbox_external_*` is the
 * DOCUMENTED convention for customization side tables. Constraints such tables hold on the two retiring
 * core tables are REMOVED by this migration - and deliberately NOT re-created; re-adding constraints on
 * behalf of schema the core does not own is brittle. Data and id columns stay untouched (answer ids are
 * the old xref ids), so a site that wants the integrity back re-adds the constraint from its own
 * customization update script. The docs state that FKs may get removed.
 *
 * Tables OUTSIDE the convention are not touched at all. If such a table holds an FK on a table this
 * script drops, the DROP TABLE below fails and the migration freezes - that is deliberate: the site
 * owns that constraint and must remove or re-point it itself, then re-run the migration.
 */
$isExternalTable = function($liveTbl) use ($db) {
	return (strpos($liveTbl, $db->getPrefix().'configbox_external_') === 0);
};

// ---------------------------------------------------------------------------------------------------
// 6) Retire the xref. Constraints #__configbox_external_* tables hold on it are removed (not
//    re-created - see the policy note above; answer ids are the old xref ids, so the columns still
//    match #__configbox_answers.id if a site wants to re-add the FK itself). The xref's own FK to
//    #__configbox_options goes down with the table, which is why this loop only ever sees
//    customization constraints.
// ---------------------------------------------------------------------------------------------------

foreach ($findInboundFks('#__configbox_xref_element_option') as $fk) {

	if ($isExternalTable($fk->tbl) == false) {
		KLog::log('3.5.3 collapse: table "'.$fk->tbl.'" holds FK "'.$fk->name.'" ('.$fk->col.') on the xref table but does NOT follow the #__configbox_external_* customization convention, so this migration will not touch it. The DROP TABLE of the xref below will FAIL until the site removes or re-points this constraint itself (answer ids are the old xref ids, so re-pointing '.$fk->col.' at #__configbox_answers.id preserves the data relationship). Fix it, then re-run the migration.', 'upgrade_errors');
		continue;
	}

	$db->setQuery("ALTER TABLE `".$fk->tbl."` DROP FOREIGN KEY `".$fk->name."`");
	$db->query();

	KLog::log('3.5.3 collapse: removed FK "'.$fk->name.'" ('.$fk->tbl.'.'.$fk->col.' -> xref table) because the xref table is going away. Removed only - not re-created, by policy (see docs/migration-to-cb4/). The data is untouched and answer ids are the old xref ids, so '.$fk->col.' still matches #__configbox_answers.id - re-add the constraint from a customization update script if you want the integrity enforced again.', 'upgrade_errors');

}

$db->setQuery("DROP TABLE IF EXISTS `#__configbox_xref_element_option`");
$db->query();

// ---------------------------------------------------------------------------------------------------
// 7) Retire the options table. Same policy: external_* constraints removed (data untouched), anything
//    else left for the site to handle.
// ---------------------------------------------------------------------------------------------------

foreach ($findInboundFks('#__configbox_options') as $fk) {

	if ($isExternalTable($fk->tbl) == false) {
		KLog::log('3.5.3 collapse: table "'.$fk->tbl.'" holds FK "'.$fk->name.'" ('.$fk->col.') on #__configbox_options but does NOT follow the #__configbox_external_* customization convention, so this migration will not touch it. The DROP TABLE of #__configbox_options below will FAIL until the site removes this constraint itself. Fix it, then re-run the migration.', 'upgrade_errors');
		continue;
	}

	$db->setQuery("ALTER TABLE `".$fk->tbl."` DROP FOREIGN KEY `".$fk->name."`");
	$db->query();

	KLog::log('3.5.3 collapse: removed FK "'.$fk->name.'" ('.$fk->tbl.'.'.$fk->col.') because #__configbox_options is going away. The table and its rows are untouched, but '.$fk->col.' now points at ids that no longer exist. #__configbox_answers.option_id maps each old option id to the answer(s) it became - use it to re-link this data from a customization update script.', 'upgrade_errors');

}

$db->setQuery("DROP TABLE IF EXISTS `#__configbox_options`");
$db->query();
