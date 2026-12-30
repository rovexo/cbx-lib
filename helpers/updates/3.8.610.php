<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();
/**
 * 3.8.610 - the rest of 3.8.590: an accessibility statement or imprint written as plain text.
 *
 * 3.8.590 gave Store information's accessibilitystatement and imprint the language types 171 and 172 (they shared
 * 165 and 166 with the questions' info_unit_1 and info_unit_2) and moved the store's rows that are HTML. A text
 * written through the entity API or the CLI can be plain, though, and such a row stayed on 165/166 where the store no
 * longer reads it: the page showed nothing.
 *
 * A row of 165/166 is keyed by a record id, and a store's id is also a question's id, so each remaining row is either
 * the store's text or a question's unit. This script moves a row keyed by a store's id when one of these holds:
 *
 *  - its text is one of the store's kept versions of that legal text (#__cbx_legal_text_version, same language):
 *    it is the store's text for certain;
 *  - the text is longer than 200 characters: no unit is that long, so it is a legal text that overwrote the unit;
 *  - no question with that id is a "Text with calculated values" (question_type `calculatedinfo`), so no record reads
 *    the row as a unit - unless a question with that id exists and the text is 30 characters or shorter, which is the
 *    look of a unit left over from when the question was a calculatedinfo one (an imprint is never that short).
 *
 * Every other row - a short text of a question with the store's id - is that question's unit and stays where it is.
 * Rows keyed by an id no store has are units and are not looked at.
 *
 * A language that already has the new type (3.8.590 moved it, or the store saved since) keeps its text: the row is
 * copied with INSERT IGNORE, and the old row is deleted only where the copy is there now with the same text, or the
 * new row is not empty (the store's newer text wins; the old one is the store's too and is read by nobody).
 *
 * Idempotent: a second run finds no rows to move.
 *
 * Variables here live in ConfigboxUpdateHelper::runUpdateScripts()'s scope: they carry a suffix of their own.
 */
$db = KenedoPlatform::getDb();

$moves38600 = array(
	'accessibility' => array('from' => 165, 'to' => 171),
	'imprint'       => array('from' => 166, 'to' => 172),
);

$db->setQuery("SELECT `id` FROM `#__configbox_shopdata`");
$storeIds38600 = array();
foreach ((array) $db->loadObjectList() as $storeRow38600) {
	$storeIds38600[] = (int) $storeRow38600->id;
}

$hasQuestionType38600 = ConfigboxUpdateHelper::tableFieldExists('#__configbox_questions', 'question_type');
$hasVersions38600 = ConfigboxUpdateHelper::tableExists('#__cbx_legal_text_version');

foreach ($storeIds38600 as $storeId38600) {

	// The question with the store's id, if any, and its type
	$questionType38600 = null;
	if ($hasQuestionType38600) {
		$db->setPreparedQuery("SELECT `question_type` FROM `#__configbox_questions` WHERE `id` = :id", array('id' => $storeId38600));
		$questionType38600 = $db->loadResult();
	}
	$questionExists38600 = ($questionType38600 !== null && $questionType38600 !== false);
	$unitOwner38600 = ($questionExists38600 && (string) $questionType38600 === 'calculatedinfo');

	foreach ($moves38600 as $textKey38600 => $move38600) {

		$db->setPreparedQuery("SELECT `language_tag`, `text` FROM `#__configbox_strings` WHERE `type` = :from AND `key` = :store AND `text` <> ''",
			array('from' => $move38600['from'], 'store' => $storeId38600));
		$rows38600 = (array) $db->loadObjectList();

		foreach ($rows38600 as $row38600) {

			$tag38600 = (string) $row38600->language_tag;
			$text38600 = (string) $row38600->text;
			$length38600 = function_exists('mb_strlen') ? mb_strlen($text38600, 'UTF-8') : strlen($text38600);

			$isKeptVersion38600 = false;
			if ($hasVersions38600) {
				$db->setPreparedQuery("SELECT COUNT(*) FROM `#__cbx_legal_text_version`
					WHERE `store_id` = :store AND `text_key` = :textKey AND `language_tag` = :tag AND `content_hash` = :hash",
					array('store' => $storeId38600, 'textKey' => $textKey38600, 'tag' => $tag38600, 'hash' => hash('sha256', $text38600)));
				$isKeptVersion38600 = ((int) $db->loadResult() > 0);
				if (!$isKeptVersion38600) {
					$db->setPreparedQuery("SELECT COUNT(*) FROM `#__cbx_legal_text_version`
						WHERE `store_id` = :store AND `text_key` = :textKey AND `language_tag` = :tag AND `content` = :text",
						array('store' => $storeId38600, 'textKey' => $textKey38600, 'tag' => $tag38600, 'text' => $text38600));
					$isKeptVersion38600 = ((int) $db->loadResult() > 0);
				}
			}

			if ($isKeptVersion38600) {
				$isStoreText38600 = true;
			}
			elseif ($length38600 > 200) {
				$isStoreText38600 = true;
			}
			elseif (!$unitOwner38600) {
				$isStoreText38600 = !($questionExists38600 && $length38600 <= 30);
			}
			else {
				$isStoreText38600 = false;
			}

			if (!$isStoreText38600) {
				continue;
			}

			$db->setPreparedQuery("INSERT IGNORE INTO `#__configbox_strings` (`type`, `key`, `language_tag`, `text`) VALUES (:to, :store, :tag, :text)",
				array('to' => $move38600['to'], 'store' => $storeId38600, 'tag' => $tag38600, 'text' => $text38600));
			$db->query();

			// Delete the old row only once the new type holds a text for that language
			$db->setPreparedQuery("SELECT `text` FROM `#__configbox_strings` WHERE `type` = :to AND `key` = :store AND `language_tag` = :tag",
				array('to' => $move38600['to'], 'store' => $storeId38600, 'tag' => $tag38600));
			$newText38600 = $db->loadResult();

			if ($newText38600 !== null && $newText38600 !== false && (string) $newText38600 !== '') {
				$db->setPreparedQuery("DELETE FROM `#__configbox_strings` WHERE `type` = :from AND `key` = :store AND `language_tag` = :tag",
					array('from' => $move38600['from'], 'store' => $storeId38600, 'tag' => $tag38600));
				$db->query();
			}
		}
	}
}

ConfigboxCacheHelper::purgeCache();
