<?php
defined('CB_VALID_ENTRY') or die();

use Rovexo\CbxCore\Cbx;
use Rovexo\CbxCore\Framework\Platform\MenuPages;

/**
 * The readable addresses of the steps between the cart and the order (Commerce checkout):
 *
 *   step                              link, before routing                          English / German address
 *   the quote request                 view=commerce2exit&for=quote                  /cart/quote · /warenkorb/angebot
 *     for another cart than the own   view=commerce2exit&cart_id=12&for=quote       /cart/12/quote
 *   "Who is this for?" before the     view=commerce2exit&for=checkout               /cart/checkout · /warenkorb/kasse
 *     checkout (sales partners, staff)
 *   the former choice page            view=commerce2exit                            /cart/checkout-or-quote · /warenkorb/kasse-oder-angebot
 *     (leads on, getExitTarget())
 *   checkout                          view=commerce2checkout                        /checkout · /kasse
 *     for another cart                view=commerce2checkout&cart_id=12             /checkout/12
 *     of a quote                      view=commerce2checkout&quote_id=7             /checkout/quote/7 · /kasse/angebot/7
 *   a new address on the way          view=commerce2addresses&cart_id=12            /checkout/addresses · /kasse/adressen
 *   payment                           view=commerce2payment&order_id=9              /checkout/payment/9 · /kasse/zahlung/9
 *   classic quote request             view=rfq                                      /cart/request-quote · /warenkorb/angebot-anfragen
 *   after it was sent                 view=rfqthankyou&order_id=9                   /cart/quote-requested/9 · /warenkorb/angebot-angefragt/9
 *   save the cart for later           view=saveorder                                /cart/save · /warenkorb/speichern
 *
 * The first word is the menu item's: the cart's ("Cart", view=cart) for the cart exit and the quote request, the checkout's ("Checkout",
 * view=checkout) for the rest. Without such a menu item the words stand behind the component
 * (/component/configbox/kasse). A menu item for the step's own view wins over both. The order's page after the
 * payment and the quote's page are the customer area's or the partner area's (ConfigboxCommerce2Partner::
 * getDocumentLink()).
 *
 * The cart's id is in the address only for a cart that is not the visitor's own current one: it grants nothing,
 * the pages check that the cart is the visitor's.
 *
 * The words are ConfigboxCommerce2Partner::PATH_WORDS (keys checkout, checkout-or-quote, payment, quote,
 * addresses, request-quote, quote-requested and save), one per language, English the fallback; a store changes them with the event
 * onConfigboxGetStepAddressWords. Reading accepts the language's word and the English one, so a link keeps
 * working after a word changed.
 *
 * Links that name a task (forms, the page's own requests, the payment provider's return, cancel and webhook) keep
 * their plain addresses.
 *
 * The word "checkout" is the classic checkout's too: see opensCommerceCheckout().
 */
class ConfigboxStepAddresses {

	/** The views that have a step's address */
	const VIEWS = array('commerce2exit', 'commerce2checkout', 'commerce2addresses', 'commerce2payment', 'rfq', 'rfqthankyou', 'saveorder');

	/** Their words in ConfigboxCommerce2Partner::PATH_WORDS */
	const WORD_KEYS = array('checkout', 'checkout-or-quote', 'payment', 'quote', 'addresses', 'request-quote', 'quote-requested', 'save');

	/** The ways out of the cart (the parameter `for` of view=commerce2exit) */
	const WAY_CHECKOUT = 'checkout';
	const WAY_QUOTE = 'quote';
	const WAYS = array(self::WAY_CHECKOUT, self::WAY_QUOTE);

	/** @var string[][] Memo of getWords(), by language tag */
	protected static $words = array();

	/**
	 * @param string $langTag '' for the current language
	 * @return string[] The steps' words of a language, key => word (see WORD_KEYS)
	 */
	public static function getWords($langTag = '') {

		$tag = ((string) $langTag !== '') ? (string) $langTag : (string) KenedoPlatform::p()->getLanguageTag();

		if (isset(self::$words[$tag])) {
			return self::$words[$tag];
		}

		$all = ConfigboxCommerce2Partner::getPathWords($tag);
		$words = array();

		foreach (self::WORD_KEYS as $key) {
			$words[$key] = $all[$key];
		}

		KenedoObserver::triggerEvent('onConfigboxGetStepAddressWords', array(&$words, $tag));

		foreach (self::WORD_KEYS as $key) {
			$word = strtolower(trim((string) ($words[$key] ?? '')));
			$words[$key] = preg_match('/^[a-z0-9][a-z0-9-]*$/', $word) ? $word : $all[$key];
		}

		self::$words[$tag] = $words;

		return $words;
	}

	/**
	 * @param string $key One of WORD_KEYS
	 * @param string $langTag '' for the current language
	 * @return string
	 */
	public static function getWord($key, $langTag = '') {
		$words = self::getWords($langTag);
		return isset($words[$key]) ? $words[$key] : (string) $key;
	}

	/**
	 * Whether a word of an address stands for one of the steps' words: the language's word, the word core has
	 * for it, or the English one.
	 *
	 * @param string $word
	 * @param string $key One of WORD_KEYS
	 * @param string $langTag '' for the current language
	 * @return bool
	 */
	public static function isWord($word, $key, $langTag = '') {
		$word = (string) $word;
		return $word !== '' && ($word === self::getWord($key, $langTag) || ConfigboxCommerce2Partner::isPathWord($word, $key, $langTag));
	}

	/**
	 * @return string[] The words no product and no product list may get as its URL segment, because an address
	 *                  starts with them where no menu item leads to the checkout (/component/configbox/kasse):
	 *                  the checkout's word in every language and the store's own.
	 * @see ConfigboxAddressWords::getReservedWords()
	 */
	public static function getReservedWords() {

		$words = array();

		foreach (ConfigboxCommerce2Partner::PATH_WORDS as $languageWords) {
			if (isset($languageWords['checkout'])) {
				$words[] = $languageWords['checkout'];
			}
		}

		foreach (KenedoLanguageHelper::getActiveLanguageTags() as $tag) {
			$words[] = self::getWord('checkout', $tag);
		}

		return array_values(array_unique($words));
	}

	// ================================================================================================
	// Links, before routing
	// ================================================================================================

	/**
	 * The page a cart is left on for a quote request (WAY_QUOTE), or where a sales partner's person or staff say who the
	 * order is for (WAY_CHECKOUT; everybody else goes straight on to the checkout from there).
	 *
	 * @param int    $cartId 0 for the visitor's current cart
	 * @param string $way    WAY_QUOTE or WAY_CHECKOUT; '' for the address of the former choice page (getExitTarget())
	 * @return string
	 */
	public static function getExitLink($cartId = 0, $way = '') {
		return 'index.php?option=com_configbox&view=commerce2exit'.(((int) $cartId) ? '&cart_id='.(int) $cartId : '')
			.(in_array($way, self::WAYS, true) ? '&for='.$way : '');
	}

	/**
	 * @return string The way out of the cart the request is about: WAY_CHECKOUT, WAY_QUOTE, '' for none
	 */
	public static function getRequestedWay() {
		$way = KRequest::getKeyword('for', '');
		return in_array($way, self::WAYS, true) ? $way : '';
	}

	/**
	 * Where an address of the cart's way out leads on to, for this person and this cart. The address of the former choice
	 * page (no way in it: an old e-mail, a bookmark) leads to the one way that is open, or to the cart where both are.
	 * For every platform's routing and for the page itself.
	 *
	 * @param int    $cartId  0 for the visitor's current cart
	 * @param string $way     WAY_CHECKOUT, WAY_QUOTE, '' for the old address
	 * @param object $options ConfigboxBuyingOptions::forCart()
	 * @param bool   $isAgent A sales partner's person or staff: they say who the order is for first
	 * @return string A link before routing; '' where the page itself is right (also to say that nothing is open)
	 */
	public static function getExitTarget($cartId, $way, $options, $isAgent) {

		if (!$options->mayOrder && !$options->mayQuote) {
			return '';
		}

		$cartLink = 'index.php?option=com_configbox&view=cart'.(((int) $cartId && (int) $cartId !== self::getCurrentCartId()) ? '&cart_id='.(int) $cartId : '');

		if ($way === '') {
			if ($options->mayOrder && $options->mayQuote) {
				return $cartLink;
			}
			$way = $options->mayOrder ? self::WAY_CHECKOUT : self::WAY_QUOTE;
			return ($way === self::WAY_CHECKOUT && !$isAgent) ? self::getCheckoutLink($cartId) : self::getExitLink($cartId, $way);
		}

		if ($way === self::WAY_CHECKOUT) {
			if (!$options->mayOrder) {
				return self::getExitLink($cartId, self::WAY_QUOTE);
			}
			return $isAgent ? '' : self::getCheckoutLink($cartId);
		}

		return $options->mayQuote ? '' : $cartLink;
	}

	/**
	 * @param int    $cartId 0 for the visitor's current cart
	 * @param string $payment cancelled | failed: the checkout says so above the form; '' says nothing
	 * @return string
	 */
	public static function getCheckoutLink($cartId = 0, $payment = '') {
		return 'index.php?option=com_configbox&view=commerce2checkout'.(((int) $cartId) ? '&cart_id='.(int) $cartId : '')
			.(((string) $payment !== '') ? '&payment='.rawurlencode((string) $payment) : '');
	}

	/**
	 * @param int    $quoteId
	 * @param string $payment cancelled | failed, '' for nothing
	 * @return string
	 */
	public static function getQuoteCheckoutLink($quoteId, $payment = '') {
		return 'index.php?option=com_configbox&view=commerce2checkout&quote_id='.(int) $quoteId
			.(((string) $payment !== '') ? '&payment='.rawurlencode((string) $payment) : '');
	}

	/**
	 * The page a new address is added on, on the way through the cart exit.
	 *
	 * @param int    $cartId
	 * @param string $way The way it leads back to: WAY_QUOTE or WAY_CHECKOUT
	 * @return string
	 */
	public static function getAddressesLink($cartId, $way = '') {
		return 'index.php?option=com_configbox&view=commerce2addresses&cart_id='.(int) $cartId.(in_array($way, self::WAYS, true) ? '&for='.$way : '');
	}

	/**
	 * The payment page of an order (the on-page card form, 3-D Secure, the hand-over to the provider).
	 *
	 * @param int $orderId
	 * @return string
	 */
	public static function getPaymentLink($orderId) {
		return 'index.php?option=com_configbox&view=commerce2payment&order_id='.(int) $orderId;
	}

	/**
	 * The classic quote request's form (Commerce off, or the store's classic buttons).
	 *
	 * @param int $cartId 0 for the visitor's current cart
	 * @return string
	 */
	public static function getQuoteRequestLink($cartId = 0) {
		return 'index.php?option=com_configbox&view=rfq'.(((int) $cartId) ? '&cart_id='.(int) $cartId : '');
	}

	/**
	 * The page that saves the cart for later (the cart's "Save for later" opens it as a dialog; the page is for a
	 * direct link and without scripts).
	 *
	 * @param int $cartId 0 for the visitor's current cart
	 * @return string
	 */
	public static function getSaveCartLink($cartId = 0) {
		return 'index.php?option=com_configbox&view=saveorder'.(((int) $cartId) ? '&cart_id='.(int) $cartId : '');
	}

	/**
	 * The page after a classic quote request was sent.
	 *
	 * @param int $orderId
	 * @return string
	 */
	public static function getQuoteRequestedLink($orderId) {
		return 'index.php?option=com_configbox&view=rfqthankyou&order_id='.(int) $orderId;
	}

	// ================================================================================================
	// The cart
	// ================================================================================================

	/**
	 * @return int The visitor's current cart, 0 for none
	 */
	public static function getCurrentCartId() {
		return (int) KenedoModel::getModel('ConfigboxModelCart')->getSessionCartId();
	}

	/**
	 * An address without a cart's id is about the visitor's current cart: the request gets its id, for the page and
	 * its checks. Does nothing where the request names a cart or a quote.
	 */
	public static function useCurrentCart() {

		if (KRequest::getInt('cart_id') || KRequest::getInt('quote_id')) {
			return;
		}

		$cartId = self::getCurrentCartId();

		if ($cartId) {
			KRequest::setVar('cart_id', $cartId);
		}
	}

	// ================================================================================================
	// Building and reading the addresses (Joomla's router; router.php)
	// ================================================================================================

	/**
	 * The words of a step's address (KenedoController::getUrlSegments() of the four controllers). The parameters
	 * that became words are taken out of $query; the rest stays the query string (payment=cancelled).
	 *
	 * @param string[] $query Query parameters as Joomla's router has them
	 * @return string[]
	 */
	public static function getUrlSegments(&$query) {

		if (!empty($query['task'])) {
			return array();
		}

		$view = isset($query['view']) ? strtolower((string) $query['view']) : '';
		$langTag = (!empty($query['lang'])) ? (string) $query['lang'] : (string) KenedoPlatform::p()->getLanguageTag();
		$cartId = isset($query['cart_id']) ? (int) $query['cart_id'] : 0;
		$otherCart = ($cartId && $cartId !== self::getCurrentCartId()) ? (string) $cartId : '';
		$anchor = 'checkout';

		if (!in_array($view, self::VIEWS, true)) {
			return array();
		}

		// A menu item of the step's own view wins: its address, the ids in the query string (the current cart's left out)
		$ownItemId = KenedoRouterHelper::getItemIdByLink('index.php?option=com_configbox&view='.$view, $langTag);
		if ($ownItemId) {
			$query['Itemid'] = $ownItemId;
			unset($query['view']);
			if ($cartId && $otherCart === '') {
				unset($query['cart_id']);
			}
			return array();
		}

		switch ($view) {

			case 'commerce2exit':
				$anchor = 'cart';
				$segments = ($otherCart !== '') ? array($otherCart) : array();
				$way = (isset($query['for']) && in_array($query['for'], self::WAYS, true)) ? (string) $query['for'] : '';
				$segments[] = self::getWord(($way !== '') ? $way : 'checkout-or-quote', $langTag);
				unset($query['cart_id'], $query['for']);
				break;

			case 'commerce2checkout':
				if (!empty($query['quote_id'])) {
					$segments = array(self::getWord('quote', $langTag), (string) (int) $query['quote_id']);
					unset($query['quote_id'], $query['cart_id']);
				}
				else {
					$segments = ($otherCart !== '') ? array($otherCart) : array();
					unset($query['cart_id']);
				}
				break;

			case 'commerce2addresses':
				// Without a cart it is the address book, which is a tab of the customer area
				if (!$cartId) {
					return array();
				}
				$segments = array(self::getWord('addresses', $langTag));
				if ($otherCart !== '') {
					$segments[] = $otherCart;
				}
				unset($query['cart_id']);
				break;

			case 'commerce2payment':
				if (empty($query['order_id'])) {
					return array();
				}
				$segments = array(self::getWord('payment', $langTag), (string) (int) $query['order_id']);
				unset($query['order_id']);
				break;

			// The classic quote request: .../cart/request-quote, and .../cart/quote-requested/9 after it was sent
			case 'rfq':
				$anchor = 'cart';
				$segments = ($otherCart !== '') ? array($otherCart) : array();
				$segments[] = self::getWord('request-quote', $langTag);
				unset($query['cart_id']);
				break;

			case 'saveorder':
				$anchor = 'cart';
				$segments = ($otherCart !== '') ? array($otherCart) : array();
				$segments[] = self::getWord('save', $langTag);
				unset($query['cart_id']);
				break;

			case 'rfqthankyou':
				if (empty($query['order_id'])) {
					return array();
				}
				$anchor = 'cart';
				$segments = array(self::getWord('quote-requested', $langTag), (string) (int) $query['order_id']);
				unset($query['order_id']);
				break;

			default:
				return array();
		}

		$itemId = KenedoRouterHelper::getItemIdByLink('index.php?option=com_configbox&view='.$anchor, $langTag);

		unset($query['view']);

		if ($itemId) {
			$query['Itemid'] = $itemId;
		}
		else {
			unset($query['Itemid']);
			array_unshift($segments, ($anchor === 'cart') ? 'cart' : self::getWord('checkout', $langTag));
		}

		return $segments;
	}

	/**
	 * Reads a step's address back (router.php, before the views' own cases).
	 *
	 * @param string   $activeViewName The view of the menu item the address starts with, '' for none
	 * @param string[] $segments The words after the menu item's address
	 * @return string[]|null The request parameters; null for an address that is not a step's
	 */
	public static function parseSegments($activeViewName, array $segments) {

		$words = array_map('strval', array_values($segments));

		if ($activeViewName === 'cart' || $activeViewName === 'checkout') {
			$anchor = $activeViewName;
		}
		elseif ($activeViewName === '' && count($words) >= 2 && $words[0] === 'cart') {
			$anchor = 'cart';
			array_shift($words);
		}
		elseif ($activeViewName === '' && $words && self::isWord($words[0], 'checkout')) {
			// A product or a product list that had this word as its segment before it was reserved keeps it
			if (count($words) === 1 && $words[0] !== 'checkout' && (KenedoRouterHelper::getProdId($words[0]) || KenedoRouterHelper::getListIdForAddress($words[0]))) {
				return null;
			}
			$anchor = 'checkout';
			array_shift($words);
		}
		else {
			return null;
		}

		$count = count($words);

		if ($anchor === 'cart') {

			if ($count === 1 && self::isWord($words[0], 'checkout-or-quote')) {
				return array('view' => 'commerce2exit');
			}

			if ($count === 2 && ctype_digit($words[0]) && self::isWord($words[1], 'checkout-or-quote')) {
				return array('view' => 'commerce2exit', 'cart_id' => (int) $words[0]);
			}

			// .../cart/quote, .../cart/checkout, and the same with another cart's id in front
			$wayWord = ($count === 1) ? $words[0] : (($count === 2 && ctype_digit($words[0])) ? $words[1] : '');
			foreach (self::WAYS as $way) {
				if ($wayWord !== '' && self::isWord($wayWord, $way)) {
					return array('view' => 'commerce2exit', 'for' => $way) + (($count === 2) ? array('cart_id' => (int) $words[0]) : array());
				}
			}

			if ($count === 1 && self::isWord($words[0], 'request-quote')) {
				return array('view' => 'rfq');
			}

			if ($count === 2 && ctype_digit($words[0]) && self::isWord($words[1], 'request-quote')) {
				return array('view' => 'rfq', 'cart_id' => (int) $words[0]);
			}

			if ($count === 1 && self::isWord($words[0], 'save')) {
				return array('view' => 'saveorder');
			}

			if ($count === 2 && ctype_digit($words[0]) && self::isWord($words[1], 'save')) {
				return array('view' => 'saveorder', 'cart_id' => (int) $words[0]);
			}

			if ($count === 2 && ctype_digit($words[1]) && self::isWord($words[0], 'quote-requested')) {
				return array('view' => 'rfqthankyou', 'order_id' => (int) $words[1]);
			}

			return null;
		}

		// The word alone: the classic checkout's or the Commerce checkout, ConfigboxControllerCheckout::display() decides
		if ($count === 0) {
			return array('view' => 'checkout');
		}

		if ($count === 1 && ctype_digit($words[0])) {
			return array('view' => 'commerce2checkout', 'cart_id' => (int) $words[0]);
		}

		if ($count === 2 && ctype_digit($words[1]) && self::isWord($words[0], 'quote')) {
			return array('view' => 'commerce2checkout', 'quote_id' => (int) $words[1]);
		}

		if ($count === 2 && ctype_digit($words[1]) && self::isWord($words[0], 'payment')) {
			return array('view' => 'commerce2payment', 'order_id' => (int) $words[1]);
		}

		if (($count === 1 || ($count === 2 && ctype_digit($words[1]))) && self::isWord($words[0], 'addresses')) {
			$vars = array('view' => 'commerce2addresses', 'checkout' => 1);
			if ($count === 2) {
				$vars['cart_id'] = (int) $words[1];
			}
			return $vars;
		}

		return null;
	}

	// ================================================================================================
	// The pages
	// ================================================================================================

	/**
	 * Whether the classic checkout's address (its menu item "Checkout", view=checkout, or .../checkout) opens the
	 * Commerce checkout of the visitor's cart instead: where the store has the Commerce checkout (mode eval or
	 * live, the host does not run checkout) and the request is no classic checkout's - those name their order
	 * (order_id) or are the cart page's own request for its checkout part (output_mode).
	 *
	 * A classic store's addresses do not change: without the Commerce checkout everything is as before.
	 *
	 * @return bool
	 */
	public static function opensCommerceCheckout() {

		if (KRequest::getInt('order_id') || KRequest::getString('output_mode', '') !== '' || !in_array(KRequest::getKeyword('task', ''), array('', 'display'), true)) {
			return false;
		}

		return ConfigboxCommerce2Settings::isEnabled() && !ConfigboxCommerce2Settings::hostOwnsCheckout();
	}

	/**
	 * The address a step's page was opened by in the old form (?controller=commerce2exit&cart_id=12,
	 * ?option=com_configbox&controller=commerce2checkout&quote_id=7) leads on to its readable one. Only a page
	 * view: a GET without a task, not a script's request; and only where the site has readable addresses.
	 *
	 * @param string $view One of VIEWS
	 * @return string The readable address, '' where the visitor stays
	 */
	public static function getReadableAddress($view) {

		// Only where the pages' addresses hang off the storefront's menu and both forms open the page (Joomla)
		if (!Cbx::container()->has(MenuPages::class) || strtoupper((string) KRequest::getServer('REQUEST_METHOD')) !== 'GET') {
			return '';
		}

		if (KRequest::getKeyword('task', '') !== '' || KRequest::getString('output_mode', '') !== '' || strtolower((string) KRequest::getServer('HTTP_X_REQUESTED_WITH')) === 'xmlhttprequest') {
			return '';
		}

		$queryString = (string) parse_url((string) KRequest::getServer('REQUEST_URI'), PHP_URL_QUERY);
		parse_str($queryString, $asked);

		// Asked for by its words already
		if (!isset($asked['controller']) && !isset($asked['view'])) {
			return '';
		}

		unset($asked['option'], $asked['controller'], $asked['view'], $asked['Itemid'], $asked['lang'], $asked['task'], $asked['format']);

		$link = 'index.php?option=com_configbox&view='.$view.($asked ? '&'.http_build_query($asked) : '');
		$address = (string) KLink::getRoute($link, false);

		// No readable addresses on this site (SEF off)
		if ($address === '' || strpos($address, 'option=com_configbox') !== false) {
			return '';
		}

		// A page without words for what was asked (the thanks for a request, without the request's number) keeps its
		// plain address: leading there would lead back here, in a circle
		parse_str((string) parse_url($address, PHP_URL_QUERY), $kept);

		if (isset($kept['view']) || isset($kept['controller'])) {
			return '';
		}

		return $address;
	}

	/**
	 * What every step's page says about itself: not for search engines, and its place in the breadcrumb after the
	 * menu item it hangs off (Cart > Checkout or quote).
	 *
	 * @param string $title The page's title
	 */
	public static function describePage($title) {

		if (KRequest::getString('output_mode', '') !== '') {
			return;
		}

		KenedoPlatform::p()->setMetaTag('robots', 'noindex, nofollow');

		if ((string) $title !== '') {
			KenedoPlatform::p()->addToHostBreadcrumb((string) $title);
		}
	}

	/**
	 * The same step in every other language, for the language switcher (ConfigboxHelperAssociation).
	 *
	 * @return string[] language tag => link before routing
	 */
	public static function getLanguageLinks() {

		$view = KRequest::getKeyword('view', '');

		if (!in_array($view, self::VIEWS, true)) {
			return array();
		}

		$link = 'index.php?option=com_configbox&view='.$view;

		foreach (array('cart_id', 'quote_id', 'order_id') as $name) {
			if (KRequest::getInt($name)) {
				$link .= '&'.$name.'='.KRequest::getInt($name);
			}
		}

		if (self::getRequestedWay() !== '') {
			$link .= '&for='.self::getRequestedWay();
		}

		$links = array();

		foreach (KenedoLanguageHelper::getActiveLanguageTags() as $tag) {
			$links[$tag] = $link.'&lang='.$tag;
		}

		return $links;
	}

}
