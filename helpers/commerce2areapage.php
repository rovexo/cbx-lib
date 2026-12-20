<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxCommerce2AreaPage - what a quote's and an order's page have of the area they are in: the menu of the
 * customer area, or of the partner area for somebody who works for a sales partner.
 *
 * The pages put getMenuHtml() above their content and add the style sheet and the script the menu needs
 * (getStyleSheetUrl(), JS_INIT_CALL). Its markup is the areas' own (part tabs of the view commerce2partner), so a
 * store's copy of that part counts here too.
 */
class ConfigboxCommerce2AreaPage {

	/** Makes the menu fit its width */
	const JS_INIT_CALL = 'configbox/storefrontarea::initTabsEach';

	/**
	 * @return string The areas' style sheet, for getStyleSheetUrls()
	 */
	public static function getStyleSheetUrl() {
		return KenedoPlatform::p()->getUrlAssets().'/css/commerce2-partner.css';
	}

	/**
	 * @param string $tab quotes | orders: the list the page belongs to
	 * @return string HTML, '' for somebody who is not signed in
	 */
	public static function getMenuHtml($tab) {

		if (KenedoPlatform::p()->isLoggedIn() == false) {
			return '';
		}

		$counts = array();
		$urls = array();

		if (ConfigboxCommerce2Partner::isCurrentUserInArea()) {
			$tabs = ConfigboxCommerce2Partner::getTabs();
			$label = KText::_('COMMERCE2_PARTNER_AREA_TITLE', 'Partner area');
			foreach (array_keys($tabs) as $key) {
				$urls[$key] = KLink::getRoute(ConfigboxCommerce2Partner::getAreaLink(($key === 'overview') ? '' : $key), false);
			}
		}
		else {
			$partyId = (int) ConfigboxCommerce2Party::getCurrentPartyId();
			$membership = ConfigboxCommerce2Mandate::getMembership($partyId);
			$tabs = ConfigboxCommerce2CustomerArea::getTabsOf($membership ? true : false, ConfigboxCommerce2CustomerArea::getStateForParty($partyId));
			$label = KText::_('COMMERCE2_CUSTOMER_AREA_TITLE', 'Customer area');
			foreach (array_keys($tabs) as $key) {
				$urls[$key] = KLink::getRoute(ConfigboxCommerce2CustomerArea::getAreaLink($key), false);
			}
			if ($membership) {
				$counts['approvals'] = count(array_filter(ConfigboxCommerce2Mandate::getPendingFor($partyId), function($quote) { return !empty($quote->may_decide); }));
			}
		}

		return '<div class="commerce2-partner-view commerce2-area-menu">'.ConfigboxStorefrontCommerceHelper::renderAreaTabs($tabs, $urls, $tab, $counts, $label).'</div>';
	}

}
