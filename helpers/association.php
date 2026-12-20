<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The same product list, or the same step of the checkout (ConfigboxStepAddresses), in the site's other
 * languages, for Joomla: the language filter plugin prints its hreflang links from this and the language
 * switcher (mod_languages) leads there. Both look for a class of this name in this file.
 *
 * Other ConfigBox pages answer nothing here, and Joomla goes by its menu associations as before.
 */
class ConfigboxHelperAssociation {

	/**
	 * @return string[] Language tag => link (not yet routed)
	 */
	public static function getAssociations() {

		// The steps of the checkout: the same step in the other language
		if (in_array(KRequest::getKeyword('view', ''), ConfigboxStepAddresses::VIEWS, true)) {
			return ConfigboxStepAddresses::getLanguageLinks();
		}

		if (KRequest::getKeyword('view', '') !== 'productlist') {
			return array();
		}

		$listId = KRequest::getInt('list_id', 0);
		$links = array();

		if (!$listId) {
			return $links;
		}

		$segments = ConfigboxUrlSegmentHelper::getStoredSegments(ConfigboxUrlSegmentHelper::TYPE_LIST, $listId);

		foreach (KenedoLanguageHelper::getActiveLanguageTags() as $tag) {

			$link = 'index.php?option=com_configbox&view=productlist&list_id='.$listId;

			// Not in a language the list has no address in
			if (!empty($segments[$tag]) || KenedoRouterHelper::getItemIdByLink($link, $tag)) {
				$links[$tag] = $link.'&lang='.$tag;
			}
		}

		return $links;

	}

}
