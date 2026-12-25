<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxViewCommerce2Checkout — the streamlined, single-page buyer checkout.
 *
 * Two-column layout: the left column holds the four sections - shipping, billing, payment, review - all open, inside
 * ONE form with one button (a single submit carries all state to commerce2checkout::placeOrder, which re-validates
 * everything); the right column is a sticky order-summary rail. The whole thing runs on the LIVE cart
 * (getCartDetails) and the party's saved cbx_address rows; nothing is frozen until the buyer places the order - and
 * with a method that pays online, nothing is an order until the payment went through (ConfigboxCommerce2Provisional).
 *
 * Back from a cancelled or failed payment (?payment=cancelled|failed) the page says so (part 'notice') and chooses
 * what the customer had chosen: the addresses and the method of the payment they left.
 *
 * Re-asserts the mode + logged-in gate in prepareTemplateVars(), matching the controller guard and the rest
 * of the storefront.
 *
 * @see ConfigboxControllerCommerce2Checkout
 */
class ConfigboxViewCommerce2Checkout extends KenedoView {

	public $component = 'com_configbox';
	public $controllerName = 'commerce2checkout';

	/** @var int */
	public $cartId;
	/** @var int the quote this checkout orders ("Accept and check out"), 0 for a cart's checkout */
	public $quoteId = 0;
	/** @var object|null the quote of a quote's checkout (ConfigboxModelQuote::getQuoteForParty()); its lines and prices are fixed */
	public $quote = null;
	/** @var string a quote's checkout: how long it can still be ordered (Commerce2QuoteService::daysLeftText()), '' for none */
	public $quoteDaysLeft = '';
	/** @var string a quote's checkout: the line under the heading naming the quote ("Quote Q-000123, prices as quoted") */
	public $quoteNote = '';
	/** @var bool the order's e-mails have their address already (the signed-in person's, ConfigboxCommerce2Party::getContactEmail()):
	 * the page says where they go ($contactEmail, $orderMailsForCustomer) instead of asking for one. False for an account
	 * without an e-mail address: then the field asks for it and placing the order keeps it on the person (commerce2checkout::takeContactEmail()). */
	public $contactEmailKnown = false;
	/** @var bool nobody is signed in: the page asks for the visitor's details (ConfigboxGuestAccount) */
	public $isGuest = false;
	/** @var string a visitor's "Your details" (views/commerce2guestdetails), '' for somebody signed in */
	public $guestDetailsHtml = '';
	/** @var string the forms of the sign-in in "Your details", printed after the page's form (views/commerce2guestdetails part 'signinforms') */
	public $guestSignInFormsHtml = '';
	/** @var string Who is signed in, for "Signed in as" (part 'signedin'), '' for a visitor */
	public $signedInName = '';
	/** @var string Their account's e-mail address, '' where it has none */
	public $signedInEmail = '';
	/** @var string Where "Sign out" leads (ConfigboxUserHelper::getSignOutTarget()) */
	public $urlAfterSignOut = '';
	/** @var string[] what a visitor typed before the page sent them back, field => value */
	public $keptEntries = array();
	/** @var string a sales partner ordering for its customer (a customer's quote): the customer's name - the order's e-mails go to the
	 * partner, not to them (the person who places an order hears of it, Commerce2OrderMail). '' otherwise */
	public $orderMailsForCustomer = '';
	/** @var string the link above the heading: back to the cart, or back to the quote */
	public $backLabel = '';
	/** @var object live cart details (ConfigboxModelCart::getCartDetails) */
	public $cart;
	/** @var bool whether the cart has any positions */
	public $hasItems = false;
	/** @var int the current user's party (author == customer for a self checkout) */
	public $partyId;
	/** @var object[] the buyer's addresses to choose from: their own, then their company's (is_company_address; ConfigboxModelAddress::getUsableAddresses()) */
	public $addresses = array();
	/** @var string shipping | billing: whose saved addresses the part 'savedaddresses' shows */
	public $addressGroup = '';
	/** @var object[] the saved addresses the part 'addressmissing' looks through for required fields of the store's without a value */
	public $addressesToComplete = array();
	/** @var array[] published countries for the add-address country <select> */
	public $countryList = array();

	/**
	 * @var string The country a new address starts with (ISO 2): the store's own, where the checkout offers it ('' for
	 * none) - as the phone field starts with its calling code. With geolocation on, the visitor's (applyVisitorPlace()).
	 * A shopper's own entries kept from before replace it.
	 */
	public $newAddressCountryCode = '';
	/** @var string The state a new address starts with (ISO 3166-2, US-CA), known by geolocation only */
	public $newAddressSubdivisionCode = '';
	/** @var array[] the states a new address can name, per country (ConfigboxCountryHelper::getSubdivisionLists()) */
	public $subdivisions = array();
	/** @var array[] the counties a new address can name, per state (ConfigboxAddressPlace::getCountyLists()); empty: no county field */
	public $counties = array();
	/** @var bool whether a new address in a state with counties must name one (Customer fields) */
	public $countyRequired = false;
	/** @var int the address id preselected for shipping/billing (first saved address, or 0) */
	public $defaultAddressId = 0;
	/** @var int the saved delivery address chosen when the page opens: the one of the payment just left, else $defaultAddressId */
	public $selectedShippingId = 0;
	/** @var int the saved billing address chosen when the page opens */
	public $selectedBillingId = 0;
	/** @var bool whether "Same as shipping" is ticked when the page opens */
	public $sameAsShipping = true;
	/** @var int the payment method chosen when the page opens: the one of the payment just left, else the first */
	public $selectedProviderId = 0;
	/** @var bool whether this person orders on account (ConfigboxBuyingOptions::ordersOnAccount()): no payment method, the order is invoiced */
	public $ordersOnAccount = false;
	/** @var string what the payment section says to somebody who orders on account */
	public $onAccountNote = '';
	/** @var string the review's Payment line for an order on account */
	public $onAccountLabel = '';
	/** @var string the review's payment row while no method is chosen ("Choose in step 3") */
	public $reviewPaymentNone = '';
	/** @var string the review's delivery row while no address is entered ("Enter in step 1") */
	public $reviewAddressNoneShipping = '';
	/** @var string the review's billing row while no separate billing address is entered ("Enter in step 2") */
	public $reviewAddressNoneBilling = '';
	/** @var bool the review's trust line is hidden until a payment method is chosen */
	public $trustNoteHidden = false;
	/** @var string cancelled | failed: why the customer is back from a payment (part 'notice'); '' for none */
	public $paymentNotice = '';
	/** @var string the section a part renders: shipping, billing, payment, review (part 'sectionhead' reads it) */
	public $sectionKey = '';
	/** @var int the section's number in its heading */
	public $sectionNumber = 0;
	/** @var string the section's title */
	public $sectionTitle = '';
	/** @var string ship | bill: the field prefix of the new address the part 'newaddress' renders (with $addressGroup) */
	public $newAddressPrefix = '';
	/** @var string the contact email prefill: the person's own (ConfigboxCommerce2Party::getContactEmail()), else the preselected address's */
	public $contactEmail = '';
	/** @var object[] the enabled payment providers (published + installed + configured) */
	public $paymentProviders = array();
	/** @var string the review step's reassurance for the method chosen first ("billed by invoice" only for invoice) */
	public $trustNote = '';
	/** @var string the reassurance when invoice is chosen */
	public $trustNoteInvoice = '';
	/** @var string the reassurance for any other method */
	public $trustNoteOther = '';
	/** @var string the reassurance for a method that pays online: the order is placed once the payment went through */
	public $trustNoteOnline = '';
	/** @var string the button for a method that does not pay online */
	public $placeOrderLabel = '';
	/** @var string the button for a method that pays online, %s for the total ("Pay %s") */
	public $payLabelPattern = '';
	/** @var string the busy button after Place order */
	public $placingLabel = '';
	/** @var string the busy button after Pay */
	public $payingLabel = '';
	/** @var string the button's words when the page opens (for the method chosen then) */
	public $submitLabel = '';
	/** @var string its busy words */
	public $submitBusyLabel = '';
	/** @var array[] the summary's tax per rate: list of {rate: float, amount: float}, by rate ascending */
	public $taxesByRate = array();
	/**
	 * @var object|null The summary's figures as the order will freeze them for the chosen addresses
	 * (Commerce2FreezeService::figuresForTreatment()): lines keyed like the cart's positions, net, tax, gross
	 */
	public $figures;
	/** @var object|null How the order would be taxed for the chosen addresses (ConfigboxTaxTreatment) */
	public $taxTreatment;

	/** @var object|null What VIES said about the customer's VAT ID (ConfigboxVatIdValidation::describe()) - the cart's part
	 *                   summary_vatid, rendered in the summary with renderPartOf('cart', 'summary_vatid') */
	public $summaryVatIdCheck = null;
	/** @var array|null which address the summary's tax is for, in words (Commerce2FreezeService::previewBasis()) */
	public $taxBasis;
	/** @var int the delivery address the summary is priced for (0: none chosen) */
	public $summaryShippingAddressId = 0;
	/** @var string where the page asks for the summary again when an address changes (XHR) */
	public $urlSummary;
	/** @var bool whether the summary's lines carry their picture and main selections (the cart-exit screen's do) */
	public $showLineDetails = false;
	/** @var bool whether item prices in the summary show net (B2B) or gross - ConfigboxPrices::showNetPrices() */
	public $showNetPrices = false;

	/** @var bool the review asks the customer to tick the box for the store's texts (ConfigboxLegalAcceptance::isRequired()) */
	public $legalAcceptanceRequired = false;
	/** @var string[] the store's legal pages: terms, privacy, withdrawal, withdrawalform, deliveryinfo, imprint => URL (ConfigboxLegalAcceptance::getPageUrls()) */
	public $legalUrls = array();
	/** @var string[] the titles of the products made to the customer's specification (ConfigboxWithdrawal): part 'madetospec' */
	public $madeToSpecTitles = array();
	/** @var bool Whether the buyer counts as a consumer for the addresses chosen (prepareConsumer(), ConfigboxWithdrawal::isConsumerOrder()):
	 *            the withdrawal policy's link and the made-to-spec notice are for consumers only ([data-cb-consumer-only]) */
	public $isConsumer = true;
	/**
	 * @var object|null "I'm buying as" (ConfigboxBuyerType::resolve()): type (private | company | '' not chosen yet),
	 *                  source, fixed (no choice: a company account, a sales partner, PunchOut, a store selling to one
	 *                  side only), companyName, vatId. Set by prepareBuyerType(); part 'buyertype' shows it.
	 */
	public $buyer = null;
	/** @var bool the choice is asked (part 'buyertype'): not fixed, and not a quote's checkout (no switch at acceptance) */
	public $buyerTypeAsked = true;
	/** @var bool a signed-in customer who has chosen before: their choice shows as one line with "Change" */
	public $buyerTypeKnown = false;
	/** @var string a quote's checkout: "Quote for a company" / "Quote for a private person" (no switch), '' for none */
	public $buyerTypeQuoteLine = '';
	/** @var string the line for a fixed buyer type ("You buy for Musterbau GmbH (company account)"), '' for none */
	public $buyerTypeFixedLine = '';
	/** @var object|null what the EU's VIES service said about the VAT ID given with "a company" (ConfigboxVatIdValidation::describe()) */
	public $buyerVatCheck = null;
	/** @var string the summary's reserved line under the total: why the display changed ("Prices now include VAT,
	 *               because you buy as a private person."), '' leaves it empty - its place is kept (part 'pricenote') */
	public $priceNote = '';
	/** @var string "Prices include VAT." / "Prices without VAT." under the total (part 'pricenote') */
	public $pricesBasisText = '';

	/** @var bool the summary's lines name the main selections (the checkout's pre-contract information) */
	public $showSelections = true;
	/** @var string included | extra: what the summary says about delivery costs (setting checkout_delivery_costs) */
	public $deliveryCostsMode = 'included';
	/** @var string the summary's delivery line (part 'delivery') */
	public $deliveryCostsText = '';
	/** @var string where the delivery line links to (the delivery information), '' for no link */
	public $urlDeliveryInfo = '';
	/**
	 * @var array[] the store's texts the checkout links to (part 'legallinks' in the summary, part 'legal' in the box's
	 *              wording, part 'legaldialogs'), key (terms, privacy, withdrawal) => array('title', 'url', 'html' - the
	 *              text for the dialog, '' where the link opens the page instead (a privacy policy at an address of the
	 *              store's own) -, 'date' - "Version of …", '' before the text has a version -, 'consumerOnly')
	 */
	public $legalLinks = array();
	/** @var array the line the part 'legaldialogs' renders now: one of $legalLinks plus its 'key' */
	public $legalDialog = array();
	/** @var object the line the part 'reviewline' renders now: one of $this->cart->positions */
	public $reviewPosition = null;
	/** @var string the review line's key in $this->cart->positions (and $this->figures->lines) */
	public $reviewPositionKey = '';

	// Action URLs
	public $urlPlaceOrder;
	/** @var string "Back to cart" above the heading */
	public $urlBackToCart;
	/** @var string the product list an empty cart leads to, as on the empty cart page (setting 'continue_list_id') */
	public $urlContinueShopping;

	/**
	 * @return NULL
	 */
	function getDefaultModel() {
		return NULL;
	}

	function getPageTitle() {
		return KText::_('COMMERCE2_CHECKOUT_TITLE');
	}

	function getStyleSheetUrls() {
		$urls = parent::getStyleSheetUrls();
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/kenedo/external/tom-select-2.6.2/css/tom-select.bootstrap5.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/storefront.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/commerce2-checkout.css';
		$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/buyertype.css';
		// A visitor can open the sign-in on the page
		if (KenedoPlatform::p()->isLoggedIn() == false) {
			$urls[] = KenedoPlatform::p()->getUrlAssets().'/css/login.css';
		}
		return $urls;
	}

	function getTrackingData() {
		if (!$this->hasItems || empty($this->cart->positions)) {
			return array();
		}
		if ($this->quoteId) {
			// A quote's lines carry its own prices
			$withPrices = !ConfigboxTracking::isPartner();
			$params = array('currency' => (string) $this->quote->currency, 'items' => array());
			foreach ($this->cart->positions as $key => $position) {
				$price = $withPrices ? $this->figures->lines[$key]->net / max(1, $position->quantity) : null;
				$params['items'][] = ConfigboxTrackingIdentifiers::getItem($position->prod_id, $position->quantity, $price);
			}
			$params['items'] = array_values(array_filter($params['items']));
			if ($withPrices) {
				$params['value'] = round((float) $this->figures->net, 2);
			}
		}
		else {
			$params = ConfigboxTracking::getCartParams($this->cart);
		}
		$once = $this->quoteId ? 'quote-'.$this->quoteId : 'cart-'.(int) $this->cartId;
		return array(
			// Reloading the page starts no second checkout
			'events'   => array(array('name' => 'begin_checkout', 'params' => $params, 'once' => 'begin_checkout-'.$once)),
			'checkout' => $params,
		);
	}

	function getJsInitCallsOnce() {
		$calls = parent::getJsInitCallsOnce();
		$calls[] = 'configbox/commerce2checkout::initCheckoutPage';
		// "Sign out" of "Signed in as" (part 'signedin')
		$calls[] = 'configbox/signout::initSignOut';
		// The review's folded configurations; the legal links' dialogs
		$calls[] = 'configbox/disclosure::initOnce';
		$calls[] = 'configbox/legalpages::initDialogLinks';
		return $calls;
	}

	/** Append the styling/test hook class to the wrapper (see the note in ConfigboxViewCommerce2Exit). */
	function getViewCssClasses() {
		$classes = parent::getViewCssClasses();
		$classes[] = 'commerce2-checkout-view';
		return $classes;
	}

	/**
	 * The summary's figures for a cart and the addresses chosen: the VAT treatment the order would get
	 * (Commerce2FreezeService::treatmentForSnapshots() - the decision the freeze takes) and each line's tax
	 * under it, so the summary shows what the order will record. Used by the page and by the XHR that
	 * renders the summary again when the buyer picks another address or types a new one (layout 'summary').
	 *
	 * @param int $cartId
	 * @param int $partyId
	 * @param int|array $billing  a saved address id (0: none), or a new address's fields as typed
	 *                            (ConfigboxControllerCommerce2Checkout::getAddressChoice())
	 * @param int|array $shipping the same for delivery
	 */
	/**
	 * What the review (section 4) says for a saved address: its title and a short address on one line -
	 * "Billing · Lagergasse 57, 8020 Graz", the country only where it is not the store's.
	 *
	 * @param object $address A cbx_address row (label, recipient_name, line1, postal_code, city, country_code)
	 * @return string
	 */
	public function getAddressReviewText($address) {

		$title = trim((string) ($address->label ?: ($address->recipient_name ?: $address->line1)));
		$parts = array_filter(array(trim((string) $address->line1), trim($address->postal_code.' '.$address->city)));

		$code = strtoupper((string) $address->country_code);
		if ($code !== '' && $code !== ConfigboxPhoneHelper::getStoreCountryCode()) {
			$parts[] = ConfigboxCountryHelper::getLocalizedName($code, (string) Locale::getDisplayRegion('-'.$code, 'en'));
		}

		$short = implode(', ', $parts);
		if ($short === '' || $short === $title) {
			return $title;
		}
		return ($title !== '' && $title !== trim((string) $address->line1)) ? $title.' · '.$short : $short;
	}

	/**
	 * A tax line of the summary: "VAT 19%" under a net total, "incl. 19 % VAT" when the prices include it.
	 *
	 * @param array $tax One of $this->taxesByRate: rate, amount, name
	 * @return string
	 */
	public function getTaxLineLabel($tax) {
		return Commerce2QuoteService::taxLineLabel($tax, $this->showNetPrices);
	}

	/**
	 * The review's line prices as the summary has them now - net or with VAT, as "I'm buying as" makes them
	 * (commerce2checkout::summary() sends them, the page's script puts them into [data-cb-line-key]).
	 *
	 * @return string[] Formatted price per line key
	 */
	public function getLinePrices() {
		$prices = array();
		if (!$this->figures || empty($this->figures->lines)) {
			return $prices;
		}
		foreach ($this->figures->lines as $key => $f) {
			$prices[(string) $key] = $this->formatPrice($this->showNetPrices ? $f->net : $f->gross);
		}
		return $prices;
	}

	/**
	 * A price as the summary shows it: in a quote's checkout in the quote's own currency (cbdocprice()), else in the
	 * currency the buyer sees (cbprice()).
	 *
	 * @param float $amount
	 * @return string
	 */
	public function formatPrice($amount) {
		return $this->quote ? cbdocprice($amount, $this->quote) : cbprice($amount);
	}

	/**
	 * The summary's figures in a quote's checkout: the quote's own, frozen - lines, discount, net, tax per rate and
	 * total, whatever address is chosen (an address that would tax it differently is refused when ordering). The
	 * lines stand in $this->cart->positions as the part 'summarylines' reads them (quantity, productTitle).
	 *
	 * @param object $quote A cbx_quote row
	 */
	/**
	 * @param int $productId
	 * @return int The product's dispatch time in days, 0 for none
	 */
	protected static function getProductDispatchTime($productId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `dispatch_time` FROM `#__configbox_products` WHERE `id` = :id", array('id' => (int) $productId));
		return (int) $db->loadResult();
	}

	public function prepareQuoteSummaryVars($quote, $billing = 0, $shipping = 0) {

		$this->quote = $quote;
		$this->quoteId = (int) $quote->id;
		$this->showNetPrices = ConfigboxPrices::showNetPrices();
		$this->taxTreatment = null;
		$this->taxBasis = null;

		// A quote that names no address: its tax follows the address chosen. The figures are the quote's taxed for that
		// address - worked out on the quote itself inside a transaction that is rolled back, so they are exactly what the
		// order will carry, and the quote stays as it is.
		if (($billing || $shipping) && Commerce2QuoteService::namesAddress($quote) == false) {
			$treatment = Commerce2QuoteService::treatmentForAddresses($quote, $billing, $shipping);
			if (Commerce2FreezeService::needsRetax('quote', $this->quoteId, $treatment)) {
				$db = KenedoPlatform::getDb();
				$db->startTransaction();
				try {
					Commerce2QuoteService::retaxForAddress('quote', $this->quoteId, $treatment);
					$db->setPreparedQuery("SELECT * FROM `#__cbx_quote` WHERE `id` = :id", array('id' => $this->quoteId));
					$retaxed = $db->loadObject();
					$this->setQuoteFigures($retaxed ?: $quote);
				}
				finally {
					$db->rollbackTransaction();
				}
				$this->taxTreatment = $treatment;
				$this->taxBasis = array('text' => KText::_('COMMERCE2_QUOTE_CHECKOUT_TAX_FOR_ADDRESS', 'Tax for the chosen address'));
				return;
			}
		}

		$this->setQuoteFigures($quote);
	}

	/**
	 * The summary's lines and figures from a quote's rows as they are now.
	 *
	 * @param object $quote
	 */
	protected function setQuoteFigures($quote) {

		$positions = array();
		$lines = array();
		$linesGross = 0.0;
		foreach (KenedoModel::getModel('ConfigboxModelQuote')->getQuoteLines($this->quoteId) as $line) {
			$snap = json_decode((string) $line->product_snapshot, true);
			$positions[] = (object) array(
				'quantity'     => (int) $line->quantity,
				'productTitle' => (is_array($snap) && !empty($snap['title'])) ? $snap['title'] : ('#'.$line->id),
				'selections'   => array(),
				'prod_id'      => (int) $line->product_id,
				'productData'  => (object) array('dispatch_time' => self::getProductDispatchTime((int) $line->product_id)),
			);
			$net = (float) $line->line_total_net;
			$gross = $net + (float) $line->tax_amount;
			$linesGross += $gross;
			$lines[] = (object) array('net' => $net, 'gross' => $gross);
		}

		$this->cart = (object) array('positions' => $positions);
		$this->hasItems = (count($positions) > 0);

		$discount = (float) $quote->total_discount;
		$this->figures = (object) array(
			'lines'         => $lines,
			'subtotal'      => (float) $quote->total_net + $discount,
			'discount'      => $discount,
			'discountGross' => max(0.0, $linesGross - (float) $quote->total_gross),
			'net'           => (float) $quote->total_net,
			'tax'           => (float) $quote->total_tax,
			'gross'         => (float) $quote->total_gross,
			'taxesByRate'   => array(),
		);
		foreach (Commerce2QuoteService::getTaxesByRate('quote', $this->quoteId) as $tax) {
			$this->figures->taxesByRate[] = array('rate' => (float) $tax['rate'], 'amount' => (float) $tax['amount'], 'name' => isset($tax['kind']) ? (string) $tax['name'] : '');
		}
		$this->taxesByRate = $this->figures->taxesByRate;
	}

	/**
	 * What the summary and the review say about delivery and the legal texts (ConfigboxLegalAcceptance,
	 * ConfigboxWithdrawal): the delivery line, the pages of the texts, and the products made to the customer's
	 * specification. For the page and for the summary's XHR alike.
	 */
	public function prepareLegalVars() {

		$this->legalAcceptanceRequired = ConfigboxLegalAcceptance::isRequired();
		$this->legalUrls = ConfigboxLegalAcceptance::getPageUrls();

		$this->deliveryCostsMode = ((string) CbSettings::getInstance()->get('checkout_delivery_costs') === 'extra') ? 'extra' : 'included';
		$this->urlDeliveryInfo = isset($this->legalUrls['deliveryinfo']) ? $this->legalUrls['deliveryinfo'] : '';
		$this->deliveryCostsText = ($this->deliveryCostsMode === 'extra')
			? KText::_('CHECKOUT_DELIVERY_EXTRA', 'plus shipping')
			: KText::_('CHECKOUT_DELIVERY_INCLUDED', 'Included');

		// The links of the summary and the box: the text in a dialog where CBX holds it, the page otherwise
		$texts = ConfigboxLegalAcceptance::getTexts();
		$titles = array(
			'terms'      => KText::_('LEGAL_LINK_TERMS', 'Terms and conditions'),
			'privacy'    => KText::_('LEGAL_LINK_PRIVACY', 'Privacy policy'),
			'withdrawal' => KText::_('LABEL_SHOPDATA_WITHDRAWALPOLICY', 'Withdrawal policy'),
			// Optional: only once the store wrote it (getPageUrls() has no page for an empty text)
			'imprint'    => KText::_('LEGAL_LINK_IMPRINT', 'Imprint'),
		);
		$this->legalLinks = array();
		foreach ($titles as $key => $title) {
			if (empty($this->legalUrls[$key])) {
				continue;
			}
			$external = ($key === 'privacy' && ConfigboxPrivacyLinks::isExternal());
			$this->legalLinks[$key] = array(
				'title'        => $title,
				'url'          => $this->legalUrls[$key],
				'html'         => (!$external && isset($texts[$key])) ? (string) $texts[$key] : '',
				'date'         => $external ? '' : ConfigboxLegalTextVersions::getCurrentVersionDate($key),
				'consumerOnly' => ($key === 'withdrawal'),
			);
		}

		$this->madeToSpecTitles = array();
		$positions = ($this->hasItems && !empty($this->cart->positions)) ? $this->cart->positions : array();
		foreach ($positions as $position) {
			$productId = isset($position->prod_id) ? (int) $position->prod_id : 0;
			if ($productId && ConfigboxWithdrawal::isProductMadeToSpec($productId)) {
				$this->madeToSpecTitles[$productId] = (string) $position->productTitle;
			}
		}
	}

	/**
	 * Whether the buyer counts as a consumer for the billing address chosen - the same test the order gets
	 * (ConfigboxWithdrawal::isConsumerOrder(), with its event): a company name or a VAT ID in the billing address, an
	 * intra-EU exemption, an approved company or sales partner make it a business. Call after the summary's figures (it
	 * reads their tax treatment).
	 *
	 * @param int|array $billing A saved address id (0: none) or a new address's fields as typed
	 * @param int       $partyId The buyer
	 */
	public function prepareConsumer($billing, $partyId) {

		if (is_array($billing)) {
			$snapshot = json_encode($billing, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
		}
		else {
			$snapshot = $billing ? Commerce2FreezeService::addressSnapshot((int) $billing) : null;
		}

		$treatment = !empty($this->taxTreatment->kind) ? (string) $this->taxTreatment->kind : (($this->quote && !empty($this->quote->tax_treatment)) ? (string) $this->quote->tax_treatment : '');
		$customerPartyId = ($this->quote && !empty($this->quote->customer_party_id)) ? (int) $this->quote->customer_party_id : (int) $partyId;

		// What the buyer says ("I'm buying as") decides; without an answer yet, the addresses (the old guess)
		if ($this->buyer && $this->buyer->type !== '') {
			$snapshot = ConfigboxBuyerType::applyToSnapshot($snapshot, $this->buyer, true);
		}

		$this->isConsumer = ConfigboxWithdrawal::isConsumerOrder((object) array(
			'id'                       => 0,
			'buyer_type'               => $this->buyer ? $this->buyer->type : '',
			'source'                   => 'storefront',
			'tax_treatment'            => $treatment,
			'billing_address_snapshot' => (string) $snapshot,
			'customer_party_id'        => $customerPartyId,
			'author_party_id'          => (int) $partyId,
		));
	}

	/**
	 * @return int[] The products of the cart (or quote) made to the customer's specification
	 */
	public function getMadeToSpecProductIds() {
		return array_keys($this->madeToSpecTitles);
	}

	/**
	 * A line's delivery time ("Ships in 5 days"), from the product's dispatch time.
	 *
	 * @param object $position One of the cart's positions
	 * @return string '' for a product without one
	 */
	public function getDispatchText($position) {
		$days = (isset($position->productData) && isset($position->productData->dispatch_time)) ? (int) $position->productData->dispatch_time : 0;
		return ($days > 0) ? sprintf(KText::_('PRICEBAR_DISPATCH_DAYS', 'Ships in %s days'), $days) : '';
	}

	/**
	 * "I'm buying as" (ConfigboxBuyerType): what the page starts with and asks. The prices shown in this request follow
	 * it (ConfigboxBuyerType::setCurrent(): a private person sees gross prices also in a net-price customer group).
	 *
	 * @param int        $partyId 0 for a visitor
	 * @param array|null $posted  ConfigboxBuyerType::getPosted() - the live choice (summary XHR, kept entries)
	 */
	public function prepareBuyerType($partyId, $posted = null) {

		// A quote's checkout: the quote's buyer type, no switch at acceptance
		if ($this->quote) {
			$this->buyer = ConfigboxBuyerType::forQuote($this->quote);
			$this->buyerTypeAsked = false;
			$this->buyerTypeQuoteLine = ConfigboxBuyerType::getQuoteLine($this->quote);
			ConfigboxBuyerType::setCurrent($this->buyer->type);
			$this->prepareBuyerNotes();
			return;
		}

		$this->buyer = ConfigboxBuyerType::resolve((int) $partyId, $posted, 'checkout');
		$this->buyerTypeAsked = !$this->buyer->fixed;
		$this->buyerTypeKnown = !$this->buyer->fixed && $this->buyer->stored->type !== '' && $posted === null;
		// A company account's member: "You buy for Musterbau GmbH (company account)"
		$this->buyerTypeFixedLine = in_array($this->buyer->source, array('company_account', 'partner'), true) ? ConfigboxBuyerType::getFixedLine($this->buyer) : '';

		ConfigboxBuyerType::setCurrent($this->buyer->type);
		$this->prepareBuyerNotes();
	}

	/**
	 * The block "I'm buying as" (ConfigboxViewCommerce2Buyertype) for the part 'buyertype'.
	 *
	 * @param string $part default: the whole block; vatnotice: the VAT ID's notice alone (the summary's answer)
	 * @return string HTML
	 */
	public function getBuyerTypeHtml($part = 'default') {
		if (!$this->buyer || ($this->quote && $part === 'default')) {
			return '';
		}
		$view = KenedoView::getView('ConfigboxViewCommerce2Buyertype');
		$view->buyer = $this->buyer;
		$view->context = 'checkout';
		$view->idPrefix = 'buyer';
		$view->showKnown = $this->buyerTypeKnown;
		$view->startOpen = false;
		$view->fixedLine = $this->buyerTypeFixedLine;
		$view->vatCheck = $this->buyerVatCheck;
		$view->vatExempt = ($this->taxTreatment && !empty($this->taxTreatment->exempt));
		$view->prepareTemplateVars();
		return $view->getViewOutput($part);
	}

	/**
	 * The VIES answer for the VAT ID given with "a company", and the summary's reserved line.
	 */
	protected function prepareBuyerNotes() {

		$this->buyerVatCheck = null;
		if ($this->buyer && $this->buyer->type === ConfigboxBuyerType::TYPE_COMPANY && !$this->buyer->fixed && $this->buyer->vatId !== '') {
			try {
				$this->buyerVatCheck = ConfigboxVatIdValidation::describe(ConfigboxVatIdValidation::check($this->buyer->vatId, 'checkout'));
			}
			catch (Exception $e) {
				KLog::log('The VAT ID check at the checkout failed: '.$e->getMessage(), 'error');
			}
		}

		$type = $this->buyer ? $this->buyer->type : '';
		$groupNet = ConfigboxPrices::groupShowsNet(ConfigboxPermissionHelper::canGetB2BMode());
		$showNet = ConfigboxPrices::groupShowsNet(ConfigboxPermissionHelper::canGetB2BMode(), $type);

		$this->pricesBasisText = $showNet
			? KText::_('BUYER_TYPE_PRICES_NET', 'Prices without VAT.')
			: KText::_('BUYER_TYPE_PRICES_GROSS', 'Prices include VAT.');
		$this->priceNote = ($groupNet && !$showNet)
			? KText::_('BUYER_TYPE_PRICE_NOTE_PRIVATE', 'Prices now include VAT, because you buy as a private person.')
			: '';
	}

	public function prepareSummaryVars($cartId, $partyId, $billing, $shipping) {
		$this->cartId = (int) $cartId;
		if (empty($this->cart)) {
			$this->cart = KenedoModel::getModel('ConfigboxModelCart')->getCartDetails($this->cartId);
			$this->hasItems = (!empty($this->cart) && !empty($this->cart->positions));
		}
		$this->showNetPrices = ConfigboxPrices::showNetPrices();
		$this->summaryShippingAddressId = is_array($shipping) ? 0 : (int) $shipping;
		$positions = $this->hasItems ? $this->cart->positions : array();

		// A saved address as the freeze will snapshot it; a typed one as it stands (not saved before the order)
		$snapshot = function($address) {
			if (is_array($address)) {
				return json_encode($address, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
			}
			return $address ? Commerce2FreezeService::addressSnapshot((int) $address) : null;
		};
		$this->taxTreatment = $this->hasItems ? Commerce2FreezeService::treatmentForSnapshots($this->cart, $snapshot($billing), $snapshot($shipping), $partyId, $this->buyer) : null;
		$this->summaryVatIdCheck = ($this->taxTreatment && !empty($this->taxTreatment->vatIdCheck)) ? $this->taxTreatment->vatIdCheck : null;

		// In the currency the buyer sees (cbprice() prints its symbol; the figures are frozen in the base currency).
		$this->figures = Commerce2FreezeService::figuresIn(Commerce2FreezeService::figuresForTreatment($positions, $this->taxTreatment), (float) ConfigboxCurrencyHelper::getCurrency()->multiplicator);
		$this->taxesByRate = $this->figures->taxesByRate;
		$deliverTo = $shipping ?: $billing;
		$this->taxBasis = $this->taxTreatment ? Commerce2FreezeService::previewBasis((object) array(
			'shippingAddressId' => is_array($deliverTo) ? 0 : (int) $deliverTo,
			'unsavedAddress'    => is_array($deliverTo) ? $deliverTo : null,
			'assumed'           => false,
			'treatment'         => $this->taxTreatment,
		)) : null;
	}

	/**
	 * What the customer pays, for the line under the order button: "You pay € 1,616.00 incl. VAT" ("You pay € 2,380.00"
	 * without tax). The summary carries it as data-you-pay, so the line follows a summary priced for another address.
	 *
	 * @return string
	 */
	public function getYouPayText() {
		if (!$this->figures) {
			return '';
		}
		$amount = $this->formatPrice($this->figures->gross);
		return ((float) $this->figures->tax > 0.0)
			? sprintf(KText::_('CHECKOUT_YOU_PAY_INCL_VAT', 'You pay %s incl. VAT'), $amount)
			: sprintf(KText::_('CHECKOUT_YOU_PAY', 'You pay %s'), $amount);
	}

	/**
	 * A line's picture: the configured product's, as the cart shows it.
	 *
	 * @param object $position One of the cart's positions
	 * @return string HTML, '' for a product without a picture
	 */
	public function getPictureHtml($position) {
		// A quote's checkout lists the quote's lines: their ids are no cart positions, there is no configuration to draw
		if (!empty($this->quote) || empty($position->id)) {
			return '';
		}
		try {
			$html = trim(ConfigboxProductImageHelper::getProductImageHtml($position));
		}
		catch (Exception $e) {
			return '';
		}
		return (strpos($html, 'src=""') === false) ? $html : '';
	}

	/**
	 * A line's main selections in one line of text ("2 x 1 m · Oak · Grey"): the store's number of them
	 * (Settings, "Quote and order pages"), then "and 3 more selections".
	 *
	 * @param object $position One of the cart's positions
	 * @return string Plain text, '' for a line without selections
	 */
	public function getSelectionsText($position) {

		$values = array();

		foreach ((array) $position->selections as $selection) {
			// outputValue is HTML already: back to text
			$value = trim(html_entity_decode(strip_tags((string) $selection->outputValue), ENT_QUOTES, 'UTF-8'));
			if ($selection->showInOverviews && $value !== '') {
				$values[] = $value;
			}
		}

		$split = ConfigboxSelectionList::split($values);
		// No break before the dot: it ends a line, it never starts one
		$text = implode("\u{00A0}· ", $split['shown']);

		if (count($split['more']) > 0) {
			$text .= ' '.ConfigboxSelectionList::getMoreText(count($split['more']));
		}

		return $text;
	}

	/**
	 * A line's selections for the review's folded list "Your configuration": every question shown in overviews with
	 * its answer.
	 *
	 * @param object $position One of the cart's positions
	 * @return array[] each array('label' => the question, 'value' => the answer), plain text
	 */
	public function getSelectionRows($position) {

		$rows = array();

		foreach ((array) $position->selections as $selection) {
			$value = trim(html_entity_decode(strip_tags((string) $selection->outputValue), ENT_QUOTES, 'UTF-8'));
			if ($selection->showInOverviews && $value !== '') {
				$rows[] = array('label' => (string) $selection->questionTitle, 'value' => $value);
			}
		}

		return $rows;
	}

	/**
	 * @param object $position One of the cart's positions
	 * @return bool Whether the line's product is made to the customer's specification (part 'reviewline' marks it)
	 */
	public function isMadeToSpec($position) {
		return isset($position->prod_id) && isset($this->madeToSpecTitles[(int) $position->prod_id]);
	}

	/**
	 * The made-to-spec notice's sentence (part 'madetospec'), naming the products.
	 *
	 * @return string Plain text
	 */
	public function getMadeToSpecText() {
		$titles = array_values($this->madeToSpecTitles);
		if (count($titles) === 1) {
			return sprintf(KText::_('MADE_TO_SPEC_NOTICE_ONE', '%s is made to your selections. Once you order it, it can\'t be returned under the right of withdrawal.'), $titles[0]);
		}
		return sprintf(KText::_('MADE_TO_SPEC_NOTICE_MANY', 'These products are made to your selections: %s. Once you order them, they can\'t be returned under the right of withdrawal.'), implode(', ', $titles));
	}

	function prepareTemplateVars() {

		// Re-assert the gate: this view is never shown when the subsystem is off, nor to a visitor where the store wants the sign-in first or for a quote.
		if (ConfigboxCommerce2Settings::isEnabled() == false) {
			throw new Exception('The Commerce 2 subsystem is not active.');
		}
		$this->isGuest = (KenedoPlatform::p()->isLoggedIn() == false);
		if ($this->isGuest && (KRequest::getInt('quote_id') || ConfigboxGuestAccount::isAllowed(ConfigboxGuestAccount::PURPOSE_ORDER) == false)) {
			throw new Exception(KText::_('COMMERCE2_STORE_NOT_LOGGED_IN'));
		}

		$this->partyId = $this->isGuest ? 0 : (int) ConfigboxCommerce2Party::resolveOrCreateCurrentParty();

		// A quote's checkout (the controller's guardQuote() let it through): the quote's lines and prices
		$this->quoteId = KRequest::getInt('quote_id');
		if ($this->quoteId) {
			$quote = KenedoModel::getModel('ConfigboxModelQuote')->getQuoteForParty($this->quoteId, $this->partyId);
			if (!$quote) {
				throw new Exception(KText::_('COMMERCE2_STORE_QUOTE_NOT_YOURS'));
			}
			$this->quote = $quote;
			$this->prepareBuyerType($this->partyId);
			$this->prepareQuoteSummaryVars($quote);
			$this->cartId = 0;
			$this->quoteDaysLeft = Commerce2QuoteService::daysLeftText($quote);
			$this->quoteNote = sprintf(KText::_('COMMERCE2_QUOTE_CHECKOUT_NOTE', 'Quote %s, at the quoted prices'), (string) $quote->quote_number);
		}
		else {
			$cartModel = KenedoModel::getModel('ConfigboxModelCart');

			$this->cartId = KRequest::getInt('cart_id');
			if (!$this->cartId || $cartModel->cartBelongsToUser($this->cartId) == false) {
				throw new Exception(KText::_('COMMERCE2_STORE_CART_NOT_YOURS'));
			}

			// "I'm buying as" (part 'buyertype'); a visitor sent back gets their choice back from the kept entries (page script)
			$this->prepareBuyerType($this->partyId);
			$this->cart = $cartModel->getCartDetails($this->cartId);
			$this->hasItems = (!empty($this->cart) && !empty($this->cart->positions));
			$this->showNetPrices = ConfigboxPrices::showNetPrices();
		}

		KenedoPlatform::p()->setDocumentTitle($this->getPageTitle());
		ConfigboxStepAddresses::describePage($this->getPageTitle());

		$this->addresses = KenedoModel::getModel('ConfigboxModelAddress')->getUsableAddresses($this->partyId);

		$this->countryList = ConfigboxCountryHelper::getCountryList();
		if (!is_array($this->countryList)) {
			$this->countryList = array();
		}
		$storeCountry = ConfigboxPhoneHelper::getStoreCountryCode();
		foreach ($this->countryList as $country) {
			if ($storeCountry !== '' && strtoupper((string) $country['country_2_code']) === $storeCountry) {
				$this->newAddressCountryCode = $storeCountry;
				break;
			}
		}
		$this->subdivisions = ConfigboxCountryHelper::getSubdivisionLists();
		$this->applyVisitorPlace();
		$this->counties = ConfigboxAddressPlace::getCountyLists();
		$this->countyRequired = (ConfigboxAddressPlace::getCountyMode() === 'required');

		// The order's e-mails go to the person who places it, at their own address (party, else their store account).
		// Where that is known it is shown, not asked for - it cannot be changed here. An account without one types it
		// (prefilled from the address chosen first, where that has one), and the order keeps it on the person.
		$this->contactEmail = ConfigboxCommerce2Party::getContactEmail($this->partyId);
		$this->contactEmailKnown = ($this->contactEmail !== '');

		// What was typed before the server sent the customer away with a message (placing the order was refused: a field,
		// or a cart line that cannot be ordered as it is) - put back by the page's script (configbox/guestdetails
		// restore(), the form's data-kept); the saved addresses and the method chosen are chosen here.
		$this->keptEntries = ConfigboxGuestAccount::takeEntries();

		// A visitor gives their e-mail address with their details
		if ($this->isGuest) {
			$details = KenedoView::getView('ConfigboxViewCommerce2Guestdetails');
			$details->purpose = ConfigboxGuestAccount::PURPOSE_ORDER;
			$details->returnLink = ConfigboxStepAddresses::getCheckoutLink($this->cartId);
			$details->entries = $this->keptEntries;
			$details->prepareTemplateVars();
			$this->guestDetailsHtml = $details->getViewOutput();
			$this->guestSignInFormsHtml = $details->getSignInFormsHtml();
		}
		else {
			// "Signed in as" above the saved addresses (part 'signedin')
			$account = ConfigboxUserHelper::getUser();
			$this->signedInEmail = $account ? trim((string) $account->billing_email) : '';
			$this->signedInName = $account ? trim($account->billing_first_name.' '.$account->billing_last_name) : '';
			if ($this->signedInName === '') {
				$this->signedInName = $this->signedInEmail;
			}
			$this->urlAfterSignOut = ConfigboxUserHelper::getSignOutTarget()['return'];
		}

		// Preselect the default delivery address (the one the cart's tax was shown for -
		// Commerce2FreezeService::defaultAddressIds()), else the first saved one, for shipping/billing; its
		// email fills the contact email only when the person has none of their own.
		if (!empty($this->addresses)) {
			$first = $this->addresses[0];
			list(, $defaultShippingId) = Commerce2FreezeService::defaultAddressIds($this->partyId);
			foreach ($this->addresses as $address) {
				if ((int) $address->id === (int) $defaultShippingId) {
					$first = $address;
					break;
				}
			}
			$this->defaultAddressId = (int) $first->id;
			if ($this->contactEmail === '' && !empty($first->email) && !$first->is_company_address) {
				$this->contactEmail = $first->email;
			}
		}

		$this->selectedShippingId = $this->defaultAddressId;
		$this->selectedBillingId = $this->defaultAddressId;

		// A quote's checkout starts with the quote's addresses, where they are the person's to choose
		if ($this->quote) {
			$this->preselectQuoteAddresses();
			$this->setOrderMailsForCustomer();
		}

		// The enabled payment providers (published + installed + configured) drive the payment section.
		$providerModel = KenedoModel::getModel('ConfigboxModelPaymentProvider');
		// Only those that take the currency the order will be in (a quote's own, else the one the buyer sees)
		$currency = $this->quote ? (string) ($this->quote->currency ?? '') : (string) (ConfigboxCurrencyHelper::getCurrency()->code ?? '');
		$this->paymentProviders = $providerModel->getEnabledProviders(false, $currency);
		$this->selectedProviderId = !empty($this->paymentProviders) ? (int) $this->paymentProviders[0]->id : 0;

		// Back from a payment: what was chosen for it is chosen again
		$notice = KRequest::getKeyword('payment', '');
		$this->paymentNotice = in_array($notice, array('cancelled', 'failed'), true) ? $notice : '';
		if ($this->paymentNotice !== '') {
			$this->restoreChoices();
		}
		elseif ($this->keptEntries && !$this->quote) {
			$this->restoreKeptChoices();
		}

		// The summary is priced for the addresses chosen (a quote's is fixed, but for the tax of one that names no address)
		$summaryBilling = $this->sameAsShipping ? $this->selectedShippingId : $this->selectedBillingId;
		if ($this->quote) {
			$this->prepareQuoteSummaryVars($this->quote, $summaryBilling, $this->selectedShippingId);
		}
		else {
			$this->prepareSummaryVars($this->cartId, $this->partyId, $summaryBilling, $this->selectedShippingId);
		}

		// The reassurance and the button follow the chosen method: "billed by invoice" only for invoice, "Pay" and
		// the total for a method that pays online (the page's script swaps them - each method carries both flags).
		$chosen = null;
		foreach ($this->paymentProviders as $provider) {
			$provider->billedByInvoice = ((string) $provider->provider_key === 'invoice');
			$provider->paysOnline = ConfigboxCommerce2Provisional::paysOnline($provider);
			if ((int) $provider->id === (int) $this->selectedProviderId) {
				$chosen = $provider;
			}
		}
		$this->trustNoteInvoice = KText::_('COMMERCE2_CHECKOUT_TRUST_NOCHARGE');
		$this->trustNoteOther = KText::_('COMMERCE2_CHECKOUT_TRUST_PAYMENT', 'You pay with the method you chose once you place the order.');
		$this->trustNoteOnline = KText::_('COMMERCE2_CHECKOUT_TRUST_ONLINE', 'Your order is placed once the payment has gone through.');
		$this->trustNote = ($chosen && $chosen->billedByInvoice) ? $this->trustNoteInvoice : (($chosen && $chosen->paysOnline) ? $this->trustNoteOnline : $this->trustNoteOther);

		$this->placeOrderLabel = KText::_('COMMERCE2_CHECKOUT_PLACE_ORDER');
		$this->payLabelPattern = KText::_('COMMERCE2_CHECKOUT_PAY_AMOUNT', 'Pay %s');
		$this->placingLabel = KText::_('COMMERCE2_CHECKOUT_PLACING');
		$this->payingLabel = KText::_('COMMERCE2_CHECKOUT_PAYING', 'Opening the payment…');
		// On account (a sales partner, a company whose group says so): no method to choose, the order is invoiced
		$this->ordersOnAccount = ConfigboxBuyingOptions::ordersOnAccount($this->partyId, $this->quote ? null : $this->cart);
		$this->onAccountNote = KText::_('COMMERCE2_CHECKOUT_ON_ACCOUNT', 'On account - you receive an invoice.');
		$this->onAccountLabel = KText::_('COMMERCE2_CHECKOUT_ON_ACCOUNT_SHORT', 'On account');
		// The payment section says it once; the review's line under the rows is left out then (review.php)
		if ($this->ordersOnAccount) {
			$this->trustNote = '';
			$chosen = null;
		}
		// The review's payment row before a method is chosen: where to choose it
		$this->reviewPaymentNone = sprintf(KText::_('COMMERCE2_CHECKOUT_REVIEW_PAYMENT_NONE', 'Choose in step %d'), 3);
		// The address rows before an address is entered: the step that holds it (billing: step 2, or step 1 while it is
		// the delivery address)
		$this->reviewAddressNoneShipping = sprintf(KText::_('COMMERCE2_CHECKOUT_REVIEW_ADDRESS_NONE', 'Enter in step %d'), 1);
		$this->reviewAddressNoneBilling = sprintf(KText::_('COMMERCE2_CHECKOUT_REVIEW_ADDRESS_NONE', 'Enter in step %d'), 2);
		// The reassurance under the rows waits for a method: before one is chosen the payment row says where to choose
		$this->trustNoteHidden = !$this->ordersOnAccount && !$chosen;

		$paysOnline = ($chosen && $chosen->paysOnline);
		$this->submitLabel = $paysOnline ? sprintf($this->payLabelPattern, $this->formatPrice($this->figures->gross)) : $this->placeOrderLabel;
		$this->submitBusyLabel = $paysOnline ? $this->payingLabel : $this->placingLabel;

		// The legal texts, the delivery line, the products made to the customer's specification - the last two for consumers
		$this->prepareLegalVars();
		$this->prepareConsumer($summaryBilling, (int) $this->partyId);

		// The page's forms and requests keep their plain addresses
		$base = 'index.php?option=com_configbox&controller=commerce2checkout'.($this->quote ? '&quote_id='.(int) $this->quoteId : '&cart_id='.(int) $this->cartId);
		$this->urlPlaceOrder  = KLink::getRoute($base.'&task=placeOrder', false);
		$this->urlSummary     = KLink::getRoute($base.'&task=summary', false);
		$this->urlBackToCart  = $this->quote
			? KLink::getRoute(ConfigboxCommerce2Partner::getDocumentLink('quote', $this->quoteId), false)
			: KLink::getRoute('index.php?option=com_configbox&view=cart', false);
		$this->backLabel = $this->quote ? KText::_('COMMERCE2_QUOTE_CHECKOUT_BACK', 'Back to the quote') : KText::_('COMMERCE2_STORE_BACK_TO_CART');
		$this->urlContinueShopping = ConfigboxStorefrontCatalogHelper::getProductListUrl((int) CbSettings::getInstance()->get('continue_list_id'), false);
	}

	/**
	 * Back from a payment the customer left: the addresses and the method of that payment (the latest order of this
	 * cart that waits for its payment, ConfigboxCommerce2Provisional) are chosen again - where they are still the
	 * customer's to choose.
	 */
	protected function restoreChoices() {

		if ($this->quote) {
			$order = ConfigboxCommerce2Provisional::getLatestForQuote($this->quoteId);
		}
		else {
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT * FROM `#__cbx_order` WHERE `awaiting_payment` = 1 AND `customer_party_id` = :party AND `checkout_state` LIKE :cart ORDER BY `id` DESC LIMIT 1",
				array('party' => (int) $this->partyId, 'cart' => '%"cartId":'.(int) $this->cartId.',%'));
			$order = $db->loadObject();
		}
		if (!$order) {
			return;
		}

		$usable = array();
		foreach ($this->addresses as $address) {
			$usable[(int) $address->id] = true;
		}

		if (isset($usable[(int) $order->shipping_address_id])) {
			$this->selectedShippingId = (int) $order->shipping_address_id;
		}
		if (isset($usable[(int) $order->billing_address_id])) {
			$this->selectedBillingId = (int) $order->billing_address_id;
		}
		$this->sameAsShipping = ($this->selectedBillingId === $this->selectedShippingId);

		foreach ($this->paymentProviders as $provider) {
			if ((string) $provider->provider_key === (string) $order->payment_provider_key) {
				$this->selectedProviderId = (int) $provider->id;
				break;
			}
		}
	}

	/**
	 * Sent back with what was typed ($this->keptEntries, ConfigboxGuestAccount::keepEntries()): the saved addresses and the
	 * payment method chosen then are chosen again, where they can still be. A new address is put back by the page's script.
	 */
	protected function restoreKeptChoices() {

		$usable = array();
		foreach ($this->addresses as $address) {
			$usable[(int) $address->id] = true;
		}

		$kept = $this->keptEntries;
		$shippingId = isset($kept['shipping_address_id']) ? (int) $kept['shipping_address_id'] : 0;
		$billingId = isset($kept['billing_address_id']) ? (int) $kept['billing_address_id'] : 0;

		if (isset($usable[$shippingId])) {
			$this->selectedShippingId = $shippingId;
		}
		if (isset($kept['same_as_billing']) && $kept['same_as_billing'] === '1') {
			$this->selectedBillingId = $this->selectedShippingId;
		}
		elseif (isset($usable[$billingId])) {
			$this->selectedBillingId = $billingId;
		}
		$this->sameAsShipping = ($this->selectedBillingId === $this->selectedShippingId);

		$providerId = isset($kept['payment_provider_id']) ? (int) $kept['payment_provider_id'] : 0;
		foreach ($this->paymentProviders as $provider) {
			if ((int) $provider->id === $providerId) {
				$this->selectedProviderId = $providerId;
				break;
			}
		}
	}

	/**
	 * A quote's checkout: the quote's delivery and billing address chosen when the page opens, where they are among the
	 * person's usable addresses (a sales partner's quote names its customer's, which its customer can choose).
	 */
	protected function preselectQuoteAddresses() {

		// A sales partner ordering its customer's quote: the customer's own addresses can be chosen too (as on the quote)
		$customerId = (int) $this->quote->customer_party_id;
		if ($customerId && $customerId !== (int) $this->partyId) {
			$model = KenedoModel::getModel('ConfigboxModelAddress');
			$listed = array();
			foreach ($this->addresses as $address) {
				$listed[(int) $address->id] = true;
			}
			foreach ($model->getUsableAddresses($customerId) as $address) {
				if (!isset($listed[(int) $address->id]) && $model->addressBelongsToParty((int) $address->id, $customerId)) {
					$this->addresses[] = $address;
				}
			}
		}

		$usable = array();
		foreach ($this->addresses as $address) {
			$usable[(int) $address->id] = true;
		}

		$shippingId = (int) $this->quote->shipping_address_id;
		$billingId = (int) $this->quote->billing_address_id;

		// A quote that names no address the person may use, made for a customer of the partner: the customer's own
		// default addresses, not the partner company's (the order is the customer's)
		if ($customerId && $customerId !== (int) $this->partyId && !isset($usable[$shippingId]) && !isset($usable[$billingId])) {
			list($billingId, $shippingId) = Commerce2FreezeService::defaultAddressIds($customerId);
		}

		if ($shippingId && isset($usable[$shippingId])) {
			$this->selectedShippingId = $shippingId;
		}
		if ($billingId && isset($usable[$billingId])) {
			$this->selectedBillingId = $billingId;
		}
		elseif ($shippingId && isset($usable[$shippingId])) {
			$this->selectedBillingId = $shippingId;
		}
		$this->sameAsShipping = ($this->selectedBillingId === $this->selectedShippingId);
	}


	/**
	 * A sales partner checking out its customer's quote: the order's e-mails go to the partner (who places it), so the
	 * page names the customer they do not go to ($this->orderMailsForCustomer).
	 */
	protected function setOrderMailsForCustomer() {

		$customerId = (int) $this->quote->customer_party_id;
		if (!$customerId || $customerId === (int) $this->partyId) {
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `display_name`, `first_name`, `last_name` FROM `#__cbx_party` WHERE `id` = :id", array('id' => $customerId));
		$party = $db->loadObject();
		$name = $party ? trim((string) ($party->display_name ?: trim($party->first_name.' '.$party->last_name))) : '';
		$this->orderMailsForCustomer = ($name !== '') ? $name : KText::_('COMMERCE2_CHECKOUT_ORDER_MAILS_YOUR_CUSTOMER', 'your customer');
	}

	/**
	 * The sentence that says where the order's e-mails go, with the address in <strong> (HTML, escaped).
	 *
	 * @return string
	 */
	public function getOrderMailsSentence() {
		$email = '<strong class="commerce2-order-mails-address">'.hsc($this->contactEmail).'</strong>';
		if ($this->orderMailsForCustomer !== '') {
			return sprintf(hsc(KText::_('COMMERCE2_CHECKOUT_ORDER_MAILS_TO_YOU_NOT_CUSTOMER', 'The order e-mails go to you at %s, not to %s.')), $email, hsc($this->orderMailsForCustomer));
		}
		return sprintf(hsc(KText::_('COMMERCE2_CHECKOUT_ORDER_MAILS_TO_YOU', 'The order e-mails go to you at %s.')), $email);
	}

	/**
	 * With "Enable IP Geolocation tracking" on, a new address starts with the country and state the visitor is in, where
	 * the checkout offers them (Settings > IP Geolocation tracking). City and postal code are too often the provider's.
	 */
	protected function applyVisitorPlace() {

		if (CbSettings::getInstance()->get('enable_geolocation') != '1') {
			return;
		}

		$location = ConfigboxLocationHelper::getLocationByIp();

		if (!$location || !in_array($location->countryCode, array_column($this->countryList, 'country_2_code'), true)) {
			return;
		}

		$this->newAddressCountryCode = $location->countryCode;

		$countryId = $location->stateFips ? ConfigboxCountryHelper::getCountryIdByCountry2Code($location->countryCode) : null;
		$stateId = $countryId ? ConfigboxCountryHelper::getStateIdByFipsNumber($countryId, $location->stateFips) : null;
		$state = $stateId ? ConfigboxCountryHelper::getState($stateId) : null;
		$this->newAddressSubdivisionCode = $state ? (string) $state->iso_code : '';
	}

}
