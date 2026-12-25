<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The words that mean something as the FIRST word of a storefront address: /.../cart, /.../partner-area.
 *
 * THE ONE PLACE for them. The router (router.php, ConfigboxParseRoute()) reads an address with these
 * lists, and a new URL segment of a product list or a product is never one of them (ConfigboxUrlSegmentHelper::
 * getFreeSegment()) - whoever adds an address word to the router adds it here, and both know it.
 *
 *   PAGE_WORDS              a page without a menu item of its own: the word is the view's name
 *   PAYMENT_OUTCOME_WORDS   the page after a payment: the word is the outcome
 *   PATH_KEYS               customer area, partner area, requests, invitation: logical names, each with a word
 *                           per language (ConfigboxCommerce2Partner::PATH_WORDS)
 *   TECHNICAL_WORDS         addresses that are no pages
 *   the checkout's word     in every language (ConfigboxStepAddresses::getReservedWords()): the steps of the
 *                           checkout start with it where no menu item leads to the checkout
 *
 * A store whose own code reads further words from an address (a system plugin, a rewrite rule) adds
 * them with the event `onConfigboxGetReservedAddressWords` - see docs/customization/
 * com_configbox_events_and_observers.md.
 */
class ConfigboxAddressWords {

	/** Read as a page only where no menu item has led to ConfigBox (/component/configbox/cart) */
	const PAGE_WORDS = array('productlist', 'cart', 'checkout', 'terms', 'refundpolicy', 'privacypolicy', 'withdrawalform', 'deliveryinfo', 'accessibilitystatement', 'imprint', 'user', 'userorder');

	/** Read under every menu item, with the order's id behind it (/thank-you/123) */
	const PAYMENT_OUTCOME_WORDS = array('thank-you', 'payment-pending', 'payment-failed');

	/** Read under every menu item, as the word of the language or the English one */
	const PATH_KEYS = array('request', 'area', 'company-request', 'customer-area', ConfigboxInvitationHelper::PATH_KEY);

	const TECHNICAL_WORDS = array('ipn', 'component', 'cbx-api');

	/** @var string[]|null Memoized getReservedWords(), word => word */
	protected static $reservedWords = null;

	/**
	 * Which of the pages with a word per language an address starts with.
	 *
	 * Only the words themselves count: ConfigboxCommerce2Partner::getPathKey() hands an unknown word back
	 * unchanged, which would make the logical names (/request, /area) addresses of their own.
	 *
	 * @param string $word The address's first word
	 * @return string One of PATH_KEYS, '' for none
	 */
	public static function getPathKey($word) {

		$found = '';

		foreach (self::PATH_KEYS as $pathKey) {
			if (ConfigboxCommerce2Partner::isPathWord($word, $pathKey)) {
				$found = $pathKey;
			}
		}

		return $found;
	}

	/**
	 * Every word no record may have as its address, in all languages at once: a segment that is free in
	 * German today must still be free when the store adds French.
	 *
	 * @return string[] Lower case, word => word
	 */
	public static function getReservedWords() {

		if (self::$reservedWords !== null) {
			return self::$reservedWords;
		}

		$words = array_merge(self::PAGE_WORDS, self::PAYMENT_OUTCOME_WORDS, self::TECHNICAL_WORDS, array(ConfigboxPartnerLocator::PATH_WORD));

		foreach (ConfigboxCommerce2Partner::PATH_WORDS as $languageWords) {
			foreach (self::PATH_KEYS as $pathKey) {
				if (isset($languageWords[$pathKey])) {
					$words[] = $languageWords[$pathKey];
				}
			}
		}

		// The checkout's word: an address starts with it where no menu item leads to the checkout
		$words = array_merge($words, ConfigboxStepAddresses::getReservedWords());

		// The store team's pages have addresses of their own there (approvals, quote-pricing)
		if (KenedoPlatform::getName() == 'wordpress') {
			$words = array_merge($words, array_values(KenedoPlatformWordpress::STOREFRONT_PAGE_PATHS));
		}

		KenedoObserver::triggerEvent('onConfigboxGetReservedAddressWords', array(&$words));

		self::$reservedWords = array();

		foreach ($words as $word) {
			$word = strtolower((string) $word);
			self::$reservedWords[$word] = $word;
		}

		return self::$reservedWords;
	}

	/**
	 * @param string $word
	 * @return bool
	 */
	public static function isReserved($word) {
		return isset(self::getReservedWords()[strtolower((string) $word)]);
	}

}
