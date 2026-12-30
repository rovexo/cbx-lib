<?php

namespace Rovexo\CbxCore\Sales\Views;

use CbSettings;
use Commerce2FreezeService;
use ConfigboxBuyingOptions;
use ConfigboxCommerce2CustomerArea;
use ConfigboxCommerce2Party;
use ConfigboxCommerce2Settings;
use ConfigboxConfiguratorApiHelper;
use ConfigboxGuestAccount;
use ConfigboxStepAddresses;
use ConfigboxStorefrontCatalogHelper;
use ConfigboxTracking;
use Exception;
use KenedoPlatform;
use KRequest;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Http\Link as KLink;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Framework\Mvc\View as KenedoView;
use Rovexo\CbxCore\Framework\Texts\Text as KText;
use Rovexo\CbxCore\Sales\Views\Commerce2ExitView as ConfigboxViewCommerce2Exit;

use function count;
use function in_array;
use function json_encode;
use function sprintf;

/**
 * ConfigboxViewCommerce2Exit — the Commerce 2 cart-exit-choice screen.
 *
 * Shows the live cart summary and the exit paths available to the current party: every logged-in buyer can
 * check out or self-quote; a sales agent additionally gets the customer picker + the "raise for this
 * customer" path. Billing/shipping are chosen from the relevant party's address book. In the storefront design
 * (storefront.css, the checkout's grid and summary from commerce2-checkout.css, its own parts in
 * commerce2-exit.css): the cards on the left, the cart beside them, folded into one line on a phone.
 *
 * Re-asserts the mode gate in prepareTemplateVars() — a direct hit on this view when the mode is off is
 * turned away, matching the controller guard.
 */
#[LegacyName('ConfigboxViewCommerce2Exit')]
class Commerce2ExitView extends KenedoView {

	/** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
	public const SLUG = 'commerce2exit';

	public $component = 'com_configbox';
	public $controllerName = 'commerce2exit';

	/** @var int */
	public $cartId;
	/** @var object legacy cart details (ConfigboxModelCart::getCartDetails) */
	public $cart;
	/** @var int the current user's party (author) */
	public $authorPartyId;
	/** @var bool whether the current party acts as an agent */
	public $isAgent = false;
	/** @var object[] the customers this agent owns (agent only) */
	public $customers = array();
	/** @var int the customer currently bound to the cart (agent path); 0 if none, or no longer one of the agent's */
	public $boundCustomerPartyId = 0;
	/** @var string the bound customer's name */
	public $boundCustomerName = '';
	/** @var string rendered customer-picker sub-view HTML (agent only) */
	public $customerPickerHtml = '';
	/**
	 * @var string[] Who the cart can become a quote or order for, in order: customer (a sales partner's person or staff,
	 *               ConfigboxCommerce2Party::isAgent()), self (where this person may check out or request a quote).
	 *               With two, the page asks "Who is this for?" (tmpl/whofor.php); with one it shows that part alone.
	 */
	public $exitChoices = array();
	/** @var string The choice open to begin with: customer for an agent, else self */
	public $exitChoice = 'self';
	/** @var bool Whether the page asks "Who is this for?" (two choices); the parts' headings follow it */
	public $asksWhoFor = false;

	/** @var bool nobody is signed in: the quote request asks for the visitor's details (ConfigboxGuestAccount) */
	public $isGuest = false;
	/** @var string a visitor's "Your details" (views/commerce2guestdetails), '' for somebody signed in */
	public $guestDetailsHtml = '';
	/** @var string the forms of the sign-in in "Your details", printed after the request's form (views/commerce2guestdetails part 'signinforms') */
	public $guestSignInFormsHtml = '';
	/** @var string[] what a visitor typed before the page sent them back, field => value */
	public $keptEntries = array();

	/**
	 * @var array[] What the server found wrong at the request's fields before it sent the visitor back (field, message -
	 *      ConfigboxGuestAccount::keepIssues()). On the view's element as data-field-issues; configbox/fielderrors says
	 *      each at its field and brings the first into view.
	 */
	public $fieldIssues = array();

	/**
	 * @var string What the page is for: 'quote' (the quote request) or 'checkout' (who the order is for - only a sales
	 *             partner's people and staff see that page, everybody else is in the checkout already)
	 */
	public $way = '';
	/** @var bool the page is the quote request ($way) */
	public $quoteOnly = false;
	/** @var object[] the buyer's addresses to choose from: their own, then their company's (is_company_address; ConfigboxModelAddress::getUsableAddresses()) */
	public $addresses = array();
	/** @var bool whether the cart has any positions */
	public $hasItems = false;
	/**
	 * @var bool whether this customer may order the cart straight away - not where prices are on request or
	 *           hidden (the group's or a product's), nor for a group without checkout
	 *           (ConfigboxCommerce2DirectOrder::getBlocker())
	 */
	public $mayOrder = true;
	/** @var bool whether this customer may request a quote (the customer group's Enable Quotation Request) */
	public $mayQuote = true;
	/** @var string why this customer can neither order nor request a quote here; '' where one of the two is open */
	public $blockedMessage = '';
	/** @var bool whether "Prices on request" stands where Check out now would (ConfigboxConfiguratorApiHelper::showsPricesOnRequestNote()) */
	public $showPricesOnRequestNote = false;

	/**
	 * @var string Why the cart has no total, where a product hides its price (ConfigboxBuyingOptions::getNoTotalSentence()); self.php and agent.php print it
	 */
	public $noTotalSentence = '';
	/** @var int the address the billing select starts on (the customer's default, Commerce2FreezeService::defaultAddressIds()) */
	public $defaultBillingAddressId = 0;
	/** @var int the address the delivery select starts on */
	public $defaultShippingAddressId = 0;
	/** @var int The address just added in the customer area (the request's address_id), chosen for both; 0 for none */
	public $addedAddressId = 0;
	/** @var string What the page says about it: "Address saved. ... is chosen for the invoice and the delivery." ('' for none) */
	public $addedAddressNotice = '';
	/**
	 * @var string The cart's figures as a quote or order would get them, taxed for the addresses in the
	 *             selects (the checkout's summary, ConfigboxViewCommerce2Checkout layout 'summary'); '' where
	 *             prices are not shown to this customer
	 */
	public $summaryHtml = '';
	/** @var string the cart's lines without prices, where $summaryHtml is '' */
	public $linesHtml = '';
	/** @var string the summary's total, for the folded cart on a phone; '' where prices are not shown */
	public $totalText = '';
	/** @var string where the page asks for the summary again when an address select changes (XHR) */
	public $urlSummary = '';

	/** @var string "2 items" */
	public $countText = '';
	/** @var string Keeps the ids of tmpl/referencefields.php apart; set by the part that renders it */
	public $formPrefix = '';

	// Action URLs
	public $urlCheckout;
	public $urlCheckoutOrder;
	public $urlSelfQuote;
	public $urlAgentQuote;
	public $urlBindCustomer;
	/** @var string "Add an address" / "Manage addresses": the customer area's Addresses tab and back (ConfigboxCommerce2CustomerArea::getAddAddressLink()) */
	public $urlAddAddress;
	public $urlBackToCart;
	/** @var string the product list an empty cart leads to, as on the empty cart page (setting 'continue_list_id') */
	public $urlContinueShopping;

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	/**
	 * @return string What this customer can do here: "Checkout", "Request a quote", or both. Where neither is
	 *                open, and for an empty cart, the general title.
	 */
	function getPageTitle() {
		if ($this->hasItems && $this->mayOrder && !$this->mayQuote) {
			return KText::_('COMMERCE2_CHECKOUT_TITLE');
		}
		if ($this->hasItems && $this->mayQuote && !$this->mayOrder) {
			return KText::_('COMMERCE2_STORE_EXIT_SELF_QUOTE');
		}
		return KText::_('COMMERCE2_STORE_EXIT_TITLE');
	}

	/** @var object|null "I'm buying as" (ConfigboxBuyerType::resolve()) for the buyer's own request - part 'buyertype' */
	public $buyer = null;

	/**
	 * The block "I'm buying as" (ConfigboxViewCommerce2Buyertype) for the quote request's part 'buyertype'.
	 *
	 * @return string HTML
	 */
	public function getBuyerTypeHtml() {
		if (!$this->buyer) {
			return '';
		}
		$view = KenedoView::getView('ConfigboxViewCommerce2Buyertype');
		$view->buyer = $this->buyer;
		$view->context = 'quote_request';
		$view->idPrefix = 'quote_buyer';
		$view->showKnown = (!$this->buyer->fixed && $this->buyer->stored->type !== '');
		$view->startOpen = false;
		$view->prepareTemplateVars();
		return $view->getViewOutput();
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/kenedo/external/tom-select-2.6.2/css/tom-select.bootstrap5.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/storefront.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/commerce2-checkout.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/commerce2-exit.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/buyertype.css';
		// A visitor can open the sign-in on the page
		if (KenedoPlatform::p()->isLoggedIn() == false) {
			$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/login.css';
		}
		return $urls;
	}

	/** The request of a quote has begun; for a sales partner's person ordering for a customer, the checkout has. */
	function getTrackingData() {
		if (!$this->hasItems) {
			return array();
		}
		$name = ($this->way === ConfigboxStepAddresses::WAY_CHECKOUT || !$this->mayQuote) ? 'begin_checkout' : 'quote_request_start';
		return array('events' => array(array(
			'name' => $name,
			'params' => ConfigboxTracking::getCartParams($this->cart),
			// Reloading the page, or going on to the checkout, starts nothing new
			'once' => $name.'-cart-'.(int) $this->cartId,
		)));
	}

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/commerce2exit::initExitPage';
		return $calls;
	}

	function getViewAttributes() {
		$attributes = parent::getViewAttributes();
		if ($this->fieldIssues) {
			$attributes .= ' data-field-issues="'.hsc(json_encode($this->fieldIssues)).'"';
		}
		return $attributes;
	}

	/** Append the styling/test hook class to the wrapper (getViewAttributes already renders class="…"; a
	 * second class attribute on the template div would be invalid HTML and silently dropped). */
	function getViewCssClasses() {
		$classes = parent::getViewCssClasses();
		$classes[] = 'commerce2-exit-view';
		return $classes;
	}

	function prepareTemplateVars() {

		// Re-assert the gate: this view is never shown when the subsystem is off.
		if (ConfigboxCommerce2Settings::isEnabled() == false) {
			throw new Exception('The Commerce 2 subsystem is not active.');
		}
		$this->isGuest = (KenedoPlatform::p()->isLoggedIn() == false);
		if ($this->isGuest && ConfigboxGuestAccount::isAllowed(ConfigboxGuestAccount::PURPOSE_QUOTE) == false) {
			throw new Exception(KText::_('COMMERCE2_STORE_NOT_LOGGED_IN'));
		}

		$cartModel = KenedoModel::getModel('ConfigboxModelCart');

		$this->cartId = KRequest::getInt('cart_id');
		if (!$this->cartId || $cartModel->cartBelongsToUser($this->cartId) == false) {
			throw new Exception(KText::_('COMMERCE2_STORE_CART_NOT_YOURS'));
		}

		$this->cart = $cartModel->getCartDetails($this->cartId);
		$this->hasItems = (!empty($this->cart) && !empty($this->cart->positions));

		$this->authorPartyId = $this->isGuest ? 0 : ConfigboxCommerce2Party::resolveOrCreateCurrentParty();
		$this->isAgent = ConfigboxCommerce2Party::isAgent($this->authorPartyId);
		// The same answer as the cart's buttons and the configurator's (ConfigboxBuyingOptions)
		$options = ConfigboxBuyingOptions::forCart($this->cart);
		$this->mayOrder = $options->mayOrder;
		$this->mayQuote = $options->mayQuote;
		$this->blockedMessage = $options->blockedMessage;
		$this->noTotalSentence = ($this->hasItems) ? ConfigboxBuyingOptions::getNoTotalSentence($this->cart) : '';
		$this->showPricesOnRequestNote = (!$this->mayOrder && ConfigboxConfiguratorApiHelper::showsPricesOnRequestNote());

		// The cart's "Request a quote" and, for a sales partner's person, its "Checkout": the page shows that way only. The
		// parameter changes what is shown, never what may be done.
		$this->way = ConfigboxStepAddresses::getRequestedWay();
		$this->quoteOnly = ($this->way === ConfigboxStepAddresses::WAY_QUOTE && $this->mayQuote);
		if ($this->quoteOnly) {
			$this->mayOrder = false;
		}
		elseif ($this->way === ConfigboxStepAddresses::WAY_CHECKOUT && $this->mayOrder) {
			$this->mayQuote = false;
		}

		KenedoPlatform::p()->setDocumentTitle($this->getPageTitle());
		ConfigboxStepAddresses::describePage($this->getPageTitle());

		// The buyer's own address book (used by the self checkout / self-quote paths).
		$addrModel = KenedoModel::getModel('ConfigboxModelAddress');
		$this->addresses = $addrModel->getUsableAddresses($this->authorPartyId);
		list($this->defaultBillingAddressId, $this->defaultShippingAddressId) = Commerce2FreezeService::defaultAddressIds($this->authorPartyId);

		// Back from "Add an address" (the customer area's Addresses tab): the new address is chosen for both -
		// if it is one of the buyer's usable ones
		$this->addedAddressId = 0;
		foreach ($this->addresses as $address) {
			if (KRequest::getInt('address_id') > 0 && (int) $address->id === KRequest::getInt('address_id')) {
				$this->addedAddressId = (int) $address->id;
				$this->defaultBillingAddressId = $this->addedAddressId;
				$this->defaultShippingAddressId = $this->addedAddressId;
				$name = $address->label ? $address->label : ($address->line1.', '.$address->city);
				$this->addedAddressNotice = sprintf(KText::_('COMMERCE2_EXIT_ADDRESS_ADDED', 'Address saved. %s is chosen for the invoice and the delivery.'), $name);
			}
		}

		// The figures, taxed for the addresses the selects start on - the quote or order made here is taxed
		// by its address, not by the session that priced the cart. Only where this customer sees prices: not
		// on request, not with a line whose prices are hidden (projectCart() leaves its totals out then) - a
		// group that may see prices but not check out still sees them.
		// "I'm buying as" (ConfigboxBuyerType, part 'buyertype' of the request's card): the figures follow it
		$buyerTypeView = KenedoView::getView('ConfigboxViewCommerce2Checkout');
		$buyerTypeView->prepareBuyerType((int) $this->authorPartyId);
		$this->buyer = $buyerTypeView->buyer;

		if ($this->hasItems) {
			$count = count($this->cart->positions);
			$this->countText = $count.' '.(($count === 1) ? KText::_('COMMERCE2_CHECKOUT_ITEM') : KText::_('COMMERCE2_CHECKOUT_ITEMS'));
			$projected = ConfigboxConfiguratorApiHelper::projectCart($this->cart);
			$summary = KenedoView::getView('ConfigboxViewCommerce2Checkout');
			$summary->cart = $this->cart;
			$summary->hasItems = true;
			$summary->showLineDetails = true;
			$summary->prepareBuyerType((int) $this->authorPartyId);
			// A quote request asks nothing about delivery (the store adds it when it prices the quote)
			$summary->deliveryForQuote = (bool) $this->quoteOnly;
			if (isset($projected['totals'])) {
				$summary->prepareSummaryVars($this->cartId, $this->authorPartyId, $this->defaultBillingAddressId, $this->defaultShippingAddressId);
				$this->summaryHtml = $summary->getViewOutput('summary');
				$this->totalText = cbprice($summary->figures->gross);
				$this->urlSummary = KLink::getRoute('index.php?option=com_configbox&controller=commerce2checkout&task=summary&line_details=1'.($this->quoteOnly ? '&delivery_for=quote' : '').'&cart_id='.(int) $this->cartId, false);
			}
			else {
				$this->linesHtml = $summary->getViewOutput('summarylines');
			}
		}

		// Action URLs (all tasks on the commerce2exit controller, carrying the cart id). Built BEFORE the
		// agent picker below, because the picker sub-view is handed $this->urlBindCustomer — building the URLs
		// afterwards would pass it an empty action and the bind form would post to the wrong place.
		$base = 'index.php?option=com_configbox&controller=commerce2exit&cart_id='.(int) $this->cartId.(($this->way !== '') ? '&for='.$this->way : '');
		// The buyer "Check out" path now leads into the streamlined multi-step checkout (which collects
		// addresses itself); the one-click checkoutOrder task stays for back-compat but is no longer linked.
		$this->urlCheckout      = KLink::getRoute(ConfigboxStepAddresses::getCheckoutLink($this->cartId), false);
		$this->urlCheckoutOrder = KLink::getRoute($base.'&task=checkoutOrder', false);
		$this->urlSelfQuote     = KLink::getRoute($base.'&task=selfQuote', false);
		$this->urlAgentQuote    = KLink::getRoute($base.'&task=agentQuote', false);
		$this->urlBindCustomer  = KLink::getRoute($base.'&task=bindCustomer', false);
		$this->urlAddAddress    = KLink::getRoute(ConfigboxCommerce2CustomerArea::getAddAddressLink((int) $this->cartId, $this->way), false);
		$this->urlBackToCart    = KLink::getRoute('index.php?option=com_configbox&view=cart', false);
		$this->urlContinueShopping = ConfigboxStorefrontCatalogHelper::getProductListUrl((int) CbSettings::getInstance()->get('continue_list_id'), false);

		$this->fieldIssues = ConfigboxGuestAccount::takeIssues();

		// A visitor who asks for a quote: their details, in the form of the request
		if ($this->isGuest) {
			$this->keptEntries = ConfigboxGuestAccount::takeEntries();
			$details = KenedoView::getView('ConfigboxViewCommerce2Guestdetails');
			$details->purpose = ConfigboxGuestAccount::PURPOSE_QUOTE;
			$details->isCard = false;
			$details->returnLink = ConfigboxStepAddresses::getExitLink($this->cartId, $this->way);
			$details->entries = $this->keptEntries;
			$details->prepareTemplateVars();
			// The company is asked with "I'm buying as" (part 'buyertype')
			$details->asksCompany = false;
			$this->guestDetailsHtml = $details->getViewOutput();
			$this->guestSignInFormsHtml = $details->getSignInFormsHtml();
		}

		// Agent extras: the customer picker + the currently-bound customer.
		if ($this->isAgent) {
			$this->customers = ConfigboxCommerce2Party::listCustomersForAgent($this->authorPartyId);
			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT `cbx_customer_party_id` FROM `#__cbx_carts` WHERE `id` = ".(int) $this->cartId);
			$boundId = (int) $db->loadResult();
			foreach ($this->customers as $customer) {
				if ((int) $customer->id === $boundId) {
					$this->boundCustomerPartyId = $boundId;
					$this->boundCustomerName = (string) $customer->display_name;
				}
			}

			// Render the customer-picker sub-view to an HTML string (the saveorder/customerform pattern).
			$picker = KenedoView::getView('ConfigboxViewCommerce2Customerpicker');
			$picker->agentPartyId = $this->authorPartyId;
			$picker->customers = $this->customers;
			$picker->boundCustomerPartyId = $this->boundCustomerPartyId;
			$picker->boundCustomerName = $this->boundCustomerName;
			$picker->cartId = $this->cartId;
			$picker->urlBindCustomer = $this->urlBindCustomer;
			$picker->prepareTemplateVars();
			$this->customerPickerHtml = $picker->getViewOutput();
		}

		$this->prepareExitChoices();
	}

	/**
	 * Who the cart can become a quote or order for (see $exitChoices). Rights and bindings are the tasks' as before:
	 * this only decides what the page shows first.
	 */
	protected function prepareExitChoices() {

		$this->exitChoices = array();

		if ($this->isAgent) {
			$this->exitChoices[] = 'customer';
		}
		if ($this->mayOrder || $this->mayQuote) {
			$this->exitChoices[] = 'self';
		}

		// Customer first for an agent - a customer already bound to the cart opens it too
		$this->exitChoice = in_array('customer', $this->exitChoices, true) ? 'customer' : 'self';
		$this->asksWhoFor = (count($this->exitChoices) > 1);
	}

}
