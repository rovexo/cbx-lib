<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxCommerce2CustomerArea — the storefront area of a customer who buys for themselves, and the
 * request for a company account.
 *
 * THE AREA is one page (`view=commerce2customer`) with tabs: overview, quotes, orders, approvals,
 * addresses, company. It is for everybody who is signed in and does not work for a sales partner -
 * a private person sees their own quotes, orders and addresses; somebody of a company that buys for
 * itself also sees their colleagues' documents, what waits for their approval, and the company.
 * A sales partner's people have the partner area instead (ConfigboxCommerce2Partner).
 *
 * Its addresses are words, in the visitor's language, from the one word map every area reads
 * (ConfigboxCommerce2Partner::PATH_WORDS): /customer-area/quotes/12, /kundenbereich/angebote/12/pdf.
 *
 * THE COMPANY ACCOUNT is what turns a person into a member of a buying company
 * (ConfigboxCommerce2Mandate). How a customer gets one is the store's setting `company_accounts_mode`:
 *
 *   open     (the default) anybody signed in sets one up at once and administers it - how it was
 *            before the setting existed.
 *   request  the company page is an application. Sending it files an account request - a
 *            `cbx_company_user` row with `request_type` = direct_customer, waiting - in the same
 *            back-office queue the sales partner requests wait in. The store approves it (which
 *            makes the company, or puts the person into one it keeps already) or declines it with a
 *            note. Until then there is no company: the person orders as a private person, as ever.
 *
 * A visitor can apply too: the request page (`view=commerce2customerrequest`) takes a name, an e-mail
 * address and a password along with the application, creates the shop account, signs them in and
 * files the request - exactly what the sales partner request page does.
 *
 * Told about it: the store (the recipients of `company_request_notify_emails`, else the sales
 * partner recipients), and the applicant - received, approved, declined
 * (ConfigboxCommerce2CustomerMail). Webhooks: `customer.applied`, `customer.decided`.
 *
 * @see ConfigboxControllerCommerce2customer
 * @see docs/technical/com_configbox_customer_area_and_company_requests.md
 */
class ConfigboxCommerce2CustomerArea {

	const MODE_OPEN = 'open';
	const MODE_REQUEST = 'request';

	/** The value of `cbx_company_user.request_type` for the requests filed here. */
	const REQUEST_TYPE = 'direct_customer';

	/** The tabs of the area, in order - the logical names; labels come from getTabs(). */
	const TABS = array('overview', 'quotes', 'orders', 'savedcarts', 'approvals', 'addresses', 'company', 'agents', 'security');

	// ================================================================================================
	// The setting
	// ================================================================================================

	/**
	 * Whether this store sells to direct customers - people and companies who buy for themselves, not
	 * through a sales partner. On by default; switched off in Settings > Direct customers
	 * (`customers_enabled`), for a store that sells through its sales partners only.
	 *
	 * Off means, and only means: nobody is offered a company account any more - the request page, the
	 * request and set-up forms, the storefront tool and the "Open a customer account" link on the
	 * sign-in page are gone, and the direct-customer settings hide. Nobody is locked out: signed-in
	 * customers keep their area with their quotes and orders, members keep their company, a request
	 * that waits can still be decided, and the shop's own registration stays as it is.
	 *
	 * @return bool
	 */
	public static function isEnabled() {
		return ConfigboxCommerce2Settings::get('customers_enabled', '1') !== '0';
	}

	/**
	 * @return bool Whether a customer can get a company account here now - set one up or ask for one.
	 */
	public static function offersCompanyAccounts() {
		return ConfigboxCommerce2Settings::isEnabled() && self::isEnabled();
	}

	/**
	 * @return string[] mode => label, for the settings field
	 */
	public static function getModes() {
		return array(
			self::MODE_OPEN    => KText::_('COMMERCE2_COMPANY_MODE_OPEN', 'Open to everyone - a customer sets up the company account themselves'),
			self::MODE_REQUEST => KText::_('COMMERCE2_COMPANY_MODE_REQUEST', 'On request - a customer applies and you approve'),
		);
	}

	/**
	 * @return string open | request - how a customer gets a company account
	 */
	public static function getCompanyAccountMode() {
		return (ConfigboxCommerce2Settings::get('company_accounts_mode', self::MODE_OPEN) === self::MODE_REQUEST) ? self::MODE_REQUEST : self::MODE_OPEN;
	}

	/**
	 * @return bool Whether a company account has to be asked for
	 */
	public static function isOnRequest() {
		return ConfigboxCommerce2Settings::isEnabled() && self::getCompanyAccountMode() === self::MODE_REQUEST;
	}

	/**
	 * @return string[] Who is told about a new request for a company account: the addresses the store
	 *                  named for it, else the ones told about sales partner requests.
	 */
	public static function getNotifyAddresses() {
		// The people named for company account requests, else those named for every kind (ConfigboxApprovalRecipients).
		return ConfigboxApprovalRecipients::getAddresses(ConfigboxApprovals::TYPE_DIRECT_CUSTOMER);
	}

	// ================================================================================================
	// Links
	// ================================================================================================

	/**
	 * The area's link, before routing. See ConfigboxControllerCommerce2customer::getUrlSegments() for
	 * how the parameters become the words of the address.
	 *
	 * @param string $tab    quotes | orders | approvals | addresses | company | '' for the overview
	 * @param array  $params Further parameters: quote_id, order_id, address_id, act, filters, page
	 * @return string
	 */
	public static function getAreaLink($tab = '', array $params = array()) {

		$link = 'index.php?option=com_configbox&view=commerce2customer'.(($tab !== '' && $tab !== 'overview') ? '&tab='.rawurlencode($tab) : '');

		foreach ($params as $key => $value) {
			// A link in a link: the router hands its ? and & on undecoded, so it travels as base64url
			if ($key === 'return_to') {
				$value = self::encodeReturnLink((string) $value);
			}
			$link .= '&'.rawurlencode($key).'='.rawurlencode((string) $value);
		}

		return $link;
	}

	/**
	 * @param string $link A link before routing
	 * @return string The same as a URL-safe word (base64url), as `return_to` carries it
	 */
	public static function encodeReturnLink($link) {
		return rtrim(strtr(base64_encode((string) $link), '+/', '-_'), '=');
	}

	/**
	 * Where "Add an address" and "Manage addresses" lead: the customer area's Addresses tab, with the form open, and
	 * back to this page after saving (return_to; the new address is chosen then). A sales partner's people have no
	 * address book in their area and keep the address page of the checkout (commerce2addresses).
	 *
	 * @param int    $cartId
	 * @param string $way The way out of the cart it leads back to (ConfigboxStepAddresses::WAY_QUOTE, WAY_CHECKOUT)
	 * @return string The link before routing
	 */
	public static function getAddAddressLink($cartId, $way = '') {

		if (self::isCurrentUserInArea()) {
			return self::getAreaLink('addresses', array(
				'act'       => 'new',
				'return_to' => ConfigboxStepAddresses::getExitLink($cartId, $way),
			));
		}

		return ConfigboxStepAddresses::getAddressesLink($cartId, $way);
	}

	/**
	 * Where the Addresses tab leads back to after an address was added: the request's `return_to`, a link of
	 * this component before routing (index.php?option=com_configbox&...) - so it stays on this site. The cart
	 * exit's "Add an address" sends its own link; the new address's id is added to it on the way back
	 * (address_id). Anything else is ignored.
	 *
	 * @return string The link before routing, '' when there is none or it is not one of ours
	 */
	public static function getReturnLink() {

		$link = trim(KRequest::getString('return_to', ''));

		// Carried as base64url (getAreaLink()); a plain link of ours is taken as well
		if ($link !== '' && strpos($link, 'index.php') !== 0) {
			$decoded = base64_decode(strtr($link, '-_', '+/'), true);
			$link = ($decoded === false) ? '' : trim($decoded);
		}

		if (preg_match('/^index\.php\?option=com_configbox(&[A-Za-z0-9_\-]+=[A-Za-z0-9_\-.%]*)*$/', $link) !== 1) {
			return '';
		}

		return $link;
	}

	/**
	 * @return string The link of the page a company account is asked for on, before routing
	 */
	public static function getRequestLink() {
		return 'index.php?option=com_configbox&view=commerce2customerrequest';
	}

	/**
	 * @return bool Whether the signed-in person's quote and order pages live inside the customer area:
	 *              everybody who is signed in and is not one of a sales partner's people.
	 */
	public static function isCurrentUserInArea() {

		if (ConfigboxCommerce2Settings::isEnabled() == false || KenedoPlatform::p()->isLoggedIn() == false) {
			return false;
		}

		// Links built in the back office (a mail sent from there) are not this person's own.
		if (KenedoPlatform::p()->isAdminArea()) {
			return false;
		}

		if (ConfigboxCommerce2Partner::isCurrentUserInArea()) {
			return false;
		}

		// Every signed-in customer has the area - also one who never bought anything and so has no
		// party record yet (the area opens for them all the same). Asking for the record here sent
		// exactly those people to the old pages instead of the area's tabs.
		return true;
	}

	/**
	 * @return string The address of the product list "Configure a product" leads to: the shop's
	 *                "continue shopping" list (Settings, Checkout), else the list the store chose for
	 *                the sales partner area; '' when it chose neither (no button then).
	 */
	public static function getProductListUrl() {

		// The host has the product pages (Magento): there is no list to choose, the shop's start page it is.
		if (KenedoPlatform::p()->hostOwnsProductPages()) {
			return ConfigboxStorefrontCatalogHelper::getProductListUrl(0, false);
		}

		$listId = (int) CbSettings::getInstance()->get('continue_list_id');

		if (!$listId) {
			$listId = (int) ConfigboxCommerce2Partner::getAreaProductListId();
		}

		if (!$listId) {
			return '';
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id` FROM `#__configbox_lists` WHERE `id` = ".$listId." AND `published` = '1'");

		if (!(int) $db->loadResult()) {
			return '';
		}

		return ConfigboxStorefrontCatalogHelper::getProductListUrl($listId, false);
	}

	/**
	 * @return string[] tab => label
	 */
	public static function getTabs() {
		$tabs = array(
			'overview'  => KText::_('COMMERCE2_PARTNER_TAB_OVERVIEW', 'Overview'),
			'quotes'    => KText::_('COMMERCE2_PARTNER_TAB_QUOTES', 'Quotes'),
			'orders'    => KText::_('COMMERCE2_PARTNER_TAB_ORDERS', 'Orders'),
			'savedcarts' => KText::_('SAVED_CARTS_TAB', 'Saved carts'),
			'approvals' => KText::_('COMMERCE2_CUSTOMER_TAB_APPROVALS', 'Approvals'),
			'addresses' => KText::_('COMMERCE2_CUSTOMER_TAB_ADDRESSES', 'Addresses'),
			'company'   => KText::_('COMMERCE2_PARTNER_TAB_COMPANY', 'Company'),
		) + (ConfigboxLicense::has(ConfigboxLicense::ADDON_AI)
			// What AI agents did for the account - the `ai` add-on (B9); without it, like the agents.
			? array('activity' => KText::_('AGENTLOG_TITLE', 'Agent activity'))
			: array()
		) + (ConfigboxAgentAccess::isSwitchedOn()
			// "AI agents": how to let an assistant work with this account (ConfigboxViewAgentaccess
			// holds the content). Not there where the store closed the door to customers' assistants.
			? array('agents' => KText::_('AGENT_PAGE_TITLE', 'AI agents'))
			: array())
			// "Account security": password, authenticator app, backup codes, passkeys (ConfigboxViewAccountsecurity).
			+ (ConfigboxAccountSecurity::isAvailable() ? array('security' => KText::_('ACCOUNT_TAB_TITLE', 'Account')) : array());

		// Only where this person may save carts, or has saved one
		if (ConfigboxSavedCarts::isOffered() == false) {
			unset($tabs['savedcarts']);
		}

		return $tabs;
	}

	/**
	 * The tabs one person has. Approvals are what a company account brings. Company is there for a member of one, where
	 * the store offers company accounts, and for somebody whose request is waiting or was answered.
	 *
	 * @param bool   $isMember
	 * @param string $companyState getStateForParty()
	 * @return string[] tab => label
	 */
	public static function getTabsOf($isMember, $companyState) {

		$tabs = self::getTabs();

		if (!$isMember) {
			unset($tabs['approvals']);
			if (self::isEnabled() == false && !in_array($companyState, array('pending', 'rejected'), true)) {
				unset($tabs['company']);
			}
		}

		return $tabs;
	}

	// ================================================================================================
	// Where a person stands
	// ================================================================================================

	/**
	 * Where a person stands with a company account:
	 *   member    belongs to a company that buys for itself
	 *   partner   works for a sales partner - company accounts are not for them
	 *   pending   asked for a company account, the store has not decided
	 *   rejected  the store declined
	 *   none      none of it
	 *
	 * @param int $personPartyId
	 * @return string
	 */
	public static function getStateForParty($personPartyId) {

		$personPartyId = (int) $personPartyId;

		if ($personPartyId === 0) {
			return 'none';
		}

		if (ConfigboxCommerce2Mandate::getMembership($personPartyId)) {
			return 'member';
		}

		if (ConfigboxCommerce2Partner::getPartnerForParty($personPartyId)) {
			return 'partner';
		}

		$request = self::getRequest($personPartyId);

		if ($request && in_array($request->status, array(ConfigboxCommerce2Partner::STATUS_PENDING, ConfigboxCommerce2Partner::STATUS_REJECTED), true)) {
			return (string) $request->status;
		}

		return 'none';
	}

	/**
	 * A person's request for a company account - waiting, declined or approved.
	 *
	 * @param int $personPartyId
	 * @return object|null The `cbx_company_user` row as ConfigboxCommerce2Partner::getEmployee() gives it
	 *                     (with `info`, `display_name`, `email`); null when they never asked for one.
	 */
	public static function getRequest($personPartyId) {

		$row = ConfigboxCommerce2Partner::getEmployee((int) $personPartyId);

		return ($row && self::isCompanyRequest($row)) ? $row : null;
	}

	/**
	 * @param object $row A `cbx_company_user` row
	 * @return bool Whether it is a request for a company account (and not for a sales partner account)
	 */
	public static function isCompanyRequest($row) {
		return ($row && isset($row->request_type) && $row->request_type === self::REQUEST_TYPE);
	}

	/**
	 * @return int How many requests for a company account wait for the store's decision
	 */
	public static function countPendingRequests() {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT COUNT(*) FROM `#__cbx_company_user` WHERE `status` = 'pending' AND `request_type` = :type", array('type' => self::REQUEST_TYPE));

		return (int) $db->loadResult();
	}

	/**
	 * @return bool Whether the back office has company account requests to show: the store takes them,
	 *              or some still wait from when it did.
	 */
	public static function hasQueue() {

		if (ConfigboxCommerce2Settings::isEnabled() == false) {
			return false;
		}

		// Requests are taken while the store sells to direct customers on request; one that waits from
		// before is decided all the same.
		return ((self::isOnRequest() && self::isEnabled()) || self::countPendingRequests() > 0);
	}

	/**
	 * @return bool Whether the back office shows the Account requests screen at all - for sales
	 *              partner requests, for company account requests, or both.
	 */
	public static function queueIsOpen() {

		foreach (self::getRequestTypeRegistry() as $definition) {
			if ($definition['open']) {
				return true;
			}
		}

		return false;
	}

	/**
	 * THE kinds of request the Account requests screen shows, in the order of its filter. Everything
	 * that differs per kind is said here, so a further kind is one more entry (and its card template)
	 * and no branch anywhere else:
	 *
	 *   label        what one request is called (the badge on its card and on the dashboard)
	 *   labelPlural  the filter's button
	 *   badgeClass   the badge's Bootstrap class
	 *   card         the template in views/companies/tmpl that shows one request (a part, so the
	 *                customization folder can override it)
	 *   open         whether requests of this kind are shown (the store takes them, or some still wait)
	 *   managerSees  whether a regional sales manager sees them - only what belongs to their partners
	 *   emptyText    what the screen says when it is narrowed to this kind and nobody waits
	 *   findSimilar  callable(company name) => the store's companies that sound alike; null where a
	 *                request names no company to match
	 *   pending      optional callable() => the waiting requests of a kind that keeps them in a table
	 *                of its own (rows shaped like the others: id, request_type, display_name, email,
	 *                company_name, requested_at, created_at, info, similar)
	 *
	 * A row of `cbx_company_user` says its kind in `request_type`; see getRequestTypeDefinition().
	 *
	 * @return array[] request type => definition
	 */
	public static function getRequestTypeRegistry() {
		return array(
			ConfigboxCommerce2Company::TYPE_SALES_PARTNER => array(
				'label'       => KText::_('COMMERCE2_REQUEST_TYPE_PARTNER', 'Sales partner'),
				'labelPlural' => KText::_('COMMERCE2_MENU_SALES_PARTNERS', 'Sales partners'),
				'badgeClass'  => 'text-bg-info',
				'card'        => 'partnerrequest',
				'open'        => ConfigboxCommerce2Partner::isEnabled(),
				'managerSees' => true,
				'emptyText'   => KText::_('COMMERCE2_PARTNER_REQUESTS_EMPTY', 'Nobody is waiting for a sales partner account. New requests show up here.'),
				'findSimilar' => array('ConfigboxCommerce2Partner', 'findSimilar'),
			),
			self::REQUEST_TYPE => array(
				'label'       => KText::_('COMMERCE2_REQUEST_TYPE_DIRECT', 'Direct customer'),
				'labelPlural' => KText::_('COMMERCE2_REQUEST_TYPE_DIRECT_PLURAL', 'Direct customers'),
				'badgeClass'  => 'text-bg-secondary',
				'card'        => 'companyrequest',
				'open'        => self::hasQueue(),
				'managerSees' => false,
				'emptyText'   => KText::_('COMMERCE2_CUSTOMER_REQUESTS_EMPTY', 'Nobody is waiting for a company account. New requests show up here.'),
				'findSimilar' => array('ConfigboxCommerce2CustomerArea', 'findSimilar'),
			),
			// A customer asking to use an AI agent. It is about an account, not about a company, so
			// it has its own table (cbx_agent_request) and brings its rows itself.
			ConfigboxAgentAccess::REQUEST_TYPE => array(
				'label'       => KText::_('AGENT_REQUESTS_TITLE', 'AI agent use'),
				'labelPlural' => KText::_('AGENT_REQUESTS_TITLE', 'AI agent use'),
				'badgeClass'  => 'text-bg-warning',
				'card'        => 'agentrequest',
				'open'        => ConfigboxAgentAccess::hasQueue(),
				// Where the store lets the regional sales managers decide them: theirs (getPendingRequests()).
				'managerSees' => ConfigboxAgentAccess::managersDecide(),
				'emptyText'   => KText::_('AGENT_REQUESTS_EMPTY', 'Nobody is waiting for AI agent use. New requests show up here.'),
				'findSimilar' => null,
				'pending'     => array('ConfigboxAgentAccess', 'getQueueRows'),
			),
			// A company (or a customer) asking for an access for its purchasing or ERP system. Its own
			// table (cbx_machine_access) - the request and the access are one row.
			ConfigboxMachineAccess::REQUEST_TYPE => array(
				'label'       => KText::_('MACHINE_ACCESS_REQUESTS_TITLE', 'System access'),
				'labelPlural' => KText::_('MACHINE_ACCESS_REQUESTS_TITLE_PLURAL', 'System accesses'),
				'badgeClass'  => 'text-bg-primary',
				'card'        => 'machinerequest',
				'open'        => ConfigboxMachineAccess::hasQueue(),
				'managerSees' => (method_exists('ConfigboxAgentAccess', 'managersDecide') && ConfigboxAgentAccess::managersDecide()),
				'emptyText'   => KText::_('MACHINE_ACCESS_REQUESTS_EMPTY', 'Nobody is waiting for a system access. New requests show up here.'),
				'findSimilar' => null,
				'pending'     => array('ConfigboxMachineAccess', 'getQueueRows'),
			),
			// A sales partner or a direct customer's company account asking to change its company
			// details (ConfigboxCommerce2CompanyChange). Decided in the company's form; the card says
			// what was asked and leads there.
			ConfigboxCommerce2CompanyChange::REQUEST_TYPE => array(
				'label'       => KText::_('COMPANY_CHANGE_REQUEST_TYPE', 'Company details change'),
				'labelPlural' => KText::_('COMPANY_CHANGE_REQUEST_TYPE_PLURAL', 'Company details changes'),
				'badgeClass'  => 'text-bg-primary',
				'card'        => 'changerequest',
				'open'        => (ConfigboxCommerce2Partner::isEnabled() || self::isEnabled()),
				'managerSees' => true,
				'emptyText'   => self::isEnabled()
					? KText::_('COMPANY_CHANGE_REQUESTS_EMPTY_ANY', 'No company waits for a change of its details. New requests show up here.')
					: KText::_('COMPANY_CHANGE_REQUESTS_EMPTY', 'No sales partner waits for a change of its company details. New requests show up here.'),
				'findSimilar' => null,
				'pending'     => array('ConfigboxCommerce2CompanyChange', 'getQueueRows'),
			),
		);
	}

	/**
	 * @param object $row A `cbx_company_user` row
	 * @return string Its kind: a key of getRequestTypeRegistry() (rows from before there were kinds are sales partner requests)
	 */
	public static function getRequestTypeOf($row) {

		$type = ($row && isset($row->request_type)) ? (string) $row->request_type : '';
		$registry = self::getRequestTypeRegistry();

		return isset($registry[$type]) ? $type : ConfigboxCommerce2Company::TYPE_SALES_PARTNER;
	}

	/**
	 * @param object $row A `cbx_company_user` row
	 * @return array Its kind's entry of getRequestTypeRegistry()
	 */
	public static function getRequestTypeDefinition($row) {
		$registry = self::getRequestTypeRegistry();
		return $registry[self::getRequestTypeOf($row)];
	}

	/**
	 * @return string[] request type => what the back office calls one request of it
	 */
	public static function getRequestTypes() {
		$types = array();
		foreach (self::getRequestTypeRegistry() as $type => $definition) {
			$types[$type] = $definition['label'];
		}
		return $types;
	}

	/**
	 * The requests that wait for the store's decision, of both kinds, the oldest first. Sales partner
	 * requests are left out while sales partners are switched off.
	 *
	 * @param string $type '' for all, or sales_partner | direct_customer
	 * @return object[] `cbx_company_user` rows as ConfigboxCommerce2Partner::getPendingEmployees() gives them
	 */
	public static function getPendingForQueue($type = '') {

		$registry = self::getRequestTypeRegistry();
		// A regional sales manager decides on what belongs to their sales partners, nothing else.
		$restricted = ConfigboxCommerce2ManagerScope::isRestricted();
		$out = array();

		foreach (ConfigboxCommerce2Partner::getPendingEmployees() as $row) {

			$rowType = self::getRequestTypeOf($row);

			if ($registry[$rowType]['open'] == false || ($restricted && $registry[$rowType]['managerSees'] == false)) {
				continue;
			}

			if ($type !== '' && $type !== $rowType) {
				continue;
			}

			$row->request_type = $rowType;
			$out[] = $row;
		}

		// The kinds that keep their requests in a table of their own.
		foreach ($registry as $ownType => $definition) {

			if (empty($definition['pending']) || $definition['open'] == false || ($restricted && $definition['managerSees'] == false)) {
				continue;
			}

			if ($type !== '' && $type !== $ownType) {
				continue;
			}

			foreach ((array) call_user_func($definition['pending']) as $row) {
				$row->request_type = $ownType;
				$out[] = $row;
			}
		}

		return $out;
	}

	// ================================================================================================
	// The application
	// ================================================================================================

	/**
	 * Which customer field (Settings → Customer fields, "Account" column) each application field
	 * follows - see ConfigboxStorefrontCommerceHelper::getAccountFieldModes(). Company name, city,
	 * country, contact name and the two texts are always asked, as before. The state follows only
	 * "hidden": it stays optional, because the agent tool cannot name a state.
	 */
	const REQUEST_FIELD_MODES = array(
		'tax_id'        => 'tax_id',
		'address_line1' => 'line1',
		'address_line2' => 'line2',
		'postal_code'   => 'postal_code',
		'state_id'      => 'state',
		'company_phone' => 'phone',
	);

	/**
	 * The fields of the application for a company account.
	 *
	 * By default as the store set its customer fields: a field the "Account" column hides is left out,
	 * and it is needed or optional as that column says (REQUEST_FIELD_MODES). Whoever shows what was
	 * once asked (the back office, the store's e-mail) passes false and gets every field.
	 *
	 * @param bool $followStoreFields
	 * @return array[] name => array(name, label, section, input, width, required)
	 */
	public static function getRequestFields($followStoreFields = true) {

		$fields = array(
			array('company_name',       KText::_('COMMERCE2_PARTNER_FIELD_COMPANY', 'Company name'), 'company', 'text', 8, true),
			array('tax_id',             KText::_('COMMERCE2_PARTNER_FIELD_TAX_ID', 'VAT ID'), 'company', 'text', 4, false),
			array('address_line1',      KText::_('COMMERCE2_ADDRESS_LABEL_LINE1', 'Address line 1'), 'address', 'text', 12, true),
			array('address_line2',      KText::_('COMMERCE2_ADDRESS_LABEL_LINE2', 'Address line 2'), 'address', 'text', 12, false),
			array('postal_code',        KText::_('ZIP Code'), 'address', 'text', 4, true),
			array('city',               KText::_('City'), 'address', 'text', 8, true),
			array('country_id',         KText::_('Country'), 'address', 'country', 6, true),
			array('state_id',           KText::_('State'), 'address', 'state', 6, false),
			array('contact_first_name', KText::_('COMMERCE2_LABEL_FIRST_NAME', 'First name'), 'contact', 'text', 6, true),
			array('contact_last_name',  KText::_('COMMERCE2_LABEL_LAST_NAME', 'Last name'), 'contact', 'text', 6, true),
			array('company_phone',      KText::_('Phone'), 'contact', 'tel', 6, false),
			array('purchase_intent',    KText::_('COMMERCE2_CUSTOMER_FIELD_INTENT', 'What you plan to buy, and roughly how much'), 'about', 'textarea', 12, true),
			array('application_note',   KText::_('COMMERCE2_CUSTOMER_FIELD_MESSAGE', 'Anything else we should know'), 'about', 'textarea', 12, false),
		);

		// The currency the company wants to see prices in - where the store has more than one.
		if (ConfigboxDocumentCurrency::storeHasChoice() || !$followStoreFields) {
			array_splice($fields, 2, 0, array(array('preferred_currency_id', KText::_('CURRENCY_PREFERRED_LABEL', 'Preferred currency'), 'company', 'currency', 6, false)));
		}

		$modes = $followStoreFields ? ConfigboxStorefrontCommerceHelper::getAccountFieldModes() : array();
		$out = array();

		foreach ($fields as $field) {

			$required = $field[5];
			$setting = isset(self::REQUEST_FIELD_MODES[$field[0]]) ? self::REQUEST_FIELD_MODES[$field[0]] : '';

			if ($setting !== '' && isset($modes[$setting])) {
				if ($modes[$setting] === 'hidden') {
					continue;
				}
				// The state can be left out but is never needed here: the agent tool for this form
				// (cbx_shop_request_company_account) has no way to name one.
				$required = ($modes[$setting] === 'required' && $field[0] !== 'state_id');
			}

			$out[$field[0]] = array('name' => $field[0], 'label' => $field[1], 'section' => $field[2], 'input' => $field[3], 'width' => $field[4], 'required' => $required);
		}

		return $out;
	}

	/** The form's sections, in order, with their headings. */
	public static function getRequestSections() {
		return array(
			'company' => KText::_('COMMERCE2_PARTNER_SECTION_COMPANY', 'Your company'),
			'address' => KText::_('COMMERCE2_PARTNER_SECTION_ADDRESS', 'Address'),
			'contact' => KText::_('COMMERCE2_PARTNER_SECTION_CONTACT', 'Who we talk to'),
			'about'   => KText::_('COMMERCE2_CUSTOMER_SECTION_ABOUT', 'What you need'),
		);
	}

	/**
	 * Checks an application and returns what is kept of it.
	 *
	 * @param array $input field name => value
	 * @return array field name => trimmed string|null; `country_code` is added from the country chosen
	 * @throws KenedoValidationException naming every field that is missing or wrong (getIssues())
	 */
	public static function validateRequest(array $input) {

		$values = array();
		$problems = array();

		foreach (self::getRequestFields() as $name => $field) {

			$value = isset($input[$name]) ? trim((string) $input[$name]) : '';

			if (in_array($field['input'], array('country', 'state'), true)) {
				$value = ((int) $value > 0) ? (string) (int) $value : '';
			}

			if ($field['input'] === 'currency' && $value !== '') {
				$currency = ConfigboxDocumentCurrency::getEnabled(is_numeric($value) ? (int) $value : strtoupper($value));
				if (!$currency) {
					$problems[] = array('field' => $name, 'label' => $field['label'], 'message' => sprintf(KText::_('CURRENCY_NOT_ENABLED', 'The currency %s is not one of the store\'s enabled currencies.'), $value));
				}
				$value = $currency ? (string) (int) $currency->id : '';
			}

			if ($value === '' && $field['required']) {
				$problems[] = array('field' => $name, 'label' => $field['label'], 'message' => sprintf(KText::_('COMMERCE2_PARTNER_FIELD_MISSING', 'Please fill in: %s.'), $field['label']));
			}

			$values[$name] = ($value !== '') ? mb_substr($value, 0, ($field['input'] === 'textarea') ? 5000 : 255) : null;
		}

		// The address keeps the country's code, and a state only when it is one of that country's.
		$values['country_code'] = null;

		if ($values['country_id'] !== null) {

			$place = ConfigboxStorefrontCommerceHelper::resolveAddressPlace((int) $values['country_id'], isset($values['state_id']) ? (int) $values['state_id'] : 0, 0);

			if ($place['country_code'] === '') {
				$problems[] = array('field' => 'country_id', 'label' => KText::_('Country'), 'message' => sprintf(KText::_('COMMERCE2_PARTNER_FIELD_MISSING', 'Please fill in: %s.'), KText::_('Country')));
				$values['country_id'] = null;
			}
			else {
				$values['country_code'] = $place['country_code'];
			}

			$values['state_id'] = $place['state_id'] ? (string) $place['state_id'] : null;
		}

		if ($problems) {

			$messages = array();
			foreach ($problems as $problem) {
				$messages[] = $problem['message'];
			}

			throw new KenedoValidationException(implode(' ', array_unique($messages)), $problems);
		}

		return $values;
	}

	/**
	 * A person asks for a company account.
	 *
	 * What they say about their company is kept with the request as they typed it. Asking twice gives
	 * the same request back; somebody who was declined may ask again, which reopens their request.
	 *
	 * Afterwards: the store's recipients and the applicant are told by e-mail, and `customer.applied`
	 * fires.
	 *
	 * @param int   $personPartyId The person asking (a party with a login).
	 * @param array $fields        See getRequestFields().
	 * @return object The request (see getRequest()).
	 * @throws KenedoValidationException
	 */
	public static function apply($personPartyId, array $fields) {

		$personPartyId = (int) $personPartyId;

		if ($personPartyId === 0) {
			throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_SIGN_IN_FIRST', 'Sign in to set up or open your company account.'));
		}

		if (ConfigboxCommerce2Mandate::getMembership($personPartyId)) {
			throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_ALREADY_MEMBER', 'You already belong to a company account.'));
		}

		if (ConfigboxCommerce2Partner::getPartnerForParty($personPartyId)) {
			throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_IS_PARTNER', 'Your account belongs to a sales partner. A company account is for companies that buy for themselves.'));
		}

		$existing = ConfigboxCommerce2Partner::getEmployee($personPartyId);

		if ($existing && $existing->status === ConfigboxCommerce2Partner::STATUS_PENDING) {

			if (self::isCompanyRequest($existing)) {
				return $existing;
			}

			// One request per person: the one for a sales partner account is decided first.
			throw new KenedoValidationException(KText::_('COMMERCE2_CUSTOMER_REQUEST_PARTNER_PENDING', 'You have asked for a sales partner account. We get back to you on that first.'));
		}

		$values = self::validateRequest($fields);

		$companyName = (string) $values['company_name'];
		$info = array();

		foreach ($values as $name => $value) {
			if ($name !== 'company_name' && $value !== null) {
				$info[$name] = $value;
			}
		}

		$db = KenedoPlatform::getDb();
		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');

		$db->setPreparedQuery("INSERT INTO `#__cbx_company_user`
				(`party_id`, `company_id`, `status`, `request_type`, `company_name`, `company_info`, `decision_note`, `requested_at`, `decided_at`, `decided_by_user_id`, `created_at`, `updated_at`)
			VALUES (:party, NULL, 'pending', :type, :name, :info, NULL, :now, NULL, NULL, :now2, :now3)
			ON DUPLICATE KEY UPDATE `status` = 'pending', `request_type` = VALUES(`request_type`), `company_id` = NULL, `company_name` = VALUES(`company_name`), `company_info` = VALUES(`company_info`),
				`decision_note` = NULL, `requested_at` = VALUES(`requested_at`), `decided_at` = NULL, `decided_by_user_id` = NULL, `updated_at` = VALUES(`updated_at`)", array(
			'party' => $personPartyId,
			'type'  => self::REQUEST_TYPE,
			'name'  => $companyName,
			'info'  => $info ? json_encode($info, JSON_UNESCAPED_UNICODE) : null,
			'now'   => $now,
			'now2'  => $now,
			'now3'  => $now,
		));
		$db->query();

		ConfigboxCommerce2Partner::flushCache();

		$request = self::getRequest($personPartyId);

		KLog::log('Company account request '.$request->id.' (company as typed: "'.$companyName.'") filed by party '.$personPartyId.'.', 'debug');

		ConfigboxCommerce2CustomerMail::notifyStoreOfRequest((int) $request->id);
		ConfigboxCommerce2CustomerMail::sendReceived((int) $request->id);

		ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::ACCOUNT_REQUEST_CREATED, (int) $request->id, array(), array(), $now);

		return $request;
	}

	// ================================================================================================
	// The store's decision
	// ================================================================================================

	/**
	 * @param int $requestId
	 * @return object The request
	 * @throws KenedoNotFoundException when there is no such request for a company account
	 */
	protected static function getRequestById($requestId) {

		$request = ConfigboxCommerce2Partner::getEmployeeById((int) $requestId);

		if (!$request || self::isCompanyRequest($request) == false) {
			throw new KenedoNotFoundException('There is no company account request with ID '.(int) $requestId.'.');
		}

		return $request;
	}

	/**
	 * The store's companies that buy for themselves whose name looks like the one a person named - so
	 * whoever decides is shown the company the person most likely belongs to already.
	 *
	 * @param string $companyName
	 * @return object[] id, company_name, city, country_code, score - the closest first
	 */
	public static function findSimilar($companyName) {

		$name = ConfigboxCommerce2Partner::normalizeCompanyName($companyName);

		if ($name === '') {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id`, `company_name`, `city`, `country_code` FROM `#__cbx_company` WHERE `company_type` = :type", array('type' => ConfigboxCommerce2Company::TYPE_DIRECT_CUSTOMER));

		$matches = array();

		foreach ((array) $db->loadObjectList() as $other) {

			$otherName = ConfigboxCommerce2Partner::normalizeCompanyName($other->company_name);

			if ($otherName === '') {
				continue;
			}

			if ($otherName === $name) {
				$score = 100.0;
			}
			elseif (mb_strlen($name) >= 4 && mb_strlen($otherName) >= 4 && (mb_strpos($otherName, $name) !== false || mb_strpos($name, $otherName) !== false)) {
				$score = 90.0;
			}
			else {
				similar_text($name, $otherName, $score);
			}

			if ($score >= 80) {
				$other->score = $score;
				$matches[] = $other;
			}
		}

		usort($matches, function($a, $b) { return ($b->score <=> $a->score) ?: strcasecmp($a->company_name, $b->company_name); });

		return $matches;
	}

	/**
	 * Makes the company a request is about, from what the person said: name, VAT ID, address, contact.
	 * What it holds from here on is the store's record.
	 *
	 * @param int    $requestId
	 * @param string $companyName     The name the store wants it to have ('' = as typed)
	 * @param int    $customerGroupId The customer group its people get; 0 = none, each keeps their own
	 * @return object The cbx_company row.
	 * @throws KenedoValidationException|KenedoNotFoundException
	 */
	public static function createCompanyForRequest($requestId, $companyName = '', $customerGroupId = 0) {

		$request = self::getRequestById($requestId);

		$profile = new stdClass();

		foreach (array('tax_id', 'address_line1', 'address_line2', 'postal_code', 'city', 'country_code', 'state_id', 'contact_first_name', 'contact_last_name', 'company_phone', 'preferred_currency_id') as $name) {
			if (isset($request->info[$name]) && trim((string) $request->info[$name]) !== '') {
				$profile->$name = (string) $request->info[$name];
			}
		}

		// The preferred currency asked for - if the store still has it enabled.
		if (isset($profile->preferred_currency_id) && !ConfigboxDocumentCurrency::getEnabled((int) $profile->preferred_currency_id)) {
			unset($profile->preferred_currency_id);
		}

		$profile->company_name = (trim((string) $companyName) !== '') ? trim((string) $companyName) : trim((string) $request->company_name);
		$profile->company_email = (trim((string) $request->email) !== '') ? (string) $request->email : null;

		$customerGroupId = (int) $customerGroupId;

		if ($customerGroupId) {
			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT `id` FROM `#__configbox_groups` WHERE `id` = ".$customerGroupId);
			if ((int) $db->loadResult() === 0) {
				$message = KText::_('COMMERCE2_CUSTOMER_GROUP_UNKNOWN', 'That customer group does not exist any more. Choose another one.');
				throw new KenedoValidationException($message, array(array('field' => 'customer_group_id', 'label' => KText::_('COMMERCE2_CUSTOMER_GROUP_LABEL', 'Customer group'), 'message' => $message)));
			}
			$profile->customer_group_id = $customerGroupId;
		}

		return ConfigboxCommerce2Company::create(ConfigboxCommerce2Company::TYPE_DIRECT_CUSTOMER, $profile);
	}

	/**
	 * The store decides a request for a company account. Idempotent.
	 *
	 * Approving puts the person into the company: the first person of a company administers it, anybody
	 * after that is a buyer (the company's administrator changes roles and limits in the area).
	 * Declining leaves nothing behind but the note. Either way the applicant is told by e-mail and
	 * `customer.decided` fires.
	 *
	 * @param int    $requestId
	 * @param string $status          approved | rejected
	 * @param string $note            Shown to the person, and part of the e-mail.
	 * @param int    $decidedByUserId The host user deciding (0 from the CLI).
	 * @param int    $companyId       Approving: the company (`cbx_company.id`) the person belongs to.
	 * @return object The request.
	 * @throws KenedoValidationException|KenedoNotFoundException
	 */
	public static function decide($requestId, $status, $note = '', $decidedByUserId = 0, $companyId = 0) {

		$request = self::getRequestById($requestId);

		if (!in_array($status, array(ConfigboxCommerce2Partner::STATUS_APPROVED, ConfigboxCommerce2Partner::STATUS_REJECTED), true)) {
			throw new KenedoValidationException('"'.$status.'" is not a decision. Use one of: approved, rejected.');
		}

		$partyId = (int) $request->party_id;
		$company = null;

		if ($status === ConfigboxCommerce2Partner::STATUS_APPROVED) {

			$company = ConfigboxCommerce2Company::getCompany((int) $companyId);

			if (!$company || $company->company_type !== ConfigboxCommerce2Company::TYPE_DIRECT_CUSTOMER) {
				throw new KenedoValidationException(KText::_('COMMERCE2_CUSTOMER_DECIDE_CHOOSE', 'Choose the company the applicant belongs to.'));
			}

			if (ConfigboxCommerce2Partner::getPartnerForParty($partyId)) {
				throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_MEMBER_IS_PARTNER', 'That person belongs to a sales partner and cannot join a company account.'));
			}
		}

		$db = KenedoPlatform::getDb();
		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');

		$db->startTransaction();

		try {

			if ($company) {
				// Ties the person to the company with a role, and marks the row approved.
				ConfigboxCommerce2Partner::addPersonParty((int) $company->id, $partyId);
			}

			$db->setPreparedQuery("UPDATE `#__cbx_company_user`
				SET `status` = :status, `request_type` = :type, `company_id` = :company, `decision_note` = :note, `decided_at` = :now, `decided_by_user_id` = :user, `updated_at` = :now2
				WHERE `id` = :id", array(
				'status'  => $status,
				'type'    => self::REQUEST_TYPE,
				'company' => $company ? (int) $company->id : null,
				'note'    => (trim((string) $note) !== '') ? trim((string) $note) : null,
				'now'     => $now,
				'user'    => $decidedByUserId ? (int) $decidedByUserId : null,
				'now2'    => $now,
				'id'      => (int) $request->id,
			));
			$db->query();

			$db->commitTransaction();
		}
		catch (Exception $e) {
			$db->rollbackTransaction();
			throw $e;
		}

		ConfigboxCommerce2Partner::flushCache();
		ConfigboxCommerce2Mandate::flushCache();

		KLog::log('Company account request '.$request->id.' (party '.$partyId.') set to "'.$status.'"'.($company ? ' for company '.$company->id.' ("'.$company->company_name.'")' : '').' by user '.(int) $decidedByUserId.'.', 'debug');

		$changed = ($status !== $request->status || (int) $request->company_id !== (int) ($company ? $company->id : 0));

		if ($changed) {

			ConfigboxCommerce2CustomerMail::sendDecision((int) $request->id);

			ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::ACCOUNT_REQUEST_DECIDED, (int) $request->id, array('status' => array((string) $request->status, $status)), array(), $status.':'.$now);
		}

		return ConfigboxCommerce2Partner::getEmployeeById((int) $request->id);
	}

	// ================================================================================================
	// A visitor who applies gets an account with the application
	// ================================================================================================

	/**
	 * What is missing or wrong about the account a visitor asks for - every field, not the first.
	 * The same check, with the same words, as the sales partner request makes.
	 *
	 * @param string[] $account   account_first_name, account_last_name, account_email
	 * @param string   $password
	 * @param string   $password2 the password once more
	 * @return string[] field name => what to tell the person, empty when all is well
	 */
	public static function getAccountIssues(array $account, $password, $password2) {

		$issues = array();

		if ($account['account_first_name'] === '') {
			$issues['account_first_name'] = KText::_('COMMERCE2_PARTNER_ISSUE_FIRST_NAME', 'Please enter your first name.');
		}

		if ($account['account_last_name'] === '') {
			$issues['account_last_name'] = KText::_('COMMERCE2_PARTNER_ISSUE_LAST_NAME', 'Please enter your last name.');
		}

		if ($account['account_email'] === '') {
			$issues['account_email'] = KText::_('COMMERCE2_PARTNER_ISSUE_EMAIL', 'Please enter your e-mail address.');
		}
		elseif (!filter_var($account['account_email'], FILTER_VALIDATE_EMAIL)) {
			$issues['account_email'] = KText::_('COMMERCE2_PARTNER_EMAIL_INVALID', 'That e-mail address is not valid.');
		}
		elseif (ConfigboxUserHelper::getUserIdByEmail($account['account_email'])) {
			$issues['account_email'] = KText::_('COMMERCE2_PARTNER_ACCOUNT_EXISTS', 'There is an account with this e-mail address already. Please sign in and send your application from there.');
		}

		if ((string) $password === '') {
			$issues['account_password'] = KText::_('COMMERCE2_PARTNER_ISSUE_PASSWORD', 'Please choose a password.');
		}
		elseif (ConfigboxPasswordRules::getProblem($password, $account['account_email']) !== '') {
			$issues['account_password'] = ConfigboxPasswordRules::getProblem($password, $account['account_email']);
		}
		elseif ((string) $password !== (string) $password2) {
			$issues['account_password2'] = KText::_('COMMERCE2_PARTNER_ISSUE_PASSWORD_REPEAT', 'The two passwords are not the same.');
		}

		return $issues;
	}

	/**
	 * Gives a visitor who applies a shop account and signs them in - what the shop's own registration
	 * does (ConfigboxControllerUser::registerUser()).
	 *
	 * @param string[] $account  account_first_name, account_last_name, account_email (checked by getAccountIssues())
	 * @param string   $password
	 * @return int the person's party
	 * @throws KenedoValidationException when the host refuses the account
	 */
	public static function registerApplicant(array $account, $password) {

		$userId = ConfigboxUserHelper::getUserId();

		if ($userId == 0) {
			$userId = ConfigboxUserHelper::createNewUser();
			ConfigboxUserHelper::setUserId($userId);
		}

		$userData = ConfigboxUserHelper::getUser($userId);
		$userData->billing_email = $account['account_email'];
		$userData->billing_first_name = $account['account_first_name'];
		$userData->billing_last_name = $account['account_last_name'];

		$registration = ConfigboxUserHelper::registerPlatformUser($userData, $password);

		if ($registration == false) {
			throw new KenedoValidationException((string) ConfigboxUserHelper::$error);
		}

		if (KenedoPlatform::p()->login($registration->username) == false) {
			throw new KenedoValidationException(KText::_('COMMERCE2_PARTNER_ACCOUNT_NO_LOGIN', 'Your account was created, but we could not sign you in. Please sign in and send your application again.'));
		}

		// The "Time zone" of the form (preselected from the browser) - on the record the sign-in settled on,
		// which is not always the one the visitor had before
		ConfigboxTimeZoneHelper::storeFromRequest((int) ConfigboxUserHelper::getUserId());

		return (int) ConfigboxCommerce2Party::resolveOrCreateCurrentParty();
	}

}
