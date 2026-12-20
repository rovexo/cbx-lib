<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxSetupMenu — the storefront pages a visitor has to be able to find in the site's menu, per
 * site language. Part of the dashboard's setup checklist (ConfigboxSetupChecks).
 *
 * The pages: the partner area (while sales partners are on), the customer area (while direct
 * customers are on; both with Commerce on), the dealer locator (while it is switched on), the cart, the sign-in page (ConfigBox's or the website's
 * own, as Settings > Customer sign-in says) and Log out.
 *
 * What counts as "there", what is created and where is the platform's
 * (KenedoPlatform::getStorefrontMenuLanguages / storefrontMenuItemExists / createStorefrontMenuItem).
 * On Joomla: an item in a menu a published menu module shows, in the item's language or in all; new
 * items go into the menu holding the language's Home item - one per language, the language filter's
 * menus - and an item that only gives the page its address in a hidden menu is moved there instead
 * of being made a second time.
 */
class ConfigboxSetupMenu {

	/**
	 * @return array[] key => page: key, link (ConfigBox link, '' for a host page), hostPage, access
	 */
	public static function getPages() {

		$pages = array();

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

		return $pages;
	}

	/**
	 * @param string $key
	 * @return string The page's title in the current language
	 */
	public static function getTitle($key) {
		switch ($key) {
			case 'partner_area':  return KText::_('SETUP_MENU_PARTNER_AREA', 'Partner area');
			case 'customer_area': return KText::_('SETUP_MENU_CUSTOMER_AREA', 'Customer area');
			case 'approvals':     return KText::_('SETUP_MENU_APPROVALS', 'Approvals');
			case 'quote_pricing': return KText::_('SETUP_MENU_QUOTE_PRICING', 'Quotes');
			case 'dealer_locator': return KText::_('SETUP_MENU_DEALER_LOCATOR', 'Find a dealer');
			case 'cart':          return KText::_('SETUP_MENU_CART', 'Cart');
			case 'sign_in':       return KText::_('SETUP_MENU_SIGN_IN', 'Sign in');
			default:              return KText::_('SETUP_MENU_LOG_OUT', 'Log out');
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
				if ($platform->storefrontMenuItemExists($page, $languageTag) == false) {
					$missing[] = array('key' => $key, 'language' => $languageTag, 'title' => self::getTitle($key));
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
		$pages = self::getPages();

		foreach (self::getMissing() as $missing) {

			if ($onlyKeys !== null && !in_array($missing['key'], $onlyKeys, true)) {
				continue;
			}

			$title = self::getTitleInLanguage($missing['key'], $missing['language']);
			$answer = KenedoPlatform::p()->createStorefrontMenuItem($pages[$missing['key']], $missing['language'], $title);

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
