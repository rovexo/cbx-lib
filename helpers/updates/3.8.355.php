<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.355 - product lists have a URL segment (string type 19, ConfigboxModelLists' `label`): /products/workshop.
 *
 * Each list gets one per language it has a title in, made from the title as for products; a word that is
 * taken gets a number. Lists that have one keep it, so a second run writes nothing.
 *
 * WordPress already has an address per list and language (the hidden post's name): that one is taken over as
 * it is, so no live address changes. WPML gives the translation of a post with the same title a "-2"; where
 * another language has the same word without it, the number goes.
 *
 * Products, pages and lists remember EVERY word they had: the unique key of #__configbox_oldlabels allowed one
 * per record and language, so a second change made the first address a 404. The word is part of the key now; the
 * first 150 characters of it, which fits the 767 bytes old InnoDB row formats allow. The word stands before the
 * record, so the key serves the look-up by word as well.
 */

$db = KenedoPlatform::getDb();

$changes = array();

if (ConfigboxUpdateHelper::keyExists('#__configbox_oldlabels', 'word_of_record') === false) {
	$changes[] = "ADD UNIQUE `word_of_record` (`type`, `language_tag`, `label`(150), `key`)";
}

if (ConfigboxUpdateHelper::keyExists('#__configbox_oldlabels', 'uniqe_strings')) {
	$changes[] = "DROP INDEX `uniqe_strings`";
}

if (count($changes)) {
	$db->setQuery("ALTER TABLE `#__configbox_oldlabels` ".implode(', ', $changes));
	$db->query();
}

$getWanted = null;

if (KenedoPlatform::getName() == 'wordpress') {

	$getWanted = function($listId, $languageTag) {

		static $names = array();

		if (!isset($names[$listId])) {

			$names[$listId] = array();

			foreach (KenedoLanguageHelper::getActiveLanguageTags() as $tag) {
				$postId = (int) ConfigboxWordpressHelper::getPostId('cb_product_list', 'cb_list_id', $listId, $tag);
				$names[$listId][$tag] = $postId ? (string) get_post_field('post_name', $postId) : '';
			}
		}

		$name = isset($names[$listId][$languageTag]) ? $names[$listId][$languageTag] : '';
		$withoutNumber = preg_replace('/-\d+$/', '', $name);

		if ($name !== $withoutNumber) {
			foreach ($names[$listId] as $tag => $otherName) {
				if ($tag !== $languageTag && $otherName === $withoutNumber) {
					return $withoutNumber;
				}
			}
		}

		return $name;
	};
}

$count = ConfigboxUrlSegmentHelper::fillMissingListSegments(null, $getWanted);

if ($count) {
	KLog::log($count.' URL segments written for product lists.', 'upgrade');
	// Texts are cached
	ConfigboxCacheHelper::purgeCache();
}
