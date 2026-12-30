<?php

namespace Rovexo\CbxCore\Assistant\Views;

use ConfigboxAiModels;
use ConfigboxChatAdvisorHelper;
use ConfigboxChatCheckoutHelper;
use ConfigboxPrivacyLinks;
use KenedoPlatform;
use Rovexo\CbxCore\Assistant\Views\ChatAdvisorView as ConfigboxViewChatadvisor;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;

use function trim;

/**
 * The chat advisor panel, as one view rendered by whoever wants it.
 *
 * WHY IT IS ITS OWN VIEW. The panel used to be a template inside each host view -
 * `views/configuratorpage/tmpl/chatadvisor.php` and `views/cart/tmpl/chatadvisor.php` - and the
 * fifty-odd lines of shell were byte-identical copies of each other. Nothing shared them; they were
 * kept in step by hand, and they had already started to drift (the cart's copy grew the binding
 * attributes). A change to the input, the ARIA wiring or the greeting had to be made twice, and
 * missing one of them is the kind of bug nobody finds until a screen reader user does.
 *
 * The host pages now render THIS view, which brings its own stylesheets and script, and pipe in what
 * differs. What differs is small:
 *
 * - the SURFACE, which is what tells the server which tools the assistant may hold (see
 *   ConfigboxChatAdvisorHelper::getToolDefinitions);
 * - the BINDING - a cart position and a product - on pages that have to supply one.
 *
 * WHO SUPPLIES THE BINDING, AND WHY ONLY THE CART. Every message the panel posts carries a cart
 * position and a product: the position is what the tools act on and what ownership is checked
 * against, the product is whose catalog digest briefs the assistant. On the configurator both are
 * already on the page - the configurator view carries them as data attributes, because a
 * configurator page IS a position - so nothing needs piping in and the panel reads them from the
 * view next to it. The cart page has no such view, so it passes them here.
 *
 * @see ConfigboxChatAdvisorHelper::getPanelBinding()  where the cart's binding comes from
 * @see assets/javascript/chatadvisor.js              all the behaviour; this is the shell
 * @see docs/technical/com_configbox_chat_advisor.md  §2, the binding
 */
#[LegacyName('ConfigboxViewChatadvisor')]
class ChatAdvisorView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'chatadvisor';

	/** @var string 'configurator', 'cart', 'productlist' (also product and website pages), 'checkout' or 'quoterequest' - where the panel is. */
	protected $surface = 'configurator';

	/** @var int The cart position a fresh conversation binds to. 0 when the page supplies none. */
	protected $cartPositionId = 0;

	/** @var int The product that position is for - whose catalog the assistant is briefed on. */
	protected $productId = 0;

	/** @var int[] Cart position id => product id, for every line in the cart. */
	protected $cartLines = array();

	/**
	 * @var string What the HOST PAGE says about itself, for the product finder - '' on a plain
	 *             product list. See setPageContext().
	 */
	protected $pageContext = '';

	/** @var int The cart that is checked out or requested as a quote (checkout, quoterequest) */
	protected $cartId = 0;

	/** @var int The quote that is checked out, 0 for a cart */
	protected $quoteId = 0;

	/** @var string What the quote request page was opened for (ConfigboxStepAddresses::WAYS) */
	protected $way = '';

	/** @var bool Whether the wrapper is printed: the template's parts go into it */
	protected $isInWrapper = false;

	/**
	 * @return NULL This view renders a shell; it has no records of its own.
	 */
	function getDefaultModel() {
		return NULL;
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/storefront.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/chatadvisor.css';
		return $urls;
	}

	function getJsInitCallsEach() {
		$calls = parent::getJsInitCallsEach();
		$calls[] = 'configbox/chatadvisor::initPanel';
		if ($this->isOnCheckout()) {
			$calls[] = 'configbox/chatcheckout::init';
		}
		return $calls;
	}

	/**
	 * The template inside a view wrapper of its own: the panel brings its stylesheets and its script to
	 * whatever page it stands on, and takes the storefront's tokens and colour scheme from the wrapper. The
	 * wrapper is printed here and not in the template, so an overridden template gets it as well; the corner
	 * the store chose is on it for the same reason. The parts the template loads (toggle, header, form) come
	 * through here too and are printed as they are.
	 *
	 * @param string|null $template
	 */
	function renderView($template = NULL) {

		if ($this->isInWrapper) {
			parent::renderView($template);
			return;
		}

		$this->isInWrapper = true;
		echo '<div '.$this->getViewAttributes().' data-chatadvisor-corner="'.hsc(ConfigboxChatAdvisorHelper::getCorner($this->getSurface())).'">';
		parent::renderView($template);
		echo '</div>';
		$this->isInWrapper = false;

	}

	/**
	 * Tells the product finder where it is. Core mounts that surface on its product list page and
	 * its prompt says so; a host that puts the panel elsewhere - a shopping cart, a home page, a
	 * product page that shows no configurator to this visitor - describes the page here in a line
	 * or two of plain text ("The visitor is on the shopping cart page. The cart holds: Lightbox
	 * 120, 1 x, 412.00 EUR. The checkout is at <url>."). The panel sends it with every message and
	 * the server puts it beside the visitor's words, so the assistant talks about the page the
	 * visitor is actually looking at. Only the productlist surface reads it.
	 *
	 * @param string $pageContext Plain text; markup is stripped server-side
	 * @return $this
	 */
	function setPageContext($pageContext) {
		$this->pageContext = trim((string) $pageContext);
		return $this;
	}

	/**
	 * @return string
	 */
	function getPageContext() {
		return $this->pageContext;
	}

	/**
	 * @param string $surface 'cart', 'productlist', 'checkout', 'quoterequest' or 'configurator'. Anything else is taken as
	 *                        'configurator', the surface with no cart powers - an unrecognised value
	 *                        must fall back to the more restricted one, never the other way round.
	 *                        The helper owns that decision, so the panel and the endpoint cannot
	 *                        disagree about what a surface name means.
	 * @return $this
	 */
	function setSurface($surface) {
		$this->surface = ConfigboxChatAdvisorHelper::normalizeSurface($surface);
		return $this;
	}

	/**
	 * @return string
	 */
	function getSurface() {
		return $this->surface;
	}

	/**
	 * @param int $cartPositionId
	 * @return $this
	 */
	function setCartPositionId($cartPositionId) {
		$this->cartPositionId = (int) $cartPositionId;
		return $this;
	}

	/**
	 * @return int
	 */
	function getCartPositionId() {
		return $this->cartPositionId;
	}

	/**
	 * @param int $productId
	 * @return $this
	 */
	function setProductId($productId) {
		$this->productId = (int) $productId;
		return $this;
	}

	/**
	 * @return int
	 */
	function getProductId() {
		return $this->productId;
	}

	/**
	 * @param int[] $cartLines Cart position id => product id
	 * @return $this
	 */
	function setCartLines(array $cartLines) {
		$this->cartLines = $cartLines;
		return $this;
	}

	/**
	 * @return int[]
	 */
	function getCartLines() {
		return $this->cartLines;
	}

	/**
	 * @param int $cartId
	 * @return $this
	 */
	function setCartId($cartId) {
		$this->cartId = (int) $cartId;
		return $this;
	}

	/**
	 * @return int
	 */
	function getCartId() {
		return $this->cartId;
	}

	/**
	 * @param int $quoteId
	 * @return $this
	 */
	function setQuoteId($quoteId) {
		$this->quoteId = (int) $quoteId;
		return $this;
	}

	/**
	 * @return int
	 */
	function getQuoteId() {
		return $this->quoteId;
	}

	/**
	 * @param string $way
	 * @return $this
	 */
	function setWay($way) {
		$this->way = (string) $way;
		return $this;
	}

	/**
	 * @return string
	 */
	function getWay() {
		return $this->way;
	}

	/**
	 * Whether the panel is on the checkout or the quote request, where it fills in a form (ConfigboxChatCheckoutHelper).
	 *
	 * @return bool
	 */
	function isOnCheckout() {
		return ConfigboxChatCheckoutHelper::isCheckoutSurface($this->surface);
	}

	/**
	 * Whether this panel carries a binding of its own.
	 *
	 * The configurator does not need one (the page has it); the cart does, and a cart with nothing
	 * in it cannot produce one - which is why an empty cart renders no panel at all rather than a
	 * chat window that refuses every message.
	 *
	 * @return bool
	 */
	function hasBinding() {
		return ($this->cartPositionId !== 0);
	}

	/**
	 * The first message in the panel: the store's own greeting, or the default one.
	 *
	 * A getter rather than a lookup in the template, so the template stays markup and the settings
	 * are read in one place.
	 *
	 * @return string
	 */
	function getGreeting() {

		$settings = ConfigboxChatAdvisorHelper::getSettings();

		// Before the store's own: that one offers to configure, and there is nothing to configure here
		if ($this->surface === ConfigboxChatCheckoutHelper::SURFACE_CHECKOUT) {
			return KText::_('AI_GREETING_CHECKOUT', 'Hi! I can fill in this page for you or explain what it asks for. How can I help?');
		}
		if ($this->surface === ConfigboxChatCheckoutHelper::SURFACE_QUOTE) {
			return KText::_('AI_GREETING_QUOTE_REQUEST', 'Hi! I can fill in the quote request for you or explain what it asks for. How can I help?');
		}

		// A greeting the store WROTE wins on every surface. It is one setting shared by both panels,
		// which is right for most stores - the voice is the shop's, not the feature's - but a shop
		// that has written a configurator-specific greeting will see it on list pages too. That is
		// the documented trade; a second greeting setting is the fix if anyone wants one.
		if (trim($settings['greeting']) !== '') {
			return $settings['greeting'];
		}

		// The DEFAULT, though, has to match the surface. The configurator's offers to set up the
		// configuration and talks about "this product"; on a list page there is no such product and
		// nothing to configure yet, so that greeting opens the conversation by misdescribing it.
		if ($this->surface === 'productlist') {
			return KText::_('Hi! Tell me what you are looking for and I will find the right product for you - what it is for, where it goes, anything that matters.');
		}

		return KText::_('Hi! Ask me anything about this product - I can explain the options and set up the configuration for you.');

	}

	/**
	 * The name of the company the visitor's messages go to - the provider of the store's chat model ('' for a model
	 * this version does not know). The notice names it (EU AI Act Art. 50, GDPR Art. 13).
	 *
	 * @return string
	 */
	function getProviderName() {
		$settings = ConfigboxChatAdvisorHelper::getSettings();
		return ConfigboxAiModels::getProviderName((string) $settings['model']);
	}

	/**
	 * @return string The store's privacy policy, or '' (the notice then has no link)
	 * @see ConfigboxPrivacyLinks::getPrivacyPolicyUrl()
	 */
	function getPrivacyPolicyUrl() {
		return ConfigboxPrivacyLinks::getPrivacyPolicyUrl();
	}

	/**
	 * Whether the visitor has to agree before the first message (setting "Ask visitors to agree before the first
	 * message", `ai_ask_consent`). The notice then shows "I agree" and the input stays off until it is clicked;
	 * the endpoint refuses messages without the agreement.
	 *
	 * @return bool
	 */
	function asksForConsent() {
		$settings = ConfigboxChatAdvisorHelper::getSettings();
		return !empty($settings['askConsent']);
	}

}
