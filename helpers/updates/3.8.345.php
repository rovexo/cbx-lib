<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.345 - how the quotes of a customer group get their prices, and payment method names per language.
 *
 *   #__configbox_groups.quote_pricing_mode   inherit | auto | on_request. Every group starts on 'inherit', the
 *                                            store's setting, as before.
 *
 *   #__cbx_payment_provider.title            The name customers read at checkout is translatable now (strings of
 *                                            type 142). Today's name is copied into every active language. The
 *                                            column stays as a copy of the main language's name.
 *
 * Nothing changes for a store after the update. Guarded; can run again: a method that has a name in any language
 * already is left alone, so a name somebody emptied since stays empty.
 */

$db = KenedoPlatform::getDb();

$text = "CHARACTER SET ".ConfigboxUpdateHelper::TARGET_CHARSET." COLLATE ".ConfigboxUpdateHelper::TARGET_COLLATION;

if (ConfigboxUpdateHelper::tableExists('#__configbox_groups') && ConfigboxUpdateHelper::tableFieldExists('#__configbox_groups', 'quote_pricing_mode') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_groups` ADD `quote_pricing_mode` VARCHAR(16) ".$text." NULL DEFAULT 'inherit'");
	$db->query();
}

if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_payment_provider', 'title')) {

	foreach (KenedoLanguageHelper::getActiveLanguageTags() as $tag) {
		$tags[] = "SELECT '".$db->getEscaped($tag)."' AS `tag`";
	}

	if (!empty($tags)) {
		$db->setQuery("INSERT INTO `#__configbox_strings` (`type`, `key`, `language_tag`, `text`)
			SELECT 142, p.`id`, t.`tag`, p.`title`
			FROM `#__cbx_payment_provider` AS p
			JOIN (".implode(' UNION ALL ', $tags).") AS t
			WHERE p.`title` != ''
			AND NOT EXISTS (SELECT 1 FROM `#__configbox_strings` AS s WHERE s.`type` = 142 AND s.`key` = p.`id`)");
		$db->query();
	}
}

// Groups are cached with their columns
ConfigboxCacheHelper::purgeCache();
