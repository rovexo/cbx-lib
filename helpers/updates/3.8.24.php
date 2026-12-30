<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * The chat advisor's greeting becomes translatable.
 *
 * It is the first message a VISITOR reads in the panel, and it was one string for the whole store:
 * on a multilingual site a German visitor was greeted in English the moment an owner customised it.
 * The built-in default comes from KText and was always translated, which is why only stores that had
 * set their own greeting were affected — and why nobody noticed.
 *
 * The value moves into `#__configbox_strings` under langType 131, seeded into EVERY active language
 * so the store keeps saying exactly what it said before this ran; the owner can then translate the
 * copies at leisure. The `ai_greeting` column is deliberately left in place and simply stops being
 * read: dropping it would make this migration unrepeatable and take the old value with it, and one
 * unused TEXT column on a single-row table costs nothing.
 *
 * Idempotent by checking for an existing string row per language.
 *
 * @see ConfigboxModelConfig  the `ai_greeting` property definition
 * @see ConfigboxChatAdvisorHelper::getSettings  the read
 */

$db = KenedoPlatform::getDb();

const CBX_GREETING_LANG_TYPE = 131;

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_config_ai', 'ai_greeting') == false) {
	return;
}

$db->setQuery("SELECT `config_id`, `ai_greeting` FROM `#__configbox_config_ai`");
$rows = (array) $db->loadObjectList();

// Every language the store runs, so the greeting is present whichever one a visitor arrives in.
$languages = KenedoPlatform::p()->getLanguages();

foreach ($rows as $row) {

	$greeting = isset($row->ai_greeting) ? trim((string) $row->ai_greeting) : '';

	// Nothing customised: the built-in KText default already applies, in every language.
	if ($greeting === '') {
		continue;
	}

	foreach ((array) $languages as $language) {

		$tag = is_object($language) ? $language->tag : (string) $language;

		if ($tag === '') {
			continue;
		}

		$db->setPreparedQuery("
			SELECT COUNT(*) FROM `#__configbox_strings`
			WHERE `type` = ? AND `key` = ? AND `language_tag` = ?",
			array(CBX_GREETING_LANG_TYPE, (int) $row->config_id, $tag)
		);

		if ((int) $db->loadResult() !== 0) {
			continue;
		}

		$db->setPreparedQuery("
			INSERT INTO `#__configbox_strings` (`type`, `key`, `language_tag`, `text`)
			VALUES (?, ?, ?, ?)",
			array(CBX_GREETING_LANG_TYPE, (int) $row->config_id, $tag, $greeting)
		);

		$db->query();

	}

}
