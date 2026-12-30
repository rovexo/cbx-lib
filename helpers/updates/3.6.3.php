<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * Update 3.6.3 — migrate the frozen order layer into the CB4 vocabulary.
 *
 * #__cbcheckout_order_configurations carried BOTH ids — xref_id (the selection) and option_id (the
 * shared definition). CB4 keeps one: answer_id. ConfigboxModelOrderRecord::createOrderRecord() writes
 * $configuration->answer_id when an order is placed, so until this rename lands, CHECKOUT FATALS on
 * every order with "Unknown column 'answer_id' in 'field list'". This is not cosmetic tidy-up — an
 * install that has not run this cannot take an order at all.
 *
 * WHY THIS IS ITS OWN SCRIPT, above 3.6.2, rather than living in 3.5.3 where the rest of the collapse
 * happens: update scripts only run when their version is GREATER than the recorded
 * latest_update_version. Every database that collapsed before this migration was written — i.e. every
 * install already on 3.6.x, plus the dev/test databases collapsed by hand during CB4 development — is
 * past 3.5.3 and would never see it. Putting it in 3.5.3 reaches fresh installs only, and silently
 * leaves every upgraded site with a dead checkout. Same trap that forced 3.6.2 into existence for
 * answers.option_id.
 *
 * It lives here ONLY — deliberately not duplicated in 3.5.3 — because a fresh install replays the whole
 * chain (installFresh() stamps 3.3.3.10, then 3.5.3 collapses and this runs a few scripts later), so one
 * copy serves both paths. Nothing between 3.5.3 and here touches #__cbcheckout_order_configurations, and
 * the block below only reads the frozen tables' own columns, so running it later than the live collapse
 * is equivalent. Two copies of this SQL would be free to drift, and a fresh-install path that diverges
 * from the upgrade path is exactly the class of bug this whole migration has already produced once.
 *
 * Order matters inside the block: the frozen order strings are re-keyed FIRST, while both option_id and
 * xref_id are still on the row to map between. Then the columns are renamed/dropped.
 *
 * Idempotent: the whole thing is guarded on option_id still existing, so it no-ops once it has run. That
 * guard is load-bearing rather than belt-and-braces — option ids and xref ids share one id space, so a
 * second unguarded pass could re-key strings that are already answer-keyed.
 */

defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

// Nothing to migrate on an install that never had the frozen order layer.
if (ConfigboxUpdateHelper::tableExists('#__cbcheckout_order_configurations') == false) {
	return;
}

if (ConfigboxUpdateHelper::tableFieldExists('#__cbcheckout_order_configurations', 'option_id')) {

	if (ConfigboxUpdateHelper::tableExists('#__cbcheckout_order_strings')) {

		// Same langTypes as the live strings above: whatever orderrecord.php freezes with answer_id.
		$orderAnswerLangTypes = '5, 15, 28, 60, 61';

		// The map from an order's option ids to the xref ids they became, with the option id typed like
		// the strings' `key` column. The staging used to join the configurations straight onto the
		// strings with `c.option_id = s.key` - an integer against a varchar - and MySQL cannot use the
		// strings' key index for that comparison: on a site with 11,000 orders it examined 11 million
		// rows for the staging and 11 million again for the delete, 19 of this script's 21 seconds.
		// Two varchar columns of the same collation make it an index lookup. Three columns in the key
		// on purpose: one order can carry the same option through two different answers, and both
		// answers need the string (the DISTINCT below has always kept both).
		$db->setQuery("SHOW FULL COLUMNS FROM `#__cbcheckout_order_strings` LIKE 'key'");
		$keyColumn = $db->loadObject();
		$keyType = ($keyColumn && !empty($keyColumn->Type)) ? $keyColumn->Type : 'varchar(255)';
		$keyCharsetAndCollation = '';
		if ($keyColumn && !empty($keyColumn->Collation) && strpos($keyColumn->Collation, '_') !== false) {
			$keyCharsetAndCollation = " CHARACTER SET ".substr($keyColumn->Collation, 0, strpos($keyColumn->Collation, '_'))." COLLATE ".$keyColumn->Collation;
		}

		$db->setQuery("DROP TABLE IF EXISTS `#__cb_tmp_order_option_map`");
		$db->query();

		$db->setQuery("
		CREATE TABLE `#__cb_tmp_order_option_map` (
			`order_id` INT UNSIGNED NOT NULL,
			`option_key` ".$keyType.$keyCharsetAndCollation." NOT NULL,
			`xref_id` INT UNSIGNED NOT NULL,
			PRIMARY KEY (`order_id`, `option_key`, `xref_id`)
		) ENGINE=InnoDB");
		$db->query();

		$db->setQuery("
		INSERT IGNORE INTO `#__cb_tmp_order_option_map` (`order_id`, `option_key`, `xref_id`)
		SELECT p.`order_id`, CAST(c.`option_id` AS CHAR), c.`xref_id`
		FROM `#__cbcheckout_order_configurations` AS c
		JOIN `#__cbcheckout_order_positions` AS p ON p.`id` = c.`position_id`
		WHERE c.`option_id` IS NOT NULL AND c.`xref_id` IS NOT NULL");
		$db->query();

		// `table` is stored prefix-stripped ("configbox_strings") — copyTranslationToOrder() does
		// str_replace('#__','',...) — so this comparison is prefix-independent.
		$orderStringsJoin = "
		FROM `#__cbcheckout_order_strings` AS s
		JOIN `#__cb_tmp_order_option_map` AS m ON m.`order_id` = s.`order_id` AND m.`option_key` = s.`key`
		WHERE s.`table` = 'configbox_strings' AND s.`type` IN (".$orderAnswerLangTypes.")";

		// Stage before deleting, for the id-space reason above.
		$db->setQuery("DROP TABLE IF EXISTS `#__cb_tmp_order_strings`");
		$db->query();

		$db->setQuery("CREATE TABLE `#__cb_tmp_order_strings` LIKE `#__cbcheckout_order_strings`");
		$db->query();

		// DISTINCT is load-bearing: an order with two positions of the same product has two config rows
		// carrying the SAME xref_id, so the join yields the identical staged row twice and the table's
		// PRIMARY KEY (order_id, table, type, key, language_tag) would reject the second.
		$db->setQuery("
		INSERT INTO `#__cb_tmp_order_strings` (`order_id`, `table`, `type`, `key`, `language_tag`, `text`)
		SELECT DISTINCT s.`order_id`, s.`table`, s.`type`, m.`xref_id`, s.`language_tag`, s.`text`
		".$orderStringsJoin);
		$db->query();

		$db->setQuery("DELETE s ".$orderStringsJoin);
		$db->query();

		$db->setQuery("
		INSERT INTO `#__cbcheckout_order_strings` (`order_id`, `table`, `type`, `key`, `language_tag`, `text`)
		SELECT t.`order_id`, t.`table`, t.`type`, t.`key`, t.`language_tag`, t.`text`
		FROM `#__cb_tmp_order_strings` AS t
		WHERE NOT EXISTS (
			SELECT 1 FROM `#__cbcheckout_order_strings` AS existing
			WHERE existing.`order_id` = t.`order_id` AND existing.`table` = t.`table`
			AND existing.`type` = t.`type` AND existing.`key` = t.`key`
			AND existing.`language_tag` = t.`language_tag`
		)");
		$db->query();

		$db->setQuery("DROP TABLE IF EXISTS `#__cb_tmp_order_strings`");
		$db->query();

		$db->setQuery("DROP TABLE IF EXISTS `#__cb_tmp_order_option_map`");
		$db->query();

	}

	// One ALTER for everything below. The frozen configurations are the largest table an install has
	// (one row per order line answer - 400,000 on a site with 11,000 orders), and every ALTER TABLE
	// rebuilds it; as three statements this took most of the script's 19 s.
	$alterations = array();

	// xref_id -> answer_id (the id is unchanged; only the name is wrong for CB4).
	if (ConfigboxUpdateHelper::tableFieldExists('#__cbcheckout_order_configurations', 'xref_id')) {

		$alterations[] = "CHANGE `xref_id` `answer_id` INT UNSIGNED DEFAULT NULL";

		if (ConfigboxUpdateHelper::keyExists('#__cbcheckout_order_configurations', 'xref_id')) {
			$alterations[] = "DROP INDEX `xref_id`";
			$alterations[] = "ADD KEY `answer_id` (`answer_id`)";
		}

	}

	// The shared definition an order line came from no longer exists as an entity, and answer_id already
	// carries the identity, so this is dropped rather than kept as a breadcrumb (answers.option_id is the
	// breadcrumb for customization data; a frozen order line has nothing to re-link).
	$alterations[] = "DROP COLUMN `option_id`";

	$db->setQuery("ALTER TABLE `#__cbcheckout_order_configurations` ".implode(", ", $alterations));
	$db->query();

}
