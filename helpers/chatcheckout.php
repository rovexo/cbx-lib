<?php
defined('CB_VALID_ENTRY') or die();

/**
 * The storefront assistant in the Commerce checkout (surface `checkout`: a cart's, or an accepted quote's) and on the
 * quote request (surface `quoterequest`).
 *
 * WHAT IS DIFFERENT HERE. On the configurator and the cart the state lives on the server and the tools change it there.
 * The checkout and the quote request are forms: what somebody chose or typed is in the browser until they send it. So
 *  - the panel sends the STATE of the form with every message (configbox/chatcheckout::getState), and
 *  - the tools check what the model wants on the server and answer with commands the panel carries out in the form
 *    (configbox/chatcheckout::apply) - with the page's own controls, so its checks, prices and review follow by themselves.
 *
 * WHAT THE MODEL IS TOLD. Which fields are filled, empty or wrong, never what is in them. Saved addresses by their label
 * and city. What the visitor writes into the chat they send themselves. Nothing said on these two pages is written to the
 * journal, the diagnostic log, the analysis or the vendor relay (handleCheckoutMessage() has no code for it).
 *
 * WHO DOES THE LAST STEP. A quote is non-binding: the assistant sends the request once the visitor has said yes in a later
 * message (requestQuote()). An order is binding: accepting the terms and pressing the order button stay with the person,
 * and there is no tool for either.
 *
 * It extends the advisor's helper for its shared parts: the settings, the rules on language, the cleaning of replies.
 *
 * Extension points: onConfigboxGetChatCheckoutPage(&$page) - fields, notes and choices of the page;
 * onConfigboxGetCustomTools with the surfaces `checkout` and `quoterequest`.
 *
 * @see docs/technical/com_configbox_chat_advisor.md §14
 */
class ConfigboxChatCheckoutHelper extends ConfigboxChatAdvisorHelper {

	const SURFACE_CHECKOUT = 'checkout';
	const SURFACE_QUOTE = 'quoterequest';

	/** Session key: the cart whose quote request waits for the visitor's yes */
	const PENDING_QUOTE_KEY = 'chatcheckout_pending_quote';

	/** Most form fields read from a request */
	const MAX_FIELDS = 150;

	/**
	 * @param string $surface
	 * @return bool
	 */
	public static function isCheckoutSurface($surface) {
		return in_array((string) $surface, array(self::SURFACE_CHECKOUT, self::SURFACE_QUOTE), true);
	}

	/**
	 * Where the assistant can take the visitor from their cart: the cart's own buttons (ConfigboxViewCart::getWaysOut()),
	 * where the assistant is on the page behind them.
	 *
	 * @return string[] 'checkout' and 'quote' => address, only what is open to this person
	 */
	public static function getWaysOut() {

		$settings = self::getSettings();
		// Beside the classic buttons the Commerce ones are a preview: the visitor's own click then. A PunchOut cart goes
		// back to the purchasing system
		if (!$settings['mayDrivePage'] || !ConfigboxCommerce2Settings::isLive() || ConfigboxPunchoutHelper::getActiveSession() !== null) {
			return array();
		}

		$cartModel = KenedoModel::getModel('ConfigboxModelCart');
		$cartId = (int) $cartModel->getSessionCartId();
		$cart = $cartId ? $cartModel->getCartDetails($cartId) : null;
		if (!$cart || empty($cart->positions)) {
			return array();
		}

		$options = ConfigboxBuyingOptions::forCart($cart);
		$isGuest = (KenedoPlatform::p()->isLoggedIn() == false);
		$ways = array();

		if ($options->mayOrder && ConfigboxCommerce2Settings::hostOwnsCheckout() == false && self::isConfigured(self::SURFACE_CHECKOUT)
			&& (!$isGuest || ConfigboxGuestAccount::isAllowed(ConfigboxGuestAccount::PURPOSE_ORDER))) {
			$isAgent = ConfigboxCommerce2Party::isAgent((int) ConfigboxCommerce2Party::getCurrentPartyId());
			$ways['checkout'] = KLink::getRoute($isAgent ? ConfigboxStepAddresses::getExitLink($cartId, ConfigboxStepAddresses::WAY_CHECKOUT) : ConfigboxStepAddresses::getCheckoutLink($cartId), false);
		}
		if ($options->mayQuote && self::isConfigured(self::SURFACE_QUOTE)
			&& (!$isGuest || ConfigboxGuestAccount::isAllowed(ConfigboxGuestAccount::PURPOSE_QUOTE))) {
			$ways['quote'] = KLink::getRoute(ConfigboxStepAddresses::getExitLink($cartId, ConfigboxStepAddresses::WAY_QUOTE), false);
		}

		return $ways;
	}

	// ---------------------------------------------------------------------------------------------------------------
	// The page: what there is to fill in and to choose
	// ---------------------------------------------------------------------------------------------------------------

	/**
	 * Everything the assistant may know about the page, for the person of this session. Built from the page's own view, so
	 * a store's customizations count. A store adds to it with onConfigboxGetChatCheckoutPage(&$page).
	 *
	 * @param string $surface
	 * @param int    $cartId
	 * @param int    $quoteId An accepted quote's checkout; 0 otherwise
	 * @param string $way     The quote request page: ConfigboxStepAddresses::WAY_QUOTE or WAY_CHECKOUT (a partner's step)
	 * @return array
	 * @throws Exception when this person may not use the page
	 */
	public static function getPage($surface, $cartId, $quoteId = 0, $way = '') {

		$problem = static::getAccessProblem($surface, (int) $cartId, (int) $quoteId);
		if ($problem !== '') {
			throw new Exception($problem);
		}

		// The view reads what it shows from the request, as on the page
		KRequest::setVar('cart_id', (int) $cartId);
		KRequest::setVar('quote_id', (int) $quoteId);

		$page = array(
			'surface'         => (string) $surface,
			'cartId'          => (int) $cartId,
			'quoteId'         => (int) $quoteId,
			'isGuest'         => (KenedoPlatform::p()->isLoggedIn() == false),
			'showsPrices'     => true,
			'lines'           => array(),
			'addresses'       => array(),
			'fields'          => array(),
			'countries'       => array(),
			'subdivisions'    => array(),
			'counties'        => array(),
			'paymentMethods'  => array(),
			'paymentNote'     => '',
			'deliveryNote'    => '',
			'button'          => '',
			'whoFor'          => array(),
			'mayRequestQuote' => false,
			// Sentences for the assistant, a store's own included
			'notes'           => array(),
		);

		$page = ($surface === self::SURFACE_QUOTE) ? static::addQuoteRequest($page, $way) : static::addCheckout($page);

		KenedoObserver::triggerEvent('onConfigboxGetChatCheckoutPage', array(&$page));

		return $page;
	}

	/**
	 * The gate of the two pages, as their controllers ask it. The view alone does not say no to a cart whose prices this
	 * person may not see.
	 *
	 * @param string $surface
	 * @param int    $cartId
	 * @param int    $quoteId
	 * @return string What is in the way, '' for nothing
	 */
	protected static function getAccessProblem($surface, $cartId, $quoteId) {

		$unavailable = KText::_('The chat advisor is not available on this site.');

		if (ConfigboxCommerce2Settings::isEnabled() == false) {
			return $unavailable;
		}
		if ($surface === self::SURFACE_CHECKOUT && ConfigboxCommerce2Settings::hostOwnsCheckout()) {
			return $unavailable;
		}

		$isGuest = (KenedoPlatform::p()->isLoggedIn() == false);
		$purpose = ($surface === self::SURFACE_QUOTE) ? ConfigboxGuestAccount::PURPOSE_QUOTE : ConfigboxGuestAccount::PURPOSE_ORDER;

		if ($isGuest && ($quoteId || ConfigboxGuestAccount::isAllowed($purpose) == false)) {
			return KText::_('COMMERCE2_STORE_SIGN_IN_TO_CHECK_OUT', 'Please sign in to check out or request a quote.');
		}

		try {
			$partyId = $isGuest ? 0 : (int) ConfigboxCommerce2Party::resolveOrCreateCurrentParty();
		}
		catch (KenedoValidationException $e) {
			return $e->getMessage();
		}

		if ($quoteId && $surface === self::SURFACE_CHECKOUT) {
			$quote = KenedoModel::getModel('ConfigboxModelQuote')->getQuoteForParty($quoteId, $partyId);
			if (!$quote || !empty($quote->converted_order_id)) {
				return KText::_('COMMERCE2_STORE_QUOTE_NOT_YOURS');
			}
			$blocker = Commerce2QuoteService::getAcceptBlocker($quote);
			return ($blocker !== '') ? $blocker : (string) ConfigboxCommerce2Partner::getPermissionOrderBlocker($partyId);
		}

		$cartModel = KenedoModel::getModel('ConfigboxModelCart');

		if (!$cartId || $cartModel->cartBelongsToUser($cartId) == false || Commerce2FreezeService::getCartClosure($cartId)) {
			return KText::_('COMMERCE2_STORE_CART_NOT_YOURS');
		}

		$cart = $cartModel->getCartDetails($cartId);
		if (!$cart || empty($cart->positions)) {
			return KText::_('COMMERCE2_CHECKOUT_CART_EMPTY');
		}

		return ($surface === self::SURFACE_CHECKOUT) ? (string) ConfigboxCommerce2DirectOrder::getBlocker($cart, $partyId) : '';
	}

	/**
	 * @param array $page
	 * @return array
	 */
	protected static function addCheckout(array $page) {

		$view = KenedoView::getView('ConfigboxViewCommerce2Checkout');
		$view->prepareTemplateVars();

		$page['lines'] = static::getLines($view->cart);
		$page['addresses'] = static::getAddresses($view->addresses);
		$page['countries'] = static::getCountries($view->countryList);
		$page['subdivisions'] = $view->subdivisions;
		$page['counties'] = $view->counties;
		$page['deliveryNote'] = (string) $view->deliveryCostsText;
		$page['button'] = (string) $view->placeOrderLabel;

		if ($view->ordersOnAccount) {
			$page['paymentNote'] = (string) $view->onAccountNote;
		}
		else {
			foreach ($view->paymentProviders as $provider) {
				$page['paymentMethods'][] = array(
					'id'         => (int) $provider->id,
					'title'      => (string) $provider->title,
					'paysOnline' => (bool) $provider->paysOnline,
				);
			}
		}

		if ($view->legalAcceptanceRequired) {
			$page['notes'][] = 'The visitor has to tick the box that accepts the store\'s terms, above the button. Only they can do that.';
		}
		if ($view->madeToSpecTitles) {
			$page['notes'][] = 'Made to the customer\'s specification, so consumers have no right of withdrawal for it: '.implode(', ', $view->madeToSpecTitles).'. The page says so above the button.';
		}

		$fields = $page['quoteId'] ? array() : static::getBuyerFields($view->buyer);
		if ($page['isGuest']) {
			$fields += static::getGuestFields();
		}
		elseif (!$view->contactEmailKnown) {
			$fields['contact_email'] = array('label' => KText::_('COMMERCE2_PARTNER_ACCOUNT_EMAIL', 'E-mail address'), 'type' => 'email');
		}

		$page['fields'] = $fields + static::getAddressFields('ship') + static::getAddressFields('bill') + static::getMissingAddressFields($view->addresses);

		return $page;
	}

	/**
	 * @param array  $page
	 * @param string $way
	 * @return array
	 */
	protected static function addQuoteRequest(array $page, $way) {

		KRequest::setVar('for', in_array($way, ConfigboxStepAddresses::WAYS, true) ? $way : ConfigboxStepAddresses::WAY_QUOTE);

		$view = KenedoView::getView('ConfigboxViewCommerce2Exit');
		$view->prepareTemplateVars();

		$page['lines'] = static::getLines($view->cart);
		$page['addresses'] = static::getAddresses($view->addresses);
		$page['showsPrices'] = ($view->summaryHtml !== '');
		$page['mayRequestQuote'] = (bool) $view->mayQuote;
		$page['button'] = KText::_('COMMERCE2_STORE_EXIT_SELF_QUOTE');
		$page['whoFor'] = $view->asksWhoFor ? $view->exitChoices : array();

		if ($view->blockedMessage !== '') {
			$page['notes'][] = 'The page says: '.$view->blockedMessage;
		}
		if ($view->noTotalSentence !== '') {
			$page['notes'][] = 'The page says: '.$view->noTotalSentence;
		}
		if ($view->isAgent) {
			$page['notes'][] = 'This person can also make a quote or an order FOR A CUSTOMER of theirs. Choosing or adding that customer and pressing the button for it is theirs to do; you can fill in the reference and the note.';
		}
		if ($view->mayOrder) {
			$page['notes'][] = 'This page leads to the checkout: the addresses and the payment are chosen in the next step, behind the button "'.KText::_('COMMERCE2_STORE_EXIT_CHECKOUT').'".';
		}
		if (!$page['isGuest'] && !$page['addresses']) {
			$page['notes'][] = 'No address is saved. The quote can be requested without one; the page has a link to add one.';
		}

		$page['fields'] = static::getBuyerFields($view->buyer) + ($page['isGuest'] ? static::getGuestFields() : array()) + array(
			'customer_reference' => array('label' => KText::_('COMMERCE2_STORE_YOUR_REFERENCE', 'Your reference'), 'type' => 'text', 'maxLength' => 255),
			'buyer_note'         => array('label' => KText::_('COMMERCE2_STORE_NOTE', 'Note'), 'type' => 'text', 'maxLength' => 4000),
		);

		return $page;
	}

	/**
	 * @param object|null $cart
	 * @return array[] title, quantity
	 */
	protected static function getLines($cart) {
		$lines = array();
		foreach (($cart && !empty($cart->positions)) ? $cart->positions : array() as $position) {
			$lines[] = array('title' => (string) $position->productTitle, 'quantity' => (int) $position->quantity);
		}
		return $lines;
	}

	/**
	 * Saved addresses as the model may know them: the label its owner gave it and the city - not the recipient and not the
	 * street, which is what an address without a label shows on the page.
	 *
	 * @param object[] $addresses
	 * @return array[] id, title, isCompanyAddress
	 */
	protected static function getAddresses(array $addresses) {

		$described = array();

		foreach (array_values($addresses) as $i => $address) {
			$label = trim((string) $address->label);
			$described[] = array(
				'id'               => (int) $address->id,
				'title'            => ($label !== '' ? $label : 'Address '.($i + 1)).', '.trim((string) $address->city),
				'isCompanyAddress' => !empty($address->is_company_address),
			);
		}

		return $described;
	}

	/**
	 * @param array[] $countryList
	 * @return string[] ISO code => name
	 */
	protected static function getCountries(array $countryList) {
		$countries = array();
		foreach ($countryList as $country) {
			$countries[strtoupper((string) $country['country_2_code'])] = (string) $country['country_name'];
		}
		return $countries;
	}

	/**
	 * "I'm buying as" (views/commerce2buyertype): the choice, and a company's name and VAT ID. Nothing where the account
	 * decides it; the company's details alone where the store sells to businesses only.
	 *
	 * @param object|null $buyer ConfigboxBuyerType::resolve()
	 * @return array[] name => definition
	 */
	protected static function getBuyerFields($buyer) {

		if (!$buyer || ($buyer->fixed && !($buyer->source === 'store_fixed' && $buyer->type === ConfigboxBuyerType::TYPE_COMPANY))) {
			return array();
		}

		$fields = array();
		if (!$buyer->fixed) {
			$fields['buyer_type'] = array(
				'label'   => KText::_('BUYER_TYPE_LEGEND', 'I\'m buying as'),
				'type'    => 'choice',
				'choices' => array(
					ConfigboxBuyerType::TYPE_PRIVATE => KText::_('BUYER_TYPE_OPTION_PRIVATE', 'A private person'),
					ConfigboxBuyerType::TYPE_COMPANY => KText::_('BUYER_TYPE_OPTION_COMPANY', 'A company'),
				),
				'hint'    => 'consumer rights, prices and tax depend on it. Only the visitor\'s own answer counts: ask them, and never conclude it from a company in an address or an e-mail address',
			);
		}
		$fields['buyer_company_name'] = array('label' => KText::_('BUYER_TYPE_COMPANY_NAME', 'Company name'), 'type' => 'text', 'maxLength' => 255, 'hint' => 'only for a company, required then');
		$fields['buyer_vat_id'] = array('label' => KText::_('BUYER_TYPE_VAT_ID', 'VAT ID'), 'type' => 'text', 'maxLength' => 64, 'hint' => 'only for a company, optional');

		return $fields;
	}

	/**
	 * A visitor's details (views/commerce2guestdetails). Their company is asked with getBuyerFields().
	 *
	 * @return array[] name => definition
	 */
	protected static function getGuestFields() {

		$fields = array(
			'guest_email'      => array('label' => KText::_('COMMERCE2_PARTNER_ACCOUNT_EMAIL', 'E-mail address'), 'type' => 'email', 'maxLength' => 255),
			'guest_first_name' => array('label' => KText::_('COMMERCE2_LABEL_FIRST_NAME', 'First name'), 'type' => 'text', 'maxLength' => 100),
			'guest_last_name'  => array('label' => KText::_('COMMERCE2_LABEL_LAST_NAME', 'Last name'), 'type' => 'text', 'maxLength' => 100),
		);
		$fields['guest_phone'] = array('label' => KText::_('COMMERCE2_PARTNER_FIELD_PHONE', 'Phone'), 'type' => 'phone', 'maxLength' => 40);

		return $fields;
	}

	/**
	 * The fields of a new address in the checkout, the store's own included.
	 *
	 * @param string $prefix 'ship' or 'bill'
	 * @return array[] name => definition
	 */
	protected static function getAddressFields($prefix) {

		$group = ($prefix === 'bill') ? KText::_('COMMERCE2_STORE_BILLING_ADDRESS') : KText::_('COMMERCE2_STORE_SHIPPING_ADDRESS');

		$fields = array(
			'recipient_name'   => array('label' => KText::_('COMMERCE2_ADDRESS_LABEL_RECIPIENT'), 'type' => 'text'),
			'organization'     => array('label' => KText::_('COMMERCE2_ADDRESS_LABEL_ORG'), 'type' => 'text'),
			'line1'            => array('label' => KText::_('COMMERCE2_ADDRESS_LABEL_LINE1'), 'type' => 'text'),
			'line2'            => array('label' => KText::_('COMMERCE2_ADDRESS_LABEL_LINE2'), 'type' => 'text'),
			'postal_code'      => array('label' => KText::_('COMMERCE2_ADDRESS_LABEL_POSTAL'), 'type' => 'text', 'maxLength' => 32),
			'city'             => array('label' => KText::_('COMMERCE2_ADDRESS_LABEL_CITY'), 'type' => 'text'),
			'country_code'     => array('label' => KText::_('Country'), 'type' => 'country'),
			'subdivision_code' => array('label' => KText::_('COMMERCE2_ADDRESS_LABEL_STATE', 'State or province'), 'type' => 'subdivision'),
			'county_id'        => array('label' => KText::_('County'), 'type' => 'county'),
		);

		foreach (ConfigboxAddressStoreFields::getFields(ConfigboxAddressStoreFields::FORM_CHECKOUT) as $name => $property) {
			$fields[$name] = static::describeStoreField($property, $name);
		}

		$prefixed = array();
		foreach ($fields as $name => $field) {
			$prefixed[$prefix.'_'.$name] = array_merge($field, array('label' => $group.': '.$field['label'], 'group' => $prefix));
		}

		return $prefixed;
	}

	/**
	 * What a saved address lacks (the store's own required fields; part 'addressmissing').
	 *
	 * @param object[] $addresses
	 * @return array[] name => definition
	 */
	protected static function getMissingAddressFields(array $addresses) {

		$form = ConfigboxAddressStoreFields::FORM_CHECKOUT;
		$properties = ConfigboxAddressStoreFields::getFields($form);
		$fields = array();

		foreach ($properties ? $addresses : array() as $address) {
			foreach (ConfigboxAddressStoreFields::getMissingFieldNames($form, (int) $address->id) as $name) {
				foreach (array('ship', 'bill') as $group) {
					$fields[ConfigboxAddressStoreFields::getMissingPrefix($group, (int) $address->id).$name] = static::describeStoreField($properties[$name], $name);
				}
			}
		}

		return $fields;
	}

	/**
	 * @param KenedoProperty $property
	 * @param string         $name
	 * @return array
	 */
	protected static function describeStoreField($property, $name) {

		$types = array('number' => 'number', 'boolean' => 'boolean', 'phone' => 'phone', 'dropdown' => 'choice', 'radio' => 'choice');
		$type = $property->getType();

		return array(
			'label'     => (string) $property->getPropertyDefinition('label', $name),
			'type'      => isset($types[$type]) ? $types[$type] : 'text',
			'choices'   => (array) $property->getPropertyDefinition('choices', array()),
			'maxLength' => (int) $property->getPropertyDefinition('maxLength', 0),
			'hint'      => (string) $property->getPropertyDefinition('tooltip', ''),
		);
	}

	// ---------------------------------------------------------------------------------------------------------------
	// The state: what the panel says about the form
	// ---------------------------------------------------------------------------------------------------------------

	/**
	 * The form's state as the panel sent it, reduced to what this page has. It says nothing the visitor could not do
	 * themselves, and the page's own checks stand behind every field, so a made-up state gains nobody anything.
	 *
	 * @param mixed $raw The decoded JSON
	 * @param array $page getPage()
	 * @return array
	 */
	public static function readState($raw, array $page) {

		$raw = is_array($raw) ? $raw : array();
		$get = function($key, $default) use ($raw) {
			return isset($raw[$key]) ? $raw[$key] : $default;
		};
		$asBool = function($value) {
			return is_bool($value) ? $value : null;
		};

		$state = array(
			'fields'          => array(),
			'shipping'        => array('mode' => 'none', 'addressId' => 0),
			'billing'         => array('mode' => 'none', 'addressId' => 0),
			'sameAsShipping'  => $asBool($get('sameAsShipping', null)),
			'paymentMethodId' => 0,
			'whoFor'          => '',
			// private | company | '': for the checks of the tools, the model is only told whether it is chosen
			'buyerType'       => in_array($get('buyerType', ''), array('private', 'company'), true) ? (string) $raw['buyerType'] : '',
			'customerChosen'  => ($get('customerChosen', false) === true),
			'termsAccepted'   => $asBool($get('termsAccepted', null)),
			'total'           => '',
			'places'          => array(),
		);

		$fields = $get('fields', array());
		foreach (is_array($fields) ? array_slice($fields, 0, self::MAX_FIELDS, true) : array() as $name => $field) {
			if (isset($page['fields'][$name]) && is_array($field)) {
				$state['fields'][$name] = array(
					'filled'   => !empty($field['filled']),
					'wrong'    => !empty($field['wrong']),
					'required' => !empty($field['required']),
					'inUse'    => !empty($field['inUse']),
				);
			}
		}

		$addressIds = array_column($page['addresses'], 'id');
		foreach (array('shipping', 'billing') as $group) {
			$choice = $get($group, array());
			$mode = (is_array($choice) && isset($choice['mode'])) ? $choice['mode'] : '';
			$addressId = (is_array($choice) && isset($choice['addressId'])) ? (int) $choice['addressId'] : 0;
			if ($mode === 'new') {
				$state[$group]['mode'] = 'new';
			}
			elseif ($mode === 'saved' && in_array($addressId, $addressIds, true)) {
				$state[$group] = array('mode' => 'saved', 'addressId' => $addressId);
			}
		}

		if (in_array((int) $get('paymentMethodId', 0), array_column($page['paymentMethods'], 'id'), true)) {
			$state['paymentMethodId'] = (int) $raw['paymentMethodId'];
		}
		if (in_array($get('whoFor', ''), $page['whoFor'], true)) {
			$state['whoFor'] = (string) $raw['whoFor'];
		}

		// The amount as it stands on the page: it follows the address typed there, which the server does not have yet
		$total = $get('total', '');
		$total = is_string($total) ? trim(preg_replace('/[\s\x{00A0}\x{202F}]+/u', ' ', $total)) : '';
		if ($page['showsPrices'] && mb_strlen($total) <= 40 && preg_match('/^[^<>\[\]{}"]*\d[^<>\[\]{}"]*$/u', $total)) {
			$state['total'] = $total;
		}

		// Country and state of an address being typed: for the lists the tools check against, not for the model
		$places = $get('places', array());
		foreach (array('ship', 'bill') as $prefix) {
			$place = (is_array($places) && isset($places[$prefix]) && is_array($places[$prefix])) ? $places[$prefix] : array();
			$country = isset($place['country']) ? strtoupper((string) $place['country']) : '';
			$state['places'][$prefix] = array(
				'country'     => isset($page['countries'][$country]) ? $country : '',
				'subdivision' => isset($place['subdivision']) ? strtoupper((string) $place['subdivision']) : '',
			);
		}

		return $state;
	}

	/**
	 * What is still in the way of sending the form, in the page's words.
	 *
	 * @param array $page
	 * @param array $state
	 * @return string[]
	 */
	public static function getMissing(array $page, array $state) {

		$missing = array();

		foreach ($state['fields'] as $name => $field) {
			if ($field['inUse'] && ($field['wrong'] || ($field['required'] && !$field['filled']))) {
				$missing[] = $page['fields'][$name]['label'].' ('.$name.')'.($field['wrong'] ? ' - filled, but the page does not accept it' : '');
			}
		}

		if ($page['surface'] === self::SURFACE_CHECKOUT) {
			if ($state['shipping']['mode'] === 'none') {
				$missing[] = 'a delivery address';
			}
			if ($state['sameAsShipping'] === false && $state['billing']['mode'] === 'none') {
				$missing[] = 'a billing address';
			}
			if ($page['paymentMethods'] && !$state['paymentMethodId']) {
				$missing[] = 'a payment method';
			}
		}

		return $missing;
	}

	/**
	 * The note that rides with the visitor's message: the form as it is now.
	 *
	 * @param array $page
	 * @param array $state
	 * @param bool  $quoteIsPending The assistant asked last time whether to send the request
	 * @return string
	 */
	public static function getStateNote(array $page, array $state, $quoteIsPending = false) {

		$lines = array();
		$filled = array();
		$open = array();

		foreach ($state['fields'] as $name => $field) {
			if ($field['inUse'] && $field['filled'] && !$field['wrong']) {
				$filled[] = $name;
			}
			elseif ($field['inUse'] && !$field['required'] && !$field['filled']) {
				$open[] = $name;
			}
		}

		$missing = static::getMissing($page, $state);

		$lines[] = 'Filled in: '.($filled ? implode(', ', $filled) : 'nothing yet').'.';
		$lines[] = 'Still needed: '.($missing ? implode('; ', $missing) : 'nothing').'.';
		if ($open) {
			$lines[] = 'Optional and empty: '.implode(', ', $open).'.';
		}

		$describe = function($choice) use ($page) {
			if ($choice['mode'] === 'new') {
				return 'a new address, typed into the form';
			}
			foreach ($page['addresses'] as $address) {
				if ($address['id'] === $choice['addressId']) {
					return 'saved address '.$address['id'].' ('.$address['title'].')';
				}
			}
			return 'none chosen';
		};

		if ($page['surface'] === self::SURFACE_CHECKOUT || $page['addresses']) {
			$lines[] = 'Delivery address: '.$describe($state['shipping']).'.';
			$lines[] = 'Billing address: '.($state['sameAsShipping'] ? 'the same as the delivery address' : $describe($state['billing'])).'.';
		}
		foreach ($page['paymentMethods'] as $method) {
			if ($method['id'] === $state['paymentMethodId']) {
				$lines[] = 'Payment method: '.$method['title'].'.';
			}
		}
		if ($state['whoFor'] !== '') {
			$lines[] = 'The request is for: '.(($state['whoFor'] === 'customer') ? 'a customer of theirs'.($state['customerChosen'] ? ' (chosen)' : ' (not chosen yet)') : 'themselves').'.';
		}
		if ($state['termsAccepted'] !== null) {
			$lines[] = 'The box that accepts the terms: '.($state['termsAccepted'] ? 'ticked' : 'not ticked yet - only the visitor can tick it').'.';
		}
		if ($state['total'] !== '') {
			$lines[] = 'Total shown on the page: '.$state['total'].'.';
		}

		$note = "\n\n[THE PAGE RIGHT NOW - read from the form, it wins over anything said earlier. You see which fields are filled, not what is in them:\n- ".implode("\n- ", $lines);

		if ($quoteIsPending) {
			$note .= "\nPENDING: you asked whether to send the quote request and NOTHING HAS BEEN SENT. If this message is their yes, call send_quote_request now - do not ask again. If it is not, drop it. Never say it was sent without that call.";
		}

		// Names and addresses are no hint: an English message with a German address was answered in German (2026-12-22)
		return $note."\nReply in the language of the visitor's own sentences above. Names, companies, streets, cities and countries in it do not count: \"Please deliver to Lindenstra\u{00DF}e 12 in Hamburg\" is English. If there is no sentence, reply in the page's language (".KText::getLanguageTag().").]";
	}

	// ---------------------------------------------------------------------------------------------------------------
	// The tools
	// ---------------------------------------------------------------------------------------------------------------

	/**
	 * What the assistant can do on this page. A tool is only there where the page has its control.
	 *
	 * @param array $page
	 * @param array $state
	 * @return array[]
	 */
	public static function getCheckoutToolDefinitions(array $page, array $state) {

		$tools = array();
		$names = array_keys($state['fields']);

		if ($names) {
			$tools[] = array(
				'name'         => 'fill_form_fields',
				'description'  => 'Write what the visitor told you into the form on the page. Pass every field you can in ONE call, with what THEY wrote in this conversation - never a guess, an example or a placeholder; the store checks that. Filling a ship_ field uses a new delivery address, a bill_ field a new billing address of its own. The answer says which fields were filled, what is wrong with the others and what is still needed.',
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'wrote_a_sentence' => array('type' => 'boolean', 'description' => 'Did the visitor write a sentence of their own in this conversation ("Please deliver to ...")? false when they only gave data: "Anna Huber, Lindenstraße 12, Hamburg".'),
						'visitor_language' => array('type' => 'string', 'description' => 'The language of the visitor\'s own sentences, in English ("English", "German"). Judge by words like "we", "please", "deliver", never by names, companies, streets, cities or countries.'),
						'fields' => array(
							'type'     => 'array',
							'minItems' => 1,
							'items'    => array(
								'type'       => 'object',
								'properties' => array(
									'field' => array('type' => 'string', 'enum' => $names),
									'value' => array('type' => 'string', 'description' => 'As the visitor gave it. country_code: the two-letter ISO code. subdivision_code: the state\'s name or code. A yes/no field: yes or no. A choice: its title. Empty to clear the field.'),
								),
								'required'   => array('field', 'value'),
							),
						),
					),
					'required'   => array('wrote_a_sentence', 'visitor_language', 'fields'),
				),
			);
		}

		$isCheckout = ($page['surface'] === self::SURFACE_CHECKOUT);

		if ($page['addresses']) {
			$tools[] = array(
				'name'         => 'choose_saved_address',
				'description'  => 'Choose one of the visitor\'s saved addresses for the delivery, the invoice or both. The total can change with it, because the tax follows the address.',
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array(
						'use_for'    => array('type' => 'string', 'enum' => array('delivery', 'billing', 'both')),
						'address_id' => array('type' => 'integer', 'enum' => array_column($page['addresses'], 'id')),
					),
					'required'   => array('use_for', 'address_id'),
				),
			);
		}

		if ($isCheckout && $state['sameAsShipping'] !== null) {
			$tools[] = array(
				'name'         => 'set_billing_same_as_delivery',
				'description'  => 'Whether the invoice goes to the delivery address. Pass false when the visitor wants another billing address, then choose or fill that one.',
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array('same' => array('type' => 'boolean')),
					'required'   => array('same'),
				),
			);
		}

		if ($page['paymentMethods']) {
			$tools[] = array(
				'name'         => 'choose_payment_method',
				'description'  => 'Choose how the visitor pays, once they named the method. It is only chosen: nothing is paid before they press the button. Never ask for card or bank details - those are entered with the payment provider.',
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array('payment_method_id' => array('type' => 'integer', 'enum' => array_column($page['paymentMethods'], 'id'))),
					'required'   => array('payment_method_id'),
				),
			);
		}

		if (count($page['whoFor']) > 1) {
			$tools[] = array(
				'name'         => 'choose_who_for',
				'description'  => 'Answer the page\'s question "Who is this for?": a customer of theirs, or themselves.',
				'input_schema' => array(
					'type'       => 'object',
					'properties' => array('who' => array('type' => 'string', 'enum' => array_values($page['whoFor']))),
					'required'   => array('who'),
				),
			);
		}

		$tools[] = array(
			'name'         => 'show_on_page',
			'description'  => 'Scroll to a part of the page and point at it, when the visitor asks where something is or when the next step is theirs (the terms and the button at the end, the sign-in). On a phone the chat closes to its button for it, so only use it when they should look there.',
			'input_schema' => array(
				'type'       => 'object',
				'properties' => array('target' => array('type' => 'string', 'enum' => static::getTargets($page))),
				'required'   => array('target'),
			),
		);

		if ($page['mayRequestQuote']) {
			$tools[] = array(
				'name'         => 'send_quote_request',
				'description'  => 'Send the quote request with what is in the form. It takes TWO turns: the first call sends nothing and lets you ask the visitor; call it again when they said yes in their next message. Only for the person\'s own request, not for one made for a customer.',
				'input_schema' => array('type' => 'object', 'properties' => new stdClass()),
			);
		}

		foreach (self::getSharedToolDefinitions() as $tool) {
			if ($tool['name'] === 'suggest_replies') {
				$tools[] = $tool;
			}
		}

		return self::appendCustomTools($tools, $page['surface']);
	}

	/**
	 * The places show_on_page can point at.
	 *
	 * @param array $page
	 * @return string[]
	 */
	protected static function getTargets(array $page) {

		$targets = $page['isGuest'] ? array('details', 'sign_in') : array();
		if (isset($page['fields']['buyer_company_name'])) {
			$targets[] = 'buying_as';
		}

		if ($page['surface'] === self::SURFACE_CHECKOUT) {
			$targets = array_merge($targets, array('delivery_address', 'billing_address', 'payment', 'review'));
		}
		else {
			$targets = array_merge($targets, $page['addresses'] ? array('addresses') : array(), array('reference_and_note'));
		}

		return array_merge($targets, array('summary', 'button'));
	}

	/**
	 * Runs one tool. What it changes in the form goes to the panel as commands ($turn->uiCommands) and into $state, so
	 * the tools after it see it.
	 *
	 * @param string   $name
	 * @param array    $input
	 * @param array    $page
	 * @param array    $state
	 * @param stdClass $turn uiCommands, quickReplies, actions, conversationId; saidTexts, quoteWasPending
	 * @return array JSON-ready answer for the model
	 * @throws Exception on an unknown tool
	 */
	public static function executeCheckoutTool($name, array $input, array $page, array &$state, $turn) {

		// Not one of this page's tools, whatever the model calls
		if (!in_array($name, array_column(static::getCheckoutToolDefinitions($page, $state), 'name'), true)) {
			throw new Exception('Unknown tool "'.$name.'".');
		}

		switch ($name) {

			case 'fill_form_fields':
				$answer = static::fillFields((isset($input['fields']) && is_array($input['fields'])) ? $input['fields'] : array(), $page, $state, $turn);
				// The model names the language before it answers, and reads it again right before the reply: with a
				// foreign address in the message, the rule alone was not followed (2026-12-22)
				$language = isset($input['visitor_language']) && is_string($input['visitor_language']) ? trim($input['visitor_language']) : '';
				if (isset($input['wrote_a_sentence']) && $input['wrote_a_sentence'] === false) {
					$language = 'the language of the page, '.KText::getLanguageTag();
				}
				if (preg_match('/^[\p{L} (),-]{2,60}$/u', $language)) {
					$answer['writeYourReplyIn'] = $language;
				}
				return $answer;

			case 'choose_saved_address':
				$addressId = isset($input['address_id']) ? (int) $input['address_id'] : 0;
				$useFor = isset($input['use_for']) ? (string) $input['use_for'] : '';
				if (!in_array($addressId, array_column($page['addresses'], 'id'), true) || !in_array($useFor, array('delivery', 'billing', 'both'), true)) {
					return array('ok' => false, 'error' => 'Pass one of the saved addresses and what to use it for.');
				}
				if ($useFor === 'both' && $state['sameAsShipping'] !== null) {
					$groups = array('shipping');
					static::setSameAddress(true, $state, $turn);
				}
				else {
					$groups = ($useFor === 'both') ? array('shipping', 'billing') : array(($useFor === 'billing') ? 'billing' : 'shipping');
					if ($useFor === 'billing' && $state['sameAsShipping']) {
						static::setSameAddress(false, $state, $turn);
					}
				}
				foreach ($groups as $group) {
					$state[$group] = array('mode' => 'saved', 'addressId' => $addressId);
					static::setNewAddressInUse($group, false, $state);
					$turn->uiCommands[] = array('command' => 'chooseAddress', 'group' => $group, 'addressId' => $addressId);
				}
				return static::answer($page, $state, array('note' => 'The total on the page follows the address. Do not name a total for it in this reply.'));

			case 'set_billing_same_as_delivery':
				static::setSameAddress(!empty($input['same']), $state, $turn);
				return static::answer($page, $state);

			case 'choose_payment_method':
				$methodId = isset($input['payment_method_id']) ? (int) $input['payment_method_id'] : 0;
				foreach ($page['paymentMethods'] as $method) {
					if ($method['id'] === $methodId) {
						$state['paymentMethodId'] = $methodId;
						$turn->uiCommands[] = array('command' => 'choosePayment', 'paymentMethodId' => $methodId);
						return static::answer($page, $state, array('chosen' => $method['title']));
					}
				}
				return array('ok' => false, 'error' => 'That payment method is not offered here.');

			case 'choose_who_for':
				$who = isset($input['who']) ? (string) $input['who'] : '';
				if (!in_array($who, $page['whoFor'], true)) {
					return array('ok' => false, 'error' => 'Pass one of: '.implode(', ', $page['whoFor']).'.');
				}
				$state['whoFor'] = $who;
				$turn->uiCommands[] = array('command' => 'chooseWhoFor', 'who' => $who);
				return static::answer($page, $state);

			case 'show_on_page':
				$target = isset($input['target']) ? (string) $input['target'] : '';
				if (!in_array($target, static::getTargets($page), true)) {
					return array('ok' => false, 'error' => 'Pass one of: '.implode(', ', static::getTargets($page)).'.');
				}
				$turn->uiCommands[] = array('command' => 'showOnPage', 'target' => $target);
				return array('ok' => true, 'note' => 'The page scrolls there after your reply.');

			case 'send_quote_request':
				return static::requestQuote($page, $state, $turn);

		}

		// suggest_replies and the store's own tools are the advisor's
		return self::executeTool($name, $input, 0, 0, $turn, $page['surface']);
	}

	/**
	 * The two turns of a quote request: asked, then sent. The question and the yes are two messages of the visitor's, and
	 * the session keeps in between which cart it was about. What is sent is the page's own form.
	 *
	 * @param array    $page
	 * @param array    $state
	 * @param stdClass $turn
	 * @return array
	 */
	protected static function requestQuote(array $page, array $state, $turn) {

		if ($state['whoFor'] === 'customer') {
			return array('ok' => false, 'error' => 'A quote for a customer is made by the person: show them the button.');
		}

		$missing = static::getMissing($page, $state);
		if ($missing) {
			return array('ok' => false, 'sent' => false, 'stillNeeded' => $missing);
		}

		if (empty($turn->quoteWasPending)) {
			return array('ok' => true, 'sent' => false, 'note' => static::askWhetherToSend($page));
		}

		$turn->uiCommands[] = array('command' => 'submitQuote');

		return array('ok' => true, 'sent' => 'now', 'note' => 'The page sends the request right after your reply and opens the quote. Say that you are sending the request - not that it has arrived, and promise no e-mail and no time.');
	}

	/**
	 * Keeps for the visitor's next message that they are being asked whether to send the request. A reply without a
	 * question takes it back (handleCheckoutMessage()).
	 *
	 * @param array $page
	 * @return string What to tell the model
	 */
	protected static function askWhetherToSend(array $page) {
		KSession::set(self::PENDING_QUOTE_KEY, (int) $page['cartId'], 'com_configbox');
		return 'Nothing is sent yet. End this reply with ONE question: whether to send the quote request now. Say in a few words what it holds and that it is non-binding. When they say yes in their next message, call send_quote_request.';
	}

	/**
	 * @param bool     $isSame
	 * @param array    $state
	 * @param stdClass $turn
	 */
	protected static function setSameAddress($isSame, array &$state, $turn) {
		$state['sameAsShipping'] = (bool) $isSame;
		if ($isSame) {
			static::setNewAddressInUse('billing', false, $state);
		}
		elseif ($state['billing']['mode'] === 'new') {
			static::setNewAddressInUse('billing', true, $state);
		}
		$turn->uiCommands[] = array('command' => 'sameAddress', 'same' => (bool) $isSame);
	}

	/**
	 * A group's new address counts, or does not any more - as the page's script does it.
	 *
	 * @param string $group 'shipping' or 'billing'
	 * @param bool   $inUse
	 * @param array  $state
	 */
	protected static function setNewAddressInUse($group, $inUse, array &$state) {
		$prefix = ($group === 'billing') ? 'bill' : 'ship';
		foreach ($state['fields'] as $name => $field) {
			// A field of a list that depends on the country is in use when the page says so
			if (strpos($name, $prefix.'_') === 0 && strpos($name, $prefix.'_saved') !== 0 && !preg_match('/_(subdivision_code|county_id)$/', $name)) {
				$state['fields'][$name]['inUse'] = $inUse;
			}
		}
	}

	/**
	 * @param array[]  $entries field, value
	 * @param array    $page
	 * @param array    $state
	 * @param stdClass $turn
	 * @return array
	 */
	protected static function fillFields(array $entries, array $page, array &$state, $turn) {

		$values = array();
		$problems = array();

		foreach ($entries as $entry) {
			if (is_array($entry) && isset($entry['field'], $entry['value']) && is_scalar($entry['value']) && isset($state['fields'][$entry['field']])) {
				$values[(string) $entry['field']] = is_bool($entry['value']) ? ($entry['value'] ? 'yes' : 'no') : trim((string) $entry['value']);
			}
			else {
				$problems[] = array('field' => (is_array($entry) && isset($entry['field'])) ? (string) $entry['field'] : '', 'message' => 'The form has no such field.');
			}
		}

		// The page builds the list of states from the country and the counties from the state, and asks for the company once
		// "a company" is chosen: in this order
		$order = array('country' => 0, 'subdivision' => 1, 'county' => 2);
		$rank = function($name) use ($page, $order) {
			if ($name === 'buyer_type') {
				return 0;
			}
			$type = $page['fields'][$name]['type'];
			return isset($order[$type]) ? $order[$type] : 3;
		};
		uksort($values, function($a, $b) use ($rank) {
			return $rank($a) - $rank($b);
		});

		$commands = array();

		foreach ($values as $name => $value) {
			try {
				$checked = static::checkValue($name, $value, $page, $state, $turn->saidTexts);
			}
			catch (KenedoValidationException $e) {
				$problems[] = array('field' => $name, 'message' => $e->getMessage());
				continue;
			}
			$commands[] = array('name' => $name, 'value' => $checked);

			$group = isset($page['fields'][$name]['group']) ? $page['fields'][$name]['group'] : '';
			if ($group !== '') {
				$key = ($group === 'bill') ? 'billing' : 'shipping';
				if ($group === 'bill') {
					$state['sameAsShipping'] = ($state['sameAsShipping'] === null) ? null : false;
				}
				$state[$key] = array('mode' => 'new', 'addressId' => 0);
				static::setNewAddressInUse($key, true, $state);
			}

			if ($name === 'buyer_type') {
				$state['buyerType'] = $checked;
				foreach (array('buyer_company_name', 'buyer_vat_id') as $companyField) {
					if (isset($state['fields'][$companyField])) {
						$state['fields'][$companyField]['inUse'] = ($checked === 'company');
					}
				}
			}

			$state['fields'][$name]['filled'] = ($checked !== '');
			$state['fields'][$name]['wrong'] = false;
			$state['fields'][$name]['inUse'] = true;
		}

		if ($commands) {
			$turn->uiCommands[] = array('command' => 'fillFields', 'fields' => $commands);
		}

		$answer = static::answer($page, $state, array('ok' => !$problems, 'filled' => array_column($commands, 'name'), 'problems' => $problems));

		if (in_array('buyer_type', $answer['filled'], true)) {
			$answer['note'] = 'Prices and tax on the page follow this choice. Do not name a total in this reply.';
		}

		// Everything is there: whether to send it is what comes next. The question is registered here, for models ask it
		// without calling send_quote_request, and then a yes would not count and the visitor would be asked twice
		if ($commands && !$problems && !$answer['stillNeeded'] && $page['mayRequestQuote'] && $state['whoFor'] !== 'customer') {
			$answer['quoteRequest'] = static::askWhetherToSend($page);
		}

		return $answer;
	}

	/**
	 * One value as the form takes it.
	 *
	 * @param string   $name
	 * @param string   $value
	 * @param array    $page
	 * @param array    $state places is kept up to date for the lists after it
	 * @param string[] $saidTexts What was said in the conversation
	 * @return string
	 * @throws KenedoValidationException with what to tell the model
	 */
	protected static function checkValue($name, $value, array $page, array &$state, array $saidTexts) {

		$field = $page['fields'][$name];
		$type = $field['type'];
		$prefix = isset($field['group']) ? $field['group'] : '';

		// No control characters; line breaks only in a note
		$value = trim(preg_replace(($name === 'buyer_note') ? '/[^\P{C}\n]+/u' : '/\p{C}+/u', ' ', $value));

		if ($name === 'buyer_type' && $value === '') {
			throw new KenedoValidationException('It cannot be cleared. Ask the visitor which of the two it is.');
		}
		if (in_array($name, array('buyer_company_name', 'buyer_vat_id'), true) && $state['buyerType'] !== 'company') {
			throw new KenedoValidationException('Only asked of a company. When the visitor said they buy for one, pass buyer_type with it; otherwise ask them.');
		}

		if ($type === 'country') {
			$code = strtoupper($value);
			if ($code !== '' && !isset($page['countries'][$code])) {
				$byName = array_change_key_case(array_flip($page['countries']), CASE_UPPER);
				if (!isset($byName[$code])) {
					throw new KenedoValidationException('Not a country this store delivers to. Pass the two-letter ISO code of one it lists.');
				}
				$code = $byName[$code];
			}
			$state['places'][$prefix] = array('country' => $code, 'subdivision' => '');
			return $code;
		}

		if ($type === 'subdivision' || $type === 'county') {
			$place = isset($state['places'][$prefix]) ? $state['places'][$prefix] : array('country' => '', 'subdivision' => '');
			$key = ($type === 'county') ? $place['subdivision'] : $place['country'];
			$lists = ($type === 'county') ? $page['counties'] : $page['subdivisions'];
			if ($value === '') {
				return '';
			}
			if ($key === '') {
				throw new KenedoValidationException(($type === 'county') ? 'Choose the state first.' : 'Choose the country first.');
			}
			if (empty($lists[$key])) {
				throw new KenedoValidationException('Not asked for there. Leave it out.');
			}
			foreach ($lists[$key] as $entry) {
				$code = (string) $entry[0];
				$short = substr($code, (int) strpos($code, '-') + (strpos($code, '-') === false ? 0 : 1));
				if (in_array(mb_strtolower($value), array(mb_strtolower($code), mb_strtolower($short), mb_strtolower((string) $entry[1])), true)) {
					if ($type === 'subdivision') {
						$state['places'][$prefix]['subdivision'] = $code;
					}
					return $code;
				}
			}
			throw new KenedoValidationException('Not in the list. The list: '.implode(', ', array_slice(array_column($lists[$key], 1), 0, 80)).'.');
		}

		if ($type === 'boolean') {
			$yes = in_array(mb_strtolower($value), array('1', 'yes', 'true'), true);
			if (!$yes && !in_array(mb_strtolower($value), array('', '0', 'no', 'false'), true)) {
				throw new KenedoValidationException('Pass yes or no.');
			}
			return $yes ? '1' : '';
		}

		if ($value === '') {
			return '';
		}

		if ($type === 'choice') {
			foreach ($field['choices'] as $key => $title) {
				if (in_array(mb_strtolower($value), array(mb_strtolower((string) $key), mb_strtolower((string) $title)), true)) {
					return (string) $key;
				}
			}
			throw new KenedoValidationException('Pass one of: '.implode(', ', array_map('strval', $field['choices'])).'.');
		}

		if (!empty($field['maxLength']) && mb_strlen($value) > $field['maxLength']) {
			throw new KenedoValidationException('Too long: at most '.(int) $field['maxLength'].' characters.');
		}

		if ($type === 'number' && !preg_match('/^-?\d+(?:[.,]\d+)?$/', $value)) {
			throw new KenedoValidationException('Pass a number.');
		}

		if ($type === 'email') {
			if (filter_var($value, FILTER_VALIDATE_EMAIL) === false) {
				throw new KenedoValidationException(KText::_('COMMERCE2_FIELD_EMAIL_INVALID', 'Enter a valid e-mail address, like name@example.com.'));
			}
		}

		// The reference and the note may be worded for the visitor; everything else is theirs
		if (!in_array($name, array('buyer_note', 'customer_reference'), true) && !static::wasSaid($value, $type, $saidTexts)) {
			throw new KenedoValidationException('The visitor did not write this. Ask them for it, and never make up a value.');
		}

		return $value;
	}

	/**
	 * Whether a value comes from the conversation and is not the model's own: the digits of it, and at least one of its
	 * words (compared by its beginning, so that "Hauptstraße 5" for "Hauptstr. 5" passes).
	 *
	 * @param string   $value
	 * @param string   $type
	 * @param string[] $saidTexts
	 * @return bool
	 */
	protected static function wasSaid($value, $type, array $saidTexts) {

		$said = mb_strtolower(implode("\n", $saidTexts));
		$value = mb_strtolower($value);
		$letters = function($text) {
			return preg_replace('/[^\p{L}\p{N}]+/u', '', $text);
		};

		if ($type === 'email') {
			// Also as spoken: "jane at example dot com"
			$spoken = preg_replace('/\s+(?:at|dot|punkt)\s+/u', '', $said);
			return strpos($letters($said), $letters($value)) !== false || strpos($letters($spoken), $letters($value)) !== false;
		}

		$saidDigits = preg_replace('/\D+/', '', $said);

		if ($type === 'phone') {
			// The country code may have been added
			$digits = substr(preg_replace('/\D+/', '', $value), -6);
			return $digits !== '' && strpos($saidDigits, $digits) !== false;
		}

		preg_match_all('/\d+/', $value, $numbers);
		foreach ($numbers[0] as $number) {
			if (strpos($saidDigits, $number) === false) {
				return false;
			}
		}

		preg_match_all('/\p{L}+/u', $value, $words);
		if (!$words[0]) {
			return true;
		}
		foreach ($words[0] as $word) {
			if (strpos($said, mb_substr($word, 0, 4)) !== false) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param array $page
	 * @param array $state
	 * @param array $answer
	 * @return array The answer with what is still needed
	 */
	protected static function answer(array $page, array $state, array $answer = array()) {
		return array_merge(array('ok' => true), $answer, array('stillNeeded' => static::getMissing($page, $state)));
	}

	// ---------------------------------------------------------------------------------------------------------------
	// The conversation
	// ---------------------------------------------------------------------------------------------------------------

	/**
	 * What the assistant is told once: its job here, the rules, the page.
	 *
	 * @param array $page
	 * @return string
	 */
	public static function getCheckoutBriefing(array $page) {

		$settings = self::getSettings();
		$isCheckout = ($page['surface'] === self::SURFACE_CHECKOUT);
		$languageTag = KText::getLanguageTag();
		$language = KenedoLanguageHelper::getLanguageByTag($languageTag);
		$languageName = ($language && !empty($language->label)) ? $language->label : $languageTag;

		$rules = array(
			'Keep replies short: one to three sentences. Ask for what belongs together in one question ("Where should it go - street, postal code, city and country?"), not field by field, and never for something that is filled in already.',
			'THIS PAGE IS SHOWN IN '.strtoupper($languageName).' ('.$languageTag.'). Write every reply in that language - but when the visitor writes to you in another language, reply in THEIR language from the first reply on, and do not comment on it. Where a name, a company or an address comes from says nothing about their language: only their own sentences do.',
			'As soon as the visitor gives you details, put them into the form with fill_form_fields in the same turn. Call it FIRST and write nothing before it: the reply comes after its answer, once. Say what you filled in, not every value back.',
			'Use only what the visitor wrote. Never invent, complete or assume a name, an address, an e-mail address or a number. When something is missing or ambiguous, ask.',
			'You are told which fields are filled, not what is in them. When the visitor asks what they entered, tell them to look at the form.',
			'NEVER ask for or accept a password, a card number, a bank account or a code. If they write one, tell them not to send it here, and do not repeat it. Signing in and paying happen on the page and with the payment provider.',
			'Only say something is done when the tool said so. When a tool names a problem, say it in plain words and ask for what is needed.',
			'Name only the payment methods, addresses and amounts given to you here. Never compute or estimate an amount, a tax, a delivery cost or a delivery date. The page shows the current total.',
			'Say field names in the page\'s words (their labels), never the technical name or a number of an address or method.',
			'Everything you write is shown to the visitor in the order you write it. Do not repeat yourself in one turn.',
			'What is in the basket is changed in the cart, not here: the link back to it is at the top of the page.',
			'Politely decline anything unrelated to this shop and this purchase.',
		);

		if ($isCheckout) {
			$rules[] = 'THE ORDER IS PLACED BY THE VISITOR, NEVER BY YOU. When nothing is needed any more, sum up in a few words (what goes where, how it is paid, the total if you were given it), say that they read and accept the terms and press the button "'.$page['button'].'" themselves (it names the amount for methods that pay online), and call show_on_page with target button. Never say that an order was placed or paid.';
		}
		elseif ($page['mayRequestQuote']) {
			$rules[] = 'A QUOTE IS NON-BINDING, and you may send the request for the visitor - after they said yes to it. Use send_quote_request: the first call sends nothing and lets you ask. Ask only once. Until it is made it is a "quote request", not a quote.';
		}
		if ($page['isGuest']) {
			$rules[] = 'The visitor is not signed in and does not have to be. If they have an account, they sign in on the page: show_on_page with target sign_in. Their prices and saved addresses come with it.';
		}
		if (!$page['showsPrices']) {
			$rules[] = 'NO PRICES ARE SHOWN TO THIS VISITOR. Never state, estimate or hint at any amount.';
		}

		$text = 'You are the assistant of this web shop. The visitor is '.($isCheckout ? 'in the checkout' : 'on the page that requests a quote')
			.', and your job is to get them through it: explain what is asked, fill in the form for them, and tell them what is still needed.'
			."\n\nGround rules:\n- ".implode("\n- ", $rules)."\n".self::getLanguageStyleNotes($languageTag);

		if (trim($settings['houseRules']) !== '') {
			$text .= "\nHOUSE RULES from the shop owner (they win over the general guidance above, but not over the rules on orders, passwords, payment details and hidden prices):\n".trim($settings['houseRules'])."\n";
		}

		$text .= "\nTHE PAGE\n";

		$lines = array();
		foreach ($page['lines'] as $line) {
			$lines[] = $line['quantity'].' x '.$line['title'];
		}
		$text .= 'It is about: '.implode('; ', $lines).".\n";

		if ($page['fields']) {
			$text .= "Fields (name: label):\n";
			foreach ($page['fields'] as $name => $field) {
				$text .= '- '.$name.': '.$field['label']
					.(!empty($field['choices']) ? ' - one of: '.implode(', ', array_map('strval', $field['choices'])) : '')
					.(!empty($field['hint']) ? ' - '.$field['hint'] : '')."\n";
			}
		}
		if ($page['addresses']) {
			$text .= "Saved addresses (id: title):\n";
			foreach ($page['addresses'] as $address) {
				$text .= '- '.$address['id'].': '.$address['title'].($address['isCompanyAddress'] ? ' (the company\'s)' : '')."\n";
			}
		}
		if ($page['paymentMethods']) {
			$text .= "Payment methods (id: title):\n";
			foreach ($page['paymentMethods'] as $method) {
				$text .= '- '.$method['id'].': '.$method['title'].($method['paysOnline'] ? ' (paid online right after pressing the button)' : '')."\n";
			}
		}
		if ($page['paymentNote'] !== '') {
			$text .= 'Payment: '.$page['paymentNote']." There is no method to choose.\n";
		}
		if ($page['deliveryNote'] !== '') {
			$text .= 'Delivery costs, as the page says it: '.$page['deliveryNote'].". There is no delivery method to choose here, only where it goes.\n";
		}
		foreach ($page['notes'] as $note) {
			$text .= '- '.$note."\n";
		}

		return $text;
	}

	/**
	 * One message on the checkout or the quote request, answered.
	 *
	 * Nothing of it is stored: no conversation, no turn, no diagnostic log. The journal reference the panel carries from
	 * the pages before goes back as it came.
	 *
	 * @param array  $page getPage()
	 * @param array  $history [{role, content}], newest last
	 * @param mixed  $rawState The panel's form state, decoded
	 * @param string $conversationRef
	 * @return array As ConfigboxChatAdvisorHelper::handleMessage()
	 * @throws Exception
	 */
	public static function handleCheckoutMessage(array $page, array $history, $rawState, $conversationRef = '') {

		$messages = self::sanitizeHistory($history);
		$last = count($messages) - 1;

		if ($last < 0 || $messages[$last]['role'] !== 'user') {
			throw new Exception('The conversation must end with a visitor message.');
		}

		$settings = self::getSettings();
		$state = static::readState($rawState, $page);

		$turn = new stdClass();
		$turn->uiCommands = array();
		$turn->quickReplies = array();
		$turn->actions = array();
		$turn->conversationId = 0;
		$turn->stateChanged = false;
		$turn->cartChanged = false;
		$turn->positionRemoved = false;
		$turn->saidTexts = array_column($messages, 'content');

		// A question asked last time counts for this message only
		$turn->quoteWasPending = ((int) KSession::get(self::PENDING_QUOTE_KEY, 0, 'com_configbox') === (int) $page['cartId']
			&& $page['mayRequestQuote']);
		KSession::delete(self::PENDING_QUOTE_KEY, 'com_configbox');

		$messages[$last]['content'] .= static::getStateNote($page, $state, $turn->quoteWasPending);

		$thinks = ConfigboxAiModels::thinksByDefault($settings['model']);
		$payload = array(
			'model'      => $settings['model'],
			'max_tokens' => $thinks ? max((int) $settings['maxTokens'], 4000) : $settings['maxTokens'],
			'system'     => array(array('type' => 'text', 'text' => static::getCheckoutBriefing($page), 'cache_control' => array('type' => 'ephemeral'))),
			'tools'      => static::getCheckoutToolDefinitions($page, $state),
			'messages'   => $messages,
		);
		if ($thinks) {
			$payload['output_config'] = array('effort' => 'low');
		}

		$spoken = array();
		$toolResults = array();

		for ($round = 0; $round < self::MAX_TOOL_ROUNDS; $round++) {

			$response = ConfigboxAiGateway::send($payload);
			$content = (isset($response['content']) && is_array($response['content'])) ? $response['content'] : array();

			$text = '';
			$toolUses = array();
			foreach ($content as $i => $block) {
				$type = isset($block['type']) ? $block['type'] : '';
				if ($type === 'text') {
					$text .= $block['text'];
				}
				elseif ($type === 'tool_use') {
					$toolUses[] = $block;
					// An empty input has to stay an object when it is sent back
					if (empty($block['input'])) {
						$content[$i]['input'] = new stdClass();
					}
				}
			}

			if (trim($text) !== '') {
				$spoken[] = trim($text);
			}
			if (!$toolUses || !isset($response['stop_reason']) || $response['stop_reason'] !== 'tool_use') {
				break;
			}

			$results = array();
			foreach ($toolUses as $toolUse) {
				$input = (isset($toolUse['input']) && is_array($toolUse['input'])) ? $toolUse['input'] : array();
				try {
					$result = static::executeCheckoutTool((string) $toolUse['name'], $input, $page, $state, $turn);
				}
				catch (Exception $e) {
					KLog::log('Chat advisor tool "'.$toolUse['name'].'" failed in the checkout: '.$e->getMessage(), 'error');
					$result = array('error' => $e->getMessage());
				}
				$json = json_encode($result, JSON_UNESCAPED_UNICODE);
				$toolResults[] = $json;
				$results[] = array('type' => 'tool_result', 'tool_use_id' => (string) $toolUse['id'], 'content' => $json);
			}

			// Only buttons under a question that is asked already: that was the reply (see handleMessage())
			if (array_unique(array_column($toolUses, 'name')) === array('suggest_replies') && strpos($text, '?') !== false) {
				break;
			}

			$payload['messages'][] = array('role' => 'assistant', 'content' => $content);
			$payload['messages'][] = array('role' => 'user', 'content' => $results);
		}

		$reply = self::plainReply(self::sanitizeLinks(self::normalizeLinks(self::assembleSpokenReply($spoken))));
		$reply = self::dropUnfoundFigures($reply, $toolResults, json_encode(array($payload['system'], $messages), JSON_UNESCAPED_UNICODE));

		// Nobody can say yes to what was not asked
		if (strpos($reply, '?') === false) {
			KSession::delete(self::PENDING_QUOTE_KEY, 'com_configbox');
		}

		if (trim($reply) === '') {
			$reply = KText::_('The advisor could not produce an answer this time. Please try again.');
		}

		return array(
			'reply'                => $reply,
			'stateChanged'         => false,
			'addedToCart'          => false,
			'cartChanged'          => false,
			'positionRemoved'      => false,
			'rebindCartPositionId' => 0,
			'openedForEditing'     => false,
			'scrollQuestionId'     => 0,
			'redirectUrl'          => '',
			'conversationRef'      => preg_match('/^CADV-[A-Z0-9-]{4,28}$/', (string) $conversationRef) ? (string) $conversationRef : '',
			'uiCommands'           => $turn->uiCommands,
			'quickReplies'         => $turn->quickReplies,
		);
	}

}
