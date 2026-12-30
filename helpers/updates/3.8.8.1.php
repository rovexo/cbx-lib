<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/*
 * Contact people for the recommendations the journal analysis produces.
 *
 * NUMBERED 3.8.8.1 because plain 3.8.8 went to the payments subsystem in a parallel branch and the
 * two landed the same day. A point release rather than the next free integer on purpose: it keeps
 * this script BEFORE 3.8.9, which is where it belongs - 3.8.9 builds the backlog these contacts
 * are mailed from, and the feature reads as one sequence rather than straddling someone else's
 * work. version_compare sorts 3.8.8 < 3.8.8.1 < 3.8.9, which is exactly the intent.
 *
 * The Insights report writes each of its five sections FOR a named audience, but there was no way
 * out of the admin: someone had to read all five and forward the relevant one by hand. The
 * Recommendations screen mails them instead, which needs somewhere to keep who each audience
 * actually is - two columns per stakeholder, on the AI settings table the rest of the feature's
 * settings already live in.
 *
 * Empty is the meaningful default: an unset contact simply leaves that stakeholder's send button
 * disabled, and the recommendations stay readable in the admin either way. Nothing here starts
 * mailing anyone on upgrade.
 *
 * No COLLATE clause on the added columns on purpose - ADD COLUMN inherits the table's charset, and
 * #__configbox_config_ai is already utf8mb4 / utf8mb4_unicode_ci (3.8.3 repaired it). Naming the
 * charset here without a collation would be the trap the charset guidance warns about.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_config_ai')) {

	// Suffixes match ConfigboxChatOutreachHelper::STAKEHOLDERS[...]['settingSuffix'] and the
	// property definitions in models/config.php. Keep the three in step.
	$suffixes = array('catalog', 'product_owner', 'developers', 'vendor', 'team');

	foreach ($suffixes as $suffix) {

		foreach (array('name', 'email') as $part) {

			$column = 'ai_contact_'.$suffix.'_'.$part;

			if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_config_ai', $column) == false) {
				$db->setQuery("ALTER TABLE `#__configbox_config_ai` ADD `".$column."` VARCHAR(255) NULL DEFAULT ''");
				$db->query();
			}

		}

	}

}
