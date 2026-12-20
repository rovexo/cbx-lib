<?php
class KenedoRouterHelper {

	protected static $menuItemsByLink = NULL;

	/** @var array Memoized answers of getAnyProductListMenuItemId(), keyed by language tag (an answer may be NULL) */
	protected static $anyProductListMenuItemIds = array();

	/** @var array[] Memoized answers of getMenuItemsOnPaths(), keyed by the query */
	protected static $menuItemsOnPaths = array();

	/**
	 * The menu items on the current URL's parent paths - the query getParentListMenuItemId() and
	 * getParentProductMenuItemId() share. Memoized like getMenuItems(): building a page's URLs asks it
	 * for every link, with the same answer each time (up to a dozen queries on a configurator page).
	 *
	 * @param string $query
	 * @return array[] id and link of each item, deepest first
	 */
	protected static function getMenuItemsOnPaths($query) {
		if (!isset(self::$menuItemsOnPaths[$query])) {
			$db = KenedoPlatform::getDb();
			$db->setQuery($query);
			self::$menuItemsOnPaths[$query] = $db->loadAssocList() ?: array();
		}
		return self::$menuItemsOnPaths[$query];
	}

	/**
	 *
	 * Gets all published Joomla menu items in a deep array, grouped by language.
	 * Array keys of first level is the language tag, keys of the language's items are the 'Joomla link' (non-SEF
	 * URI+query string, e.g. index.php?option=com_configbox&view=product&id=1).
	 * Language independent menu items are placed in each language's sub array.
	 * Example path in response array: $response['de-DE']['index.php?option=com_configbox&view=cart']
	 *
	 * @return array[]
	 */
	protected static function &getMenuItems() {

		if (self::$menuItemsByLink === NULL) {
			$db = KenedoPlatform::getDb();
			$tag = KenedoPlatform::p()->getLanguageTag();

			if (KenedoPlatform::getName() == 'joomla') {

				// Get all published frontend menu items
				$dbQuery = "SELECT `id`,`link`,`language` FROM `#__menu` WHERE `client_id` = 0 AND `published` = '1' AND `type` = 'component' ORDER BY `language` DESC";
				$db->setQuery($dbQuery);
				$menuItems = $db->loadAssocList();

				$itemsGroupedByLang = array();
				$languageIndependentItems = array();

				// Push language specific items in grouped array, collect independent ones for mixing them in later
				foreach ($menuItems as $key=>$menuItem) {
					if ($menuItem['language'] == '*' || $menuItem['language'] == '') {
						$languageIndependentItems[$menuItem['link']] = $menuItem;
					}
					else {
						$itemsGroupedByLang[$menuItem['language']][$menuItem['link']] = $menuItem;
					}
				}

				// Workaround for in case there is not a single language-specific menu item.
				// Populate the $itemsGroupedByLang with the current language and all non-specifics
				if (empty($itemsGroupedByLang)) {
					foreach ($menuItems as $key=>$menuItem) {
						if ($menuItem['language'] == '*') {
							$itemsGroupedByLang[$tag][$menuItem['link']] = $menuItem;
						}
					}
				}

				// Now mix in the lang-independent ones in each language specific group
				foreach ($itemsGroupedByLang as $langTag=>&$specificItems) {
					foreach ($languageIndependentItems as $independentItem) {
						if (!isset($specificItems[$independentItem['link']])) {
							$specificItems[$independentItem['link']] = $independentItem;
						}
					}
				}

				self::$menuItemsByLink = $itemsGroupedByLang;

			}

		}

		return self::$menuItemsByLink;

	}

	static function getItemIdByLink($link, $languageTag = NULL) {

		if ($languageTag == NULL) {
			$languageTag = KenedoPlatform::p()->getLanguageTag();
		}

		$items = self::getMenuItems();

		if (isset($items[$languageTag][$link])) {
			return $items[$languageTag][$link]['id'];
		}
		else {
			return NULL;
		}

	}

	static function isFirstPage($prodId, $pageId) {
		$firstPage = self::getFirstPageId($prodId);
		return ($firstPage && $firstPage == $pageId);
	}

	static function getFirstPageId($prodId) {
		$query = "
		SELECT `id`
		FROM `#__configbox_pages`
		WHERE `product_id` = ".intval($prodId)." AND `published` = '1'
		ORDER BY `ordering`
		LIMIT 1";
		$db = KenedoPlatform::getDb();
		$db->setQuery($query);
		return $db->loadResult();

	}

	static function getFakedConfigurationItemId($prodId,$pageId) {

		// Item with both params set
		$searchLinks[] = 'index.php?option=com_configbox&view=configuratorpage&prod_id='.$prodId.'&page_id='.$pageId;
		// Item with only prod_id param set
		$searchLinks[] = 'index.php?option=com_configbox&view=configuratorpage&prod_id='.$prodId.'&page_id=0';
		// Item with only prod_id param set (J1.5 does not append a 0 param if not set AFAIK)
		$searchLinks[] = 'index.php?option=com_configbox&view=configuratorpage&prod_id='.$prodId;
		// Item with both params set to zero
		$searchLinks[] = 'index.php?option=com_configbox&view=configuratorpage&prod_id=0&page_id=0';
		// Item with no params
		$searchLinks[] = 'index.php?option=com_configbox&view=configuratorpage';

		// Check for a matching menu item
		foreach ($searchLinks as $searchLink) {
			$id = self::getItemIdByLink($searchLink);
			if ($id) {
				return $id;
				break;
			}
		}

		return null;
	}

	static function getProdId($label) {
		$db = KenedoPlatform::getDb();

		$query = "
		SELECT str.key AS id FROM `#__configbox_strings` AS str
		WHERE str.text = '".$db->getEscaped($label)."'  AND str.type = 17 AND str.language_tag = '".$db->getEscaped(KenedoPlatform::p()->getLanguageTag())."'
		LIMIT 1";
		$db->setQuery($query);
		$prodid =  $db->loadResult();
		return $prodid;

	}

	static function getProductLabel($prodId) {
		return ConfigboxCacheHelper::getTranslation('#__configbox_strings', 17, $prodId);
	}

	static function getPageLabel($pageId) {
		return ConfigboxCacheHelper::getTranslation('#__configbox_strings', 18, $pageId);
	}

	static function getListIds($productId) {

		return ConfigboxAssignmentsHelper::getProductListIds($productId);

	}

	/**
	 * Gets you the Joomla menu item id of ANY published product list page - the last resort for a product
	 * whose own lists have no menu item, before a URL falls back to Joomla's /component/configbox/... route.
	 *
	 * This closes a gap a store cannot close from the backend. The ladders in
	 * ConfigboxControllerConfiguratorpage and ConfigboxControllerProduct end with a search for a menu item
	 * linking to `view=productlist&list_id=0` - "the product list page, whichever list it shows" - but the
	 * Product List menu item type asks for ONE list (views/productlist/tmpl/default.xml: a dropdown of the
	 * lists that exist, required, with no "all lists" choice), so that rung can only ever match a hand-edited
	 * menu item. A store that keeps its products in several lists and points its menu at one of them
	 * therefore had every product OUTSIDE that list routed to /component/configbox/<product>/<page>: a
	 * correct URL, an ugly one, and a second URL for a page that already had one - the parse side translates
	 * the labels the same way under either, with no regard for lists.
	 *
	 * Taking any product list page is right because the item only supplies the PATH the product and page
	 * labels hang off. It does not have to be a page the product appears on, and the labels are resolved
	 * against the whole catalogue either way.
	 *
	 * The shallowest menu item wins and the leftmost breaks a tie, so the answer is the store's main product
	 * list page rather than whichever row the database happens to return first, and it is the same on every
	 * request - a URL that changed between two page loads would be worse than the one this replaces.
	 *
	 * @param string $languageTag (optional) to search within a certain language, method will use current site
	 *                            language if not provided
	 *
	 * @return int|NULL Menu item id, or NULL if the store has no product list menu item at all
	 */
	static function getAnyProductListMenuItemId($languageTag = NULL) {

		if ($languageTag === NULL) {
			$languageTag = KenedoPlatform::p()->getLanguageTag();
		}

		// array_key_exists rather than isset: NULL is an answer worth remembering, and a store without a
		// product list menu item would otherwise run this query for every link on the page.
		if (array_key_exists($languageTag, self::$anyProductListMenuItemIds)) {
			return self::$anyProductListMenuItemIds[$languageTag];
		}

		if (KenedoPlatform::getName() != 'joomla') {
			self::$anyProductListMenuItemIds[$languageTag] = NULL;
			return NULL;
		}

		$db = KenedoPlatform::getDb();

		// The underscores in the LIKE pattern are escaped - unescaped they are single-character wildcards.
		$query = "
		SELECT `id`
		FROM `#__menu`
		WHERE `client_id` = 0
		AND `published` = '1'
		AND `type` = 'component'
		AND `link` LIKE 'index.php?option=com\_configbox&view=productlist%'
		AND `language` IN ('*', '', '".$db->getEscaped($languageTag)."')
		ORDER BY `level` ASC, `lft` ASC
		LIMIT 1";

		$db->setQuery($query);
		$id = $db->loadResult();

		self::$anyProductListMenuItemIds[$languageTag] = ($id) ? (int) $id : NULL;

		return self::$anyProductListMenuItemIds[$languageTag];

	}

	/**
	 * @var bool Whether the address of this request named its product list by a URL segment. The list's
	 *      controller compares it with the list's address then (an old segment, another path).
	 */
	public static $listReachedBySegment = false;

	/**
	 * Which product list an address word means, where the word is no product's.
	 *
	 * Asked by the router for the one word behind a list menu item (/products/workshop) or without any
	 * (/component/configbox/workshop): the product that has the word comes first, then the list that has it,
	 * then whoever gave it up last (ConfigboxModelProduct::fixLabels() redirects to a product), then whoever
	 * has it in another language.
	 *
	 * @param string $segment
	 * @return int 0 for none - the router takes the word for a product's, as it always did
	 */
	static function getListIdForAddress($segment) {

		$tag = KenedoPlatform::p()->getLanguageTag();

		if (ConfigboxUrlSegmentHelper::findRecordId(ConfigboxUrlSegmentHelper::TYPE_PRODUCT, $segment, $tag)) {
			return 0;
		}

		$listId = ConfigboxUrlSegmentHelper::findRecordId(ConfigboxUrlSegmentHelper::TYPE_LIST, $segment, $tag);

		if ($listId) {
			return $listId;
		}

		$former = ConfigboxUrlSegmentHelper::findFormerOwner(array(ConfigboxUrlSegmentHelper::TYPE_PRODUCT, ConfigboxUrlSegmentHelper::TYPE_LIST), $segment, $tag);

		if ($former) {
			return ($former[0] === ConfigboxUrlSegmentHelper::TYPE_LIST) ? $former[1] : 0;
		}

		// Another language's word: a link from before the visitor switched the language
		if (self::findRecordIdInOtherLanguages(ConfigboxUrlSegmentHelper::TYPE_PRODUCT, $segment, $tag)) {
			return 0;
		}

		return self::findRecordIdInOtherLanguages(ConfigboxUrlSegmentHelper::TYPE_LIST, $segment, $tag);
	}

	/**
	 * @param int    $type One of ConfigboxUrlSegmentHelper's TYPE_ constants
	 * @param string $segment
	 * @param string $languageTag The language that does not count
	 * @return int 0 for none
	 */
	protected static function findRecordIdInOtherLanguages($type, $segment, $languageTag) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `key` FROM `#__configbox_strings` WHERE `type` = :type AND `text` = :segment AND `language_tag` != :languageTag ORDER BY `key` LIMIT 1",
			array('type' => (int) $type, 'segment' => (string) $segment, 'languageTag' => (string) $languageTag));
		return (int) $db->loadResult();
	}

	/**
	 * The menu item of the store's main product list: the one set in "Product List for continue shopping"
	 * if it has a menu item in that language, else the first product list page in the menu. The addresses of
	 * lists without a menu item of their own hang off it (/products/workshop).
	 *
	 * @param string|null $languageTag The current language if not given
	 * @return int|NULL
	 */
	static function getMainListMenuItemId($languageTag = NULL) {

		$listId = (int) CbSettings::getInstance()->get('continue_list_id');
		$id = $listId ? self::getItemIdByLink('index.php?option=com_configbox&view=productlist&list_id='.$listId, $languageTag) : NULL;

		return $id ? (int) $id : self::getAnyProductListMenuItemId($languageTag);
	}

	static function getPageId($prodLabelOrId,$pageLabel) {

		$db = KenedoPlatform::getDb();

		if (is_numeric($prodLabelOrId)) {
			$where = "WHERE p.id = ".(int)$prodLabelOrId." AND pagestr.text = '".$db->getEscaped($pageLabel)."' AND pagestr.language_tag = '".$db->getEscaped(KenedoPlatform::p()->getLanguageTag())."'";
		}
		else {
			$where = "WHERE pagestr.text = '".$db->getEscaped($pageLabel)."' AND prodstr.text = '".$db->getEscaped($prodLabelOrId)."' AND pagestr.language_tag = '".$db->getEscaped(KenedoPlatform::p()->getLanguageTag())."'";
		}

		$query = "
		SELECT c.id
		FROM `#__configbox_pages` AS c
		LEFT JOIN `#__configbox_products` AS p ON c.product_id = p.id
		LEFT JOIN `#__configbox_strings` AS pagestr ON pagestr.key = c.id AND pagestr.type = 18
		LEFT JOIN `#__configbox_strings` AS prodstr ON prodstr.key = p.id AND prodstr.type = 17
		 ";
		$query .= $where;
		$query .= " LIMIT 1";

		$db->setQuery($query);
		$pageId = $db->loadResult();
		return $pageId;
	}

	static function getLabelFromSlug($slug) {
		$exp = explode(':',$slug);
		if (isset($exp[1])) return $exp[1];
		else return '';
	}

	/**
	 * Get's you the joomla menu item id of a product list page that is the closest parent of the current page
	 * The method goes by the current URL and not the current menu item id because the current page URL may only
	 * just be derived from a menu item.
	 *
	 * @param array $listIds   Array of product list ids
	 * @param string $languageTag (optional) to search within a certain language, method will use current site
	 *                            language if not provided
	 *
	 * @return int|NULL $listId - id of a parent menu item or NULL if none are found
	 */
	static function getParentListMenuItemId($listIds, $languageTag = NULL) {

		if (count($listIds) == 0) {
			return NULL;
		}

		if ($languageTag === NULL) {
			$languageTag = KenedoPlatform::p()->getLanguageTag();
		}

		$db = KenedoPlatform::getDb();


		// Get the current URI (drop starting slash and the last item (conveniently removing any query string or SEF suffix in the process)
		$segments = dirname($_SERVER['REQUEST_URI']);

		// In case the soso-SEF mode is on
		$segments = str_replace('/index.php', '', $segments);

		$scheme = KenedoPlatform::p()->requestUsesHttps() ? 'https' : 'http';
		$host = (substr(PHP_SAPI, 0, 3) == 'cli') ? '' : $_SERVER['HTTP_HOST'];

		// Get the path part of the base URL..
		$base = str_replace($scheme .'://'. $host, '', KenedoPlatform::p()->getUrlBase() );

		// ..and take it off
		$segments = substr($segments, strlen($base));

		// Get the language code..
		$langCode = '/'.KenedoPlatform::p()->getLanguageUrlCode($languageTag);

		// ..and take it off
		if (strpos($segments, $langCode) === 0) {
			$segments = substr($segments, strlen($langCode));
		}

		// Make an array of the individual segments
		$segArray = explode('/',ltrim($segments, '/'));

		// Make an array of parent paths from deepest to 'flattest'
		$parentPaths = array();
		while(count($segArray)) {
			$parentPaths[] = "'".$db->getEscaped(implode('/', $segArray))."'";
			array_pop($segArray);
		}

		// Get all menu items with matching path (note that we sort by level descending, level is the depth of the menu item)
		$query = "SELECT `id`, `link` FROM `#__menu` WHERE `published` = '1' AND `path` IN (".implode(',', $parentPaths).") AND `language` IN ('*', '".$languageTag."') ORDER BY `level` DESC";
		$possibleItems = self::getMenuItemsOnPaths($query);

		// Check links for a product list with a matching listing id
		$match = NULL;
		foreach ($listIds as $listId) {
			foreach ($possibleItems as $possibleItem) {
				if (strstr($possibleItem['link'], 'option=com_configbox') && strstr($possibleItem['link'], 'view=productlist') && strstr($possibleItem['link'],'list_id='.$listId)) {
					$match = $possibleItem['id'];
					break;
				}
			}
		}

		return ($match) ? intval($match) : NULL;

	}

	static function getParentProductMenuItemId($productId, $languageTag = NULL) {

		if (!$productId) {
			return NULL;
		}

		$db = KenedoPlatform::getDb();

		// Get the current URI (drop starting slash and the last item (conveniently removing any query string or SEF suffix in the process)
		$segments = dirname($_SERVER['REQUEST_URI']);

		// In case the soso-SEF mode is on
		$segments = str_replace('/index.php', '', $segments);

		$scheme = KenedoPlatform::p()->requestUsesHttps() ? 'https' : 'http';
		$host = (substr(PHP_SAPI, 0, 3) == 'cli') ? '' : $_SERVER['HTTP_HOST'];

		// Get the path part of the base URL..
		$base = str_replace($scheme .'://'. $host, '', KenedoPlatform::p()->getUrlBase() );

		// ..and take it off
		$segments = substr($segments, strlen($base));

		// Get the language code..
		$langCode = '/'.KenedoPlatform::p()->getLanguageUrlCode($languageTag);

		// ..and take it off
		if (strpos($segments, $langCode) === 0) {
			$segments = substr($segments, strlen($langCode));
		}

		// Make an array of the individual segments
		$segArray = explode('/',ltrim($segments, '/'));

		// Make an array of parent paths from deepest to 'flattest'
		$parentPaths = array();
		while(count($segArray)) {
			$parentPaths[] = "'".$db->getEscaped(implode('/', $segArray))."'";
			array_pop($segArray);
		}

		// Get all menu items with matching path (note that we sort by level descending, level is the depth of the menu item)
		$query = "SELECT `id`, `link` FROM `#__menu` WHERE `published` = '1' AND `path` IN (".implode(',', $parentPaths).") AND `language` IN ('*', '".$languageTag."') ORDER BY `level` DESC";
		$possibleItems = self::getMenuItemsOnPaths($query);

		// Check links for a product list with a matching listing id
		$match = NULL;
		foreach ($possibleItems as $possibleItem) {
			if (strstr($possibleItem['link'], 'option=com_configbox') && strstr($possibleItem['link'], 'view=product') && strstr($possibleItem['link'],'prod_id='.$productId)) {
				$match = $possibleItem['id'];
				break;
			}
		}

		return ($match) ? intval($match) : NULL;

	}

	/**
	 *
	 * @param string $viewName The name of the view in the URL that we try to make SEF
	 * @param string[] $query $query array parameter from Joomla's *BuildRoute function
	 * @return string[] $segments segments to send back
	 */
	static function getSegmentsFromCustomView($viewName, &$query) {

		$activeItemId = (!empty($query['Itemid'])) ? $query['Itemid'] : null;

		switch ($viewName) {

			case 'bcshowcase':

				// Get the view from the currently active menu item
				$activeViewName = self::getViewNameFromMenuItem($activeItemId);

				// If the active view is the bcshowcases, then append the showcase ID as segment
				// and remove query parameters view and id
				if ($activeViewName == 'bcshowcases') {


					unset($query['view'], $query['id']);

					return array(
						$query['id'],
					);

				}
				// Otherwise there's nothing to do.
				else {
					return array();
				}
				break;

			default:
				return array();
				break;

		}

	}

	static function getSegmentMatchingFromCustomView($activeViewName, $segments) {

		switch ($activeViewName) {

			case 'bcshowcases':
				return array('id');
				break;

			default:
				return array();
				break;

		}

	}

	protected static function getViewNameFromMenuItem($menuItemId) {

		$item = JFactory::getApplication()->getMenu()->getItem($menuItemId);

		if (empty($item)) {
			throw new Exception('Requested info from a non existent Joomla menu item (ID was '.$menuItemId.')');
		}

		if (empty($item->query['view'])) {
			return '';
		}

		// In case we have a customview, return viewname
		if ($item->query['view'] == 'customview') {
			return $item->query['viewname'];
		}
		else {
			return $item->query['view'];
		}

	}

	/**
	 * @param int $id Joomla menu item ID
	 * @return null|object
	 */
	static function getJoomlaMenuItemData($id) {

		// Get the menu item record
		$query = "SELECT `link` FROM `#__menu` WHERE `id` = ".intval($id);
		$db = KenedoPlatform::getDb();
		$db->setQuery($query);
		$activeItem = $db->loadObject();

		if (!$activeItem) {
			return NULL;
		}

		// Parse the menu item's link and put it into the record (this way
		$queryString = parse_url($activeItem->link, PHP_URL_QUERY);
		$query = array();
		parse_str($queryString, $query);
		$activeItem->query = $query;

		return $activeItem;

	}

}
