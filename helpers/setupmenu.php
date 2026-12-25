<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxSetupMenu — the storefront pages a visitor has to be able to find in the site's menu, per
 * site language. Part of the dashboard's setup checklist (ConfigboxSetupChecks).
 *
 * The pages: the products (a product list - getProductListId(); made by ensureProductList() where the store has
 * products and no list), the partner area (while sales partners are on), the customer area (while direct
 * customers are on; both with Commerce on), the dealer locator (while it is switched on), the cart, the sign-in page (ConfigBox's or the website's
 * own, as Settings > Customer sign-in says) and Log out. And the pages of the legal texts that are written (terms,
 * privacy notice, withdrawal policy, delivery information, accessibility statement, imprint - LEGAL_PAGES) without a
 * "[fill in]" left, which go
 * into a menu in the footer ('menu' => 'legal'; on Joomla a menu module in the position "footer").
 *
 * The event onConfigboxSetupMenuPages (&$pages) lets a store add, change or take away pages.
 *
 * What counts as "there", what is created and where is the platform's
 * (KenedoPlatform::getStorefrontMenuLanguages / storefrontMenuItemExists / createStorefrontMenuItem).
 * On Joomla: an item in a menu a published menu module shows, in the item's language or in all; new
 * items go into the menu holding the language's Home item - one per language, the language filter's
 * menus - and an item that only gives the page its address in a hidden menu is moved there instead
 * of being made a second time.
 */
class ConfigboxSetupMenu {

	/** The legal texts that get a menu item once written: text key (ConfigboxSetupLegalTexts) => view */
	const LEGAL_PAGES = array(
		'terms' => 'terms',
		'privacy' => 'privacypolicy',
		'withdrawal' => 'refundpolicy',
		'deliveryinfo' => 'deliveryinfo',
		'accessibility' => 'accessibilitystatement',
		'imprint' => 'imprint',
	);

	/**
	 * @return array[] key => page: key, link (ConfigBox link, '' for a host page), hostPage, access, menu (main | legal),
	 *                 languages (optional: only the menus of these language tags get it)
	 */
	public static function getPages() {

		$pages = array();

		// The products: the store's product list, where it has products
		$listId = self::getProductListId();
		if ($listId || self::countProducts()) {
			$pages['products'] = array('key' => 'products', 'link' => 'index.php?option=com_configbox&view=productlist&list_id='.$listId, 'hostPage' => '', 'access' => 'all');
		}

		if (ConfigboxCommerce2Settings::isEnabled() && ConfigboxCommerce2Partner::isEnabled()) {
			$pages['partner_area'] = array('key' => 'partner_area', 'link' => 'index.php?option=com_configbox&view=commerce2partner', 'hostPage' => '', 'access' => 'all');
		}

		if (ConfigboxCommerce2Settings::isEnabled() && ConfigboxCommerce2CustomerArea::isEnabled()) {
			$pages['customer_area'] = array('key' => 'customer_area', 'link' => 'index.php?option=com_configbox&view=commerce2customer', 'hostPage' => '', 'access' => 'all');
		}

		// The Approvals page: shown to the Approvers access level only (staff, regional sales managers,
		// store approvers, companies' approvers) - ConfigboxSetupGroups made it.
		if (ConfigboxCommerce2Settings::isEnabled()) {
			$pages['approvals'] = array('key' => 'approvals', 'link' => ConfigboxApprovals::getPageLink(), 'hostPage' => '', 'access' => 'signed_in', 'accessLevelId' => ConfigboxSetupGroups::getLevelId('approvers'));
		}

		// The pricing pages (manual pricing): shown to the Quote pricing access level only (pricers, staff,
		// regional sales managers).
		if (ConfigboxCommerce2Settings::isEnabled()) {
			$pages['quote_pricing'] = array('key' => 'quote_pricing', 'link' => ConfigboxQuotePricing::getPageLink(), 'hostPage' => '', 'access' => 'signed_in', 'accessLevelId' => ConfigboxSetupGroups::getLevelId('pricers'));
		}

		// The dealer locator: for everybody, while the store has it switched on (ConfigboxPartnerLocator).
		if (ConfigboxPartnerLocator::isEnabled()) {
			$pages['dealer_locator'] = array('key' => 'dealer_locator', 'link' => ConfigboxPartnerLocator::getLink(), 'hostPage' => '', 'access' => 'all');
		}

		$pages['cart'] = array('key' => 'cart', 'link' => 'index.php?option=com_configbox&view=cart', 'hostPage' => '', 'access' => 'all');

		// For guests only: signed in, a menu that still says "Sign in" reads as if the sign-in failed.
		// The page's address stays open to everybody (the platform keeps a Public item for it - on
		// Joomla the menu shows a Guest-level alias of it).
		if (CbSettings::getInstance()->get('login_page') === 'platform') {
			$pages['sign_in'] = array('key' => 'sign_in', 'link' => '', 'hostPage' => 'login', 'access' => 'guests');
		}
		else {
			$pages['sign_in'] = array('key' => 'sign_in', 'link' => 'index.php?option=com_configbox&view=user&layout=login', 'hostPage' => '', 'access' => 'guests');
		}

		$pages['log_out'] = array('key' => 'log_out', 'link' => '', 'hostPage' => 'logout', 'access' => 'signed_in');

		// The legal texts written so far, in the footer. The privacy notice only where it is CBX's own text (not the
		// site's own page or an address - ConfigboxPrivacyLinks).
		foreach (self::LEGAL_PAGES as $textKey => $view) {
			if ($textKey === 'privacy' && ConfigboxPrivacyLinks::isExternal()) {
				continue;
			}
			// Written, and with no "[fill in]" left: a text with gaps is not put in front of every visitor
			if (ConfigboxSetupLegalTexts::isWritten($textKey) && ConfigboxSetupLegalTexts::getGapCount($textKey) === 0) {
				// Only in the languages the text is written in
				$pages['legal_'.$textKey] = array('key' => 'legal_'.$textKey, 'link' => 'index.php?option=com_configbox&view='.$view, 'hostPage' => '', 'access' => 'all', 'menu' => 'legal', 'languages' => ConfigboxSetupLegalTexts::getWrittenLanguages($textKey));
			}
		}

		KenedoObserver::triggerEvent('onConfigboxSetupMenuPages', array(&$pages));

		return $pages;
	}

	/**
	 * The product list the menu leads to: the one "Continue shopping" leads to (continue_list_id), else the first
	 * published list with products, else the first published one.
	 *
	 * @return int 0 for none
	 */
	public static function getProductListId() {

		$db = KenedoPlatform::getDb();

		$continueId = (int) CbSettings::getInstance()->get('continue_list_id');
		if ($continueId) {
			$db->setQuery("SELECT `id` FROM `#__configbox_lists` WHERE `id` = ".$continueId." AND `published` = '1'");
			if ((int) $db->loadResult()) {
				return $continueId;
			}
		}

		$db->setQuery("SELECT l.`id` FROM `#__configbox_lists` AS l
			LEFT JOIN `#__configbox_xref_list_product` AS x ON x.`list_id` = l.`id`
			WHERE l.`published` = '1'
			GROUP BY l.`id`, l.`ordering`
			ORDER BY (COUNT(x.`product_id`) > 0) DESC, l.`ordering`, l.`id`
			LIMIT 1");

		return (int) $db->loadResult();
	}

	/**
	 * @return int The store's published products
	 */
	protected static function countProducts() {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT COUNT(*) FROM `#__configbox_products` WHERE `published` = '1'");
		return (int) $db->loadResult();
	}

	/**
	 * The product list the menu leads to, made where the store has none ("Products", with every published product, or
	 * with the products given), and the products given put into an existing one where they are in no list yet (the sample product of the setup assistant).
	 *
	 * @param int[] $productIds
	 * @return int The list's id, 0 where none could be made
	 * @throws Exception
	 */
	public static function ensureProductList(array $productIds = array()) {

		$db = KenedoPlatform::getDb();
		$listId = self::getProductListId();
		$isNew = false;

		if (!$listId) {

			if (!$productIds) {
				$db->setQuery("SELECT `id` FROM `#__configbox_products` WHERE `published` = '1' ORDER BY `id`");
				$productIds = array_map('intval', (array) $db->loadResultList());
			}

			if (!$productIds) {
				return 0;
			}

			$model = KenedoModel::getModel('ConfigboxModelLists');
			$data = $model->initData();
			$data->published = 1;
			foreach (KenedoLanguageHelper::getActiveLanguageTags() as $tag) {
				$data->{KenedoLanguageHelper::getTranslationKey('title', $tag)} = self::getTitleInLanguage('products', $tag);
			}

			if (!$model->store($data)) {
				throw new Exception('The product list could not be made: '.implode(' / ', (array) $model->getErrors()));
			}

			$listId = (int) $data->id;
			$isNew = true;
			KLog::log('Setup: made the product list '.$listId.' for the menu.', 'debug');
		}

		foreach (array_map('intval', $productIds) as $productId) {

			// Into the new list every one; into an existing list only what is in no list yet
			$db->setQuery("SELECT COUNT(*) FROM `#__configbox_xref_list_product` WHERE `product_id` = ".$productId.($isNew ? " AND `list_id` = ".$listId : ""));
			if ((int) $db->loadResult() > 0) {
				continue;
			}

			$db->setQuery("SELECT COALESCE(MAX(`ordering`), 0) + 10 FROM `#__configbox_xref_list_product` WHERE `list_id` = ".$listId);
			$ordering = (int) $db->loadResult();
			$db->setQuery("INSERT INTO `#__configbox_xref_list_product` (`list_id`, `product_id`, `ordering`) VALUES (".$listId.", ".$productId.", ".$ordering.")");
			$db->query();
		}

		return $listId;
	}

	/**
	 * @param string $key
	 * @return string The page's title in the current language
	 */
	public static function getTitle($key) {
		switch ($key) {
			case 'products':      return KText::_('SETUP_MENU_PRODUCTS', 'Products');
			case 'legal_terms':   return KText::_('Terms and conditions');
			case 'legal_privacy': return KText::_('LEGAL_PAGE_PRIVACY_POLICY', 'Privacy policy');
			case 'legal_withdrawal': return KText::_('LABEL_SHOPDATA_WITHDRAWALPOLICY', 'Withdrawal policy');
			case 'legal_deliveryinfo': return KText::_('LEGAL_PAGE_DELIVERY', 'Delivery information');
			case 'legal_accessibility': return KText::_('LEGAL_PAGE_ACCESSIBILITY', 'Accessibility statement');
			case 'legal_imprint': return KText::_('LEGAL_PAGE_IMPRINT', 'Imprint');
			case 'legal_menu':    return KText::_('LEGAL_LINKS_TITLE', 'Legal');
			case 'partner_area':  return KText::_('SETUP_MENU_PARTNER_AREA', 'Partner area');
			case 'customer_area': return KText::_('SETUP_MENU_CUSTOMER_AREA', 'Customer area');
			case 'approvals':     return KText::_('SETUP_MENU_APPROVALS', 'Approvals');
			case 'quote_pricing': return KText::_('SETUP_MENU_QUOTE_PRICING', 'Quotes');
			case 'dealer_locator': return KText::_('SETUP_MENU_DEALER_LOCATOR', 'Find a dealer');
			case 'cart':          return KText::_('SETUP_MENU_CART', 'Cart');
			case 'sign_in':       return KText::_('SETUP_MENU_SIGN_IN', 'Sign in');
			case 'log_out':       return KText::_('SETUP_MENU_LOG_OUT', 'Log out');
			// A page a store added (onConfigboxSetupMenuPages): its title from overrides.ini
			default:              return KText::_('SETUP_MENU_'.strtoupper($key), $key);
		}
	}

	/**
	 * @param string $key
	 * @param string $languageTag '*' for the current language
	 * @return string The page's title in that language
	 */
	public static function getTitleInLanguage($key, $languageTag) {

		$current = KText::getLanguageTag();

		if ($languageTag === '*' || $languageTag === $current) {
			return self::getTitle($key);
		}

		KText::setLanguage($languageTag);
		$title = self::getTitle($key);
		KText::setLanguage($current);

		return $title;
	}

	/**
	 * @return bool Whether the platform has a menu ConfigBox can fill
	 */
	public static function isAvailable() {
		return count(KenedoPlatform::p()->getStorefrontMenuLanguages()) > 0;
	}

	/**
	 * @return array[] What is missing: key, language, title (in the current language)
	 */
	public static function getMissing() {

		$missing = array();
		$platform = KenedoPlatform::p();

		foreach ($platform->getStorefrontMenuLanguages() as $languageTag) {
			foreach (self::getPages() as $key => $page) {
				if (isset($page['languages']) && $languageTag !== '*' && !in_array($languageTag, $page['languages'], true)) {
					continue;
				}
				if ($platform->storefrontMenuItemExists($page, $languageTag) == false) {
					$missing[] = array('key' => $key, 'language' => $languageTag, 'title' => self::getTitle($key), 'menu' => isset($page['menu']) ? $page['menu'] : 'main');
				}
			}
		}

		return $missing;
	}

	/**
	 * The button "Create the missing menu items". Running it again changes nothing.
	 *
	 * @param string[]|null $onlyKeys Only these pages (switching the dealer locator on makes its own items)
	 * @return array created (number), failed (strings: page and language, and why)
	 */
	public static function createMissing($onlyKeys = null) {

		$result = array('created' => 0, 'failed' => array());

		// The products' page needs its list
		if (($onlyKeys === null || in_array('products', $onlyKeys, true)) && self::getProductListId() === 0 && self::countProducts() > 0) {
			try {
				self::ensureProductList();
			}
			catch (Exception $e) {
				$result['failed'][] = self::getTitle('products').': '.$e->getMessage();
			}
		}

		$pages = self::getPages();

		foreach (self::getMissing() as $missing) {

			if ($onlyKeys !== null && !in_array($missing['key'], $onlyKeys, true)) {
				continue;
			}

			if (!isset($pages[$missing['key']])) {
				continue;
			}

			$page = $pages[$missing['key']];
			if (isset($page['menu']) && $page['menu'] === 'legal') {
				$page['menuTitle'] = self::getTitleInLanguage('legal_menu', $missing['language']);
			}

			$title = self::getTitleInLanguage($missing['key'], $missing['language']);
			$answer = KenedoPlatform::p()->createStorefrontMenuItem($page, $missing['language'], $title);

			if (!empty($answer['ok'])) {
				$result['created']++;
			}
			else {
				$result['failed'][] = $title.' ('.$missing['language'].'): '.(isset($answer['message']) ? $answer['message'] : '');
			}
		}

		return $result;
	}

}
