<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * Update 3.6.2 — make sure #__configbox_answers.option_id exists on every install.
 *
 * 3.5.3 (the option/xref collapse) creates the answers table with the legacy `option_id` breadcrumb, and
 * guards for it internally. But update scripts only run when their version is GREATER than the recorded
 * latest_update_version, so a database that was already past 3.5.3 — one collapsed by hand during CB4
 * development, or upgraded with a build of 3.5.3 from before the column was added — never sees that guard
 * and ends up without the column. This script exists purely to close that gap, which is why it carries a
 * version above 3.6.1 rather than living in 3.5.3.
 *
 * There is nothing to populate it from here (the xref/options tables are long gone by definition), so the
 * column stays NULL on such installs. That is the honest value: the database no longer knows which option
 * an answer came from. Sites collapsed BY 3.5.3 have it filled in properly.
 *
 * Idempotent and safe on every path: no-op when the column/key is already there (the normal case), and
 * skipped entirely on an install that has no answers table yet.
 */

defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_answers') == false) {
	return;
}

$optionIdComment = 'Legacy id of the pre-CB4 option this answer came from. Kept only so customizations that hung data off option ids can re-link it; nothing in ConfigBox reads it.';

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_answers', 'option_id') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_answers` ADD COLUMN `option_id` INT UNSIGNED DEFAULT NULL COMMENT '".$db->getEscaped($optionIdComment)."' AFTER `question_id`");
	$db->query();
	KLog::log('3.6.2: added the legacy #__configbox_answers.option_id column. It is NULL here - this database was collapsed before the column existed, so the old option ids are not recoverable. Customizations that keyed off option ids cannot be re-linked automatically on this install.', 'upgrade_errors');
}

if (ConfigboxUpdateHelper::keyExists('#__configbox_answers', 'option_id') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_answers` ADD KEY `option_id` (`option_id`)");
	$db->query();
}
