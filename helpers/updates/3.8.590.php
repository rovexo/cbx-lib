<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();
/**
 * 3.8.590 - the accessibility statement and the imprint get language types of their own.
 *
 * Store information's accessibilitystatement (langType 165) and imprint (166) shared their types with the questions'
 * info_unit_1 and info_unit_2 (164 + n, "Text with calculated values"). A string is keyed by type and record id, so the
 * store (id 1) and question 1 wrote into one row: saving question 1 or importing a product whose first question is
 * new as id 1 deleted the store's imprint and accessibility statement, and question 1 showed the imprint as its unit.
 * Found by journey F15 on a fresh install, where the imported sample's question is id 1.
 *
 *   accessibilitystatement   165 -> 171
 *   imprint                  166 -> 172
 *
 * A row of 165/166 keyed by a store's id is the store's text where it is HTML (a unit never is): it moves. A language
 * that has no text afterwards takes the latest kept version of it (#__cbx_legal_text_version) where that is HTML, which
 * brings back a text the collision had deleted; a store that emptied its text on purpose has an empty latest version and
 * stays without. The questions' unit rows stay where they are.
 *
 * Idempotent: rows are copied with INSERT IGNORE, and a language that has the new type already keeps it.
 *
 * Variables here live in ConfigboxUpdateHelper::runUpdateScripts()'s scope (its $version is read after this script):
 * they carry a suffix of their own.
 */
$db = KenedoPlatform::getDb();

$moves3890 = array(
	'accessibility' => array('from' => 165, 'to' => 171),
	'imprint'       => array('from' => 166, 'to' => 172),
);

$db->setQuery("SELECT `id` FROM `#__configbox_shopdata`");
$storeIds3890 = array();
foreach ((array) $db->loadObjectList() as $storeRow3890) {
	$storeIds3890[] = (int) $storeRow3890->id;
}

$hasVersions3890 = ConfigboxUpdateHelper::tableExists('#__cbx_legal_text_version');

foreach ($storeIds3890 as $storeId3890) {

	foreach ($moves3890 as $textKey3890 => $move3890) {

		// The store's own rows of the shared type: HTML is the store's text, a plain word is a question's unit
		$db->setPreparedQuery("INSERT IGNORE INTO `#__configbox_strings` (`type`, `key`, `language_tag`, `text`)
			SELECT :to, `key`, `language_tag`, `text` FROM `#__configbox_strings` WHERE `type` = :from AND `key` = :store AND `text` LIKE '%<%>%'",
			array('to' => $move3890['to'], 'from' => $move3890['from'], 'store' => $storeId3890));
		$db->query();

		$db->setPreparedQuery("DELETE FROM `#__configbox_strings` WHERE `type` = :from AND `key` = :store AND `text` LIKE '%<%>%'",
			array('from' => $move3890['from'], 'store' => $storeId3890));
		$db->query();

		if (!$hasVersions3890) {
			continue;
		}

		// A language without the text now: its latest kept version, where that is HTML
		$db->setPreparedQuery("SELECT v.`language_tag`, v.`content` FROM `#__cbx_legal_text_version` v
			WHERE v.`store_id` = :store AND v.`text_key` = :textKey AND v.`content` LIKE '%<%>%'
			AND v.`id` = (SELECT MAX(v2.`id`) FROM `#__cbx_legal_text_version` v2 WHERE v2.`store_id` = v.`store_id` AND v2.`text_key` = v.`text_key` AND v2.`language_tag` = v.`language_tag`)",
			array('store' => $storeId3890, 'textKey' => $textKey3890));

		foreach ((array) $db->loadObjectList() as $kept3890) {
			$db->setPreparedQuery("INSERT IGNORE INTO `#__configbox_strings` (`type`, `key`, `language_tag`, `text`) VALUES (:to, :store, :tag, :text)",
				array('to' => $move3890['to'], 'store' => $storeId3890, 'tag' => (string) $kept3890->language_tag, 'text' => (string) $kept3890->content));
			$db->query();
		}
	}
}

ConfigboxCacheHelper::purgeCache();
