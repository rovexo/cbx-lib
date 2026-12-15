<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxMachineAccess - system accesses: a purchasing or ERP system (or any software without a
 * person at a browser) that works in the shop for a company, a sales partner or one customer.
 *
 * WHO SETS ONE UP. The customer's own side, in the "AI agents" section of the customer area or the
 * partner area:
 *
 *   a buying company      its administrators (role `admin`)
 *   a sales partner       every person of the approved partner - partners have no roles, and every
 *                         person runs the partner's customers, quotes and orders already
 *   anybody else          the customer, for their own account
 *
 * The store's setting for the account's kind of customer decides what that person is offered
 * (ConfigboxAgentAccess, "AI agents for direct customers / for sales partners"): Not allowed - nothing;
 * On request - a request that the store's staff (or the regional sales manager, where the store lets
 * them decide) approve or decline under Account requests; Always allowed - the access is made at once.
 *
 * WHAT IS MADE. One row in #__cbx_machine_access (the request and the access in one, so the history
 * is the row), and on activation:
 *
 *   - for a company or a sales partner: an account of the system's own, which nobody signs in with
 *     (a host account with an unusable address and password, so PunchOut can sign a browser in as it
 *     and quotes and orders belong to a party). It joins the company like a colleague: in a buying
 *     company as a `buyer` with the limits of the access, so an order above them waits for the
 *     company's approvers exactly as a person's would; at a sales partner as one of its people.
 *     For a personal access the system acts as the customer themselves.
 *   - an OAuth client with a secret (ConfigboxOauthHelper::createMachineClient(), client_credentials
 *     at /cbx-api/oauth/token), with the storefront scopes the requested powers give;
 *   - optionally a PunchOut account (cXML or OCI) that shops as the same account.
 *
 * SECRETS ARE SHOWN ONCE, to the person who set the access up, never to the store's staff: an access
 * the staff approved has a secret nobody knows until somebody of the customer creates one on the page
 * ("Create the secret"). A new secret ends the old one at once, and every access token the old one
 * fetched - there is no grace period (the design doc says why).
 *
 * @see docs/technical/com_configbox_machine_access.md
 * @see helpers/updates/3.8.145.php
 */
class ConfigboxMachineAccess {

	const STATUS_PENDING  = 'pending';
	const STATUS_ACTIVE   = 'active';
	const STATUS_DECLINED = 'declined';
	const STATUS_REVOKED  = 'revoked';

	const KIND_COMPANY  = 'company';
	const KIND_PARTNER  = 'partner';
	const KIND_PERSONAL = 'personal';

	const POWER_READ   = 'read';
	const POWER_QUOTES = 'quotes';
	const POWER_ORDERS = 'orders';

	/** How the system signs in (setSignIn()). */
	const AUTH_SECRET  = 'client_secret';
	const AUTH_KEY     = 'private_key_jwt';
	const AUTH_API_KEY = 'api_key';

	/** The header an API key is sent in. */
	const API_KEY_HEADER = 'X-CBX-Api-Key';

	/** The kind of request in the back office's Account requests. */
	const REQUEST_TYPE = 'machine_access';

	/** Where a secret waits, in the session, until the page has shown it once. */
	const SECRET_SESSION_KEY = 'machine_access_secrets';

	/** The domain of the system accounts' addresses: reserved (RFC 2606), so nothing is ever delivered. */
	const SYSTEM_MAIL_DOMAIN = 'systems.invalid';

	const NAME_MAX_LENGTH = 100;

	/** @var array[] Every mail of this request, for the test seam. */
	public static $dispatched = array();

	// ================================================================================================
	// Whose page, what they may do
	// ================================================================================================

	/**
	 * What one signed-in customer has to do with system accesses.
	 *
	 * @param int $cbUserId
	 * @return array kind (company|partner|personal), mayManage (bool), reason (why not, for people),
	 *               companyPartyId (int, 0 for personal), companyId (int), companyName (string),
	 *               mode (everyone|on_request|none|off), mayOrder (bool), partyId (int)
	 */
	public static function getContext($cbUserId) {

		$cbUserId = (int) $cbUserId;
		$partyId = ($cbUserId > 0) ? (int) ConfigboxCommerce2Party::getPartyIdForCbUser($cbUserId, false) : 0;

		$out = array(
			'kind'           => self::KIND_PERSONAL,
			'mayManage'      => ($cbUserId > 0),
			'reason'         => '',
			'companyPartyId' => 0,
			'companyId'      => 0,
			'companyName'    => '',
			'mode'           => self::getMode($cbUserId),
			'mayOrder'       => true,
			'partyId'        => $partyId,
		);

		if ($partyId && self::commerceOn()) {

			$partner = ConfigboxCommerce2Partner::getApprovedPartnerForParty($partyId);
			$membership = $partner ? null : ConfigboxCommerce2Mandate::getMembership($partyId);

			if ($partner) {
				$out['kind'] = self::KIND_PARTNER;
				$out['companyPartyId'] = (int) $partner->party_id;
				$out['companyId'] = (int) $partner->id;
				$out['companyName'] = (string) $partner->company_name;
				$out['mayOrder'] = ConfigboxCommerce2Partner::mayPlaceOrders($partyId);
			}
			elseif ($membership) {
				$out['kind'] = self::KIND_COMPANY;
				$out['companyPartyId'] = (int) $membership->to_party_id;
				$out['companyName'] = (string) $membership->company_name;
				$db = KenedoPlatform::getDb();
				$db->setPreparedQuery("SELECT `id` FROM `#__cbx_company` WHERE `party_id` = ?", array((int) $membership->to_party_id));
				$out['companyId'] = (int) $db->loadResult();

				if ($membership->role !== ConfigboxCommerce2Mandate::ROLE_ADMIN) {
					$out['mayManage'] = false;
					$out['reason'] = sprintf(KText::_('MACHINE_ACCESS_ADMIN_ONLY', 'Systems that order for %s are set up by an administrator of your company account.'), $out['companyName']);
				}
			}
		}

		// A system's own account sets up nothing.
		if ($cbUserId > 0 && self::getByServiceUser($cbUserId)) {
			$out['mayManage'] = false;
		}

		// The person's company may have taken AI agents away from them (job Q's per-member switch).
		if ($out['mayManage'] && ConfigboxAgentAccess::isDeniedByCompany($cbUserId)) {
			$out['mayManage'] = false;
			$out['reason'] = KText::_('MACHINE_ACCESS_COMPANY_DENIED', 'Your company does not let you set up AI agents or systems.');
		}

		if ($out['mayManage'] && ConfigboxAgentAccess::getAccountUse($cbUserId) === ConfigboxAgentAccess::USE_BLOCKED) {
			$out['mayManage'] = false;
			$out['mode'] = 'none';
		}

		return $out;
	}

	/**
	 * What the store set for this account's kind of customer: everyone | on_request | none, or `off`
	 * where customers' AI agents are switched off altogether. Reads the per-kind setting where the
	 * store has one, refined by the account's customer group, its company or sales partner and the
	 * account itself - ConfigboxAgentAccess::resolve(), the same decision the agent gate and the pages
	 * use. A company that denies its members turns it into `none`.
	 *
	 * @param int $cbUserId
	 * @return string
	 */
	public static function getMode($cbUserId) {

		if (!ConfigboxAgentAccess::isSwitchedOn()) {
			return 'off';
		}

		// It called ConfigboxAgentAccess::getModeForUser() behind a method_exists() - a method that never
		// existed - so a system access always followed the personal-account setting and ignored the
		// group, company and person levels.
		$resolved = ConfigboxAgentAccess::resolve((int) $cbUserId);

		if (!empty($resolved['memberDenied'])) {
			return ConfigboxAgentAccess::MODE_NONE;
		}

		return (string) $resolved['mode'];
	}

	/** @return bool */
	protected static function commerceOn() {
		try {
			return ConfigboxCommerce2Settings::isEnabled();
		}
		catch (Throwable $e) {
			return false;
		}
	}

	/** @return string[] power => what it lets the system do, in the customer's words */
	public static function getPowers() {
		return array(
			self::POWER_READ   => KText::_('MACHINE_ACCESS_POWER_READ', 'See products and prices'),
			self::POWER_QUOTES => KText::_('MACHINE_ACCESS_POWER_QUOTES', 'Configure products and request quotes'),
			self::POWER_ORDERS => KText::_('MACHINE_ACCESS_POWER_ORDERS', 'Order - within the limits below'),
		);
	}

	/** @return string[] protocol => label */
	public static function getPunchoutChoices() {
		if (!ConfigboxPunchoutHelper::isAvailable()) {
			return array('' => KText::_('MACHINE_ACCESS_PUNCHOUT_NONE', 'No PunchOut'));
		}
		return array(
			''     => KText::_('MACHINE_ACCESS_PUNCHOUT_NONE', 'No PunchOut'),
			'cxml' => KText::_('MACHINE_ACCESS_PUNCHOUT_CXML', 'PunchOut with cXML (SAP Ariba, Coupa, Jaggaer, Oracle and others)'),
			'oci'  => KText::_('MACHINE_ACCESS_PUNCHOUT_OCI', 'PunchOut with OCI (SAP SRM, SAP S/4HANA and others)'),
		);
	}

	/** @return string[] status => label */
	public static function getStatuses() {
		return array(
			self::STATUS_PENDING  => KText::_('MACHINE_ACCESS_STATUS_PENDING', 'Waiting for approval'),
			self::STATUS_ACTIVE   => KText::_('MACHINE_ACCESS_STATUS_ACTIVE', 'Active'),
			self::STATUS_DECLINED => KText::_('MACHINE_ACCESS_STATUS_DECLINED', 'Declined'),
			self::STATUS_REVOKED  => KText::_('MACHINE_ACCESS_STATUS_REVOKED', 'Revoked'),
		);
	}

	/** @return string[] kind => label */
	public static function getKinds() {
		return array(
			self::KIND_COMPANY  => KText::_('MACHINE_ACCESS_KIND_COMPANY', 'Company'),
			self::KIND_PARTNER  => KText::_('MACHINE_ACCESS_KIND_PARTNER', 'Sales partner'),
			self::KIND_PERSONAL => KText::_('MACHINE_ACCESS_KIND_PERSONAL', 'Personal account'),
		);
	}

	/**
	 * @param string $powers
	 * @param bool   $mayOrder Whether the company may place orders at all.
	 * @return string[] storefront scopes
	 */
	public static function getScopesFor($powers, $mayOrder = true) {

		$scopes = array(ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_STOREFRONT, ConfigboxApiTokenHelper::LEVEL_READ));

		if ($powers === self::POWER_QUOTES || $powers === self::POWER_ORDERS) {
			$scopes[] = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_STOREFRONT, ConfigboxApiTokenHelper::LEVEL_WRITE);
		}

		if ($powers === self::POWER_ORDERS && $mayOrder) {
			$scopes[] = ConfigboxApiTokenHelper::scope(ConfigboxApiTokenHelper::AREA_STOREFRONT, ConfigboxApiTokenHelper::LEVEL_ORDER);
		}

		return $scopes;
	}

	// ================================================================================================
	// Reading
	// ================================================================================================

	/**
	 * @param string $where SQL condition on alias a
	 * @param array  $params
	 * @return object[] rows with requested_by_name, requested_by_email, company_name
	 */
	protected static function load($where, array $params = array()) {

		if (ConfigboxUpdateHelper::tableExists('#__cbx_machine_access') == false) {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("
			SELECT a.*, u.`billing_first_name`, u.`billing_last_name`, u.`billing_email` AS `requested_by_email`, c.`display_name` AS `company_name`
			FROM `#__cbx_machine_access` AS a
			LEFT JOIN `#__configbox_users` AS u ON u.`id` = a.`owner_cb_user_id`
			LEFT JOIN `#__cbx_party` AS c ON c.`id` = a.`company_party_id`
			WHERE ".$where."
			ORDER BY a.`id`", $params);

		$rows = (array) $db->loadObjectList();

		foreach ($rows as $row) {
			$name = trim(trim((string) $row->billing_first_name).' '.trim((string) $row->billing_last_name));
			$row->requested_by_name = ($name !== '') ? $name : (string) $row->requested_by_email;
			$row->company_name = (string) $row->company_name;
		}

		return $rows;
	}

	/**
	 * @param int $accessId
	 * @return object|null
	 */
	public static function get($accessId) {
		$rows = self::load('a.`id` = ?', array((int) $accessId));
		return $rows ? $rows[0] : null;
	}

	/**
	 * @param string $clientId
	 * @return object|null The access that signs in with this client.
	 */
	public static function getByClientId($clientId) {
		if ((string) $clientId === '') {
			return null;
		}
		$rows = self::load('a.`client_id` = ?', array((string) $clientId));
		return $rows ? $rows[0] : null;
	}

	/**
	 * @param int $cbUserId
	 * @return object|null The access whose own account this is (company and partner accesses only).
	 */
	public static function getByServiceUser($cbUserId) {
		$rows = self::load("a.`service_cb_user_id` = ? AND a.`kind` != 'personal'", array((int) $cbUserId));
		return $rows ? $rows[0] : null;
	}

	/**
	 * @param int $partyId
	 * @return object|null The access whose own party this is (company and partner accesses only).
	 */
	public static function getByServiceParty($partyId) {
		if ((int) $partyId <= 0) {
			return null;
		}
		$rows = self::load("a.`service_party_id` = ? AND a.`kind` != 'personal'", array((int) $partyId));
		return $rows ? $rows[0] : null;
	}

	/**
	 * The accesses a customer's page lists: their company's, or their own.
	 *
	 * @param array $context getContext()
	 * @param int   $cbUserId
	 * @return object[] newest first
	 */
	public static function getForContext(array $context, $cbUserId) {

		$rows = ($context['companyPartyId'] > 0)
			? self::load('a.`company_party_id` = ?', array((int) $context['companyPartyId']))
			: self::load("a.`owner_cb_user_id` = ? AND a.`kind` = 'personal'", array((int) $cbUserId));

		return array_reverse($rows);
	}

	/**
	 * Every access, for the back office.
	 *
	 * @param string $status   '' for all
	 * @param string $search   Part of the name, the software or the company
	 * @return object[] newest first
	 */
	public static function getAll($status = '', $search = '') {

		$where = array('1');
		$params = array();

		if ($status !== '' && array_key_exists($status, self::getStatuses())) {
			$where[] = 'a.`status` = ?';
			$params[] = $status;
		}

		$search = trim((string) $search);

		if ($search !== '') {
			$like = '%'.addcslashes($search, '%_\\').'%';
			$where[] = '(a.`name` LIKE ? OR a.`software` LIKE ? OR c.`display_name` LIKE ? OR u.`billing_email` LIKE ?)';
			array_push($params, $like, $like, $like, $like);
		}

		return array_reverse(self::load(implode(' AND ', $where), $params));
	}

	/**
	 * Whether a customer may act on an access (see its secret, change it, revoke it).
	 *
	 * @param object $access
	 * @param int    $cbUserId
	 * @return bool
	 */
	public static function mayManage($access, $cbUserId) {

		if (!$access) {
			return false;
		}

		$context = self::getContext($cbUserId);

		if (!$context['mayManage']) {
			return false;
		}

		if ((int) $access->company_party_id > 0) {
			return ((int) $access->company_party_id === (int) $context['companyPartyId']);
		}

		return ((int) $access->owner_cb_user_id === (int) $cbUserId && $context['kind'] === self::KIND_PERSONAL);
	}

	// ================================================================================================
	// Request, approval, activation
	// ================================================================================================

	/**
	 * A customer asks for an access - or, where the store allows systems for their kind of customer
	 * always, sets it up at once.
	 *
	 * @param int   $cbUserId
	 * @param array $fields name, software, purpose, contact_name, contact_email, volume, powers,
	 *                      order_limit_net, order_limit_month_net, punchout, ip_allowlist
	 * @return array access (row), created (bool: active at once), secret (string|null), punchoutSecret
	 * @throws KenedoValidationException
	 */
	public static function request($cbUserId, array $fields) {

		$cbUserId = (int) $cbUserId;
		$context = self::getContext($cbUserId);

		if (!$context['mayManage'] || !in_array($context['mode'], array('everyone', 'on_request'), true)) {
			throw new KenedoValidationException(($context['reason'] !== '') ? $context['reason'] : KText::_('MACHINE_ACCESS_NOT_OFFERED', 'This shop does not set up accesses for systems for your account.'));
		}

		$values = self::validate($fields, $context);
		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');

		$row = new stdClass();
		$row->id = null;
		$row->kind = $context['kind'];
		$row->company_party_id = ($context['companyPartyId'] > 0) ? (int) $context['companyPartyId'] : null;
		$row->owner_cb_user_id = $cbUserId;
		$row->owner_party_id = $context['partyId'] ? (int) $context['partyId'] : null;
		foreach ($values as $key => $value) {
			$row->{$key} = $value;
		}
		$row->status = self::STATUS_PENDING;
		$row->language_tag = (string) KText::getLanguageTag();
		$row->requested_at = $now;
		$row->created_at = $now;
		$row->updated_at = $now;

		$db = KenedoPlatform::getDb();
		$db->insertObject('#__cbx_machine_access', $row, 'id');
		$accessId = (int) $row->id;

		$access = self::get($accessId);

		self::dispatchEvent(ConfigboxWebhookEvents::MACHINE_ACCESS_REQUESTED, $access, 'requested');

		if ($context['mode'] === 'everyone') {

			$db->setPreparedQuery("UPDATE `#__cbx_machine_access` SET `status` = 'active', `decided_at` = ?, `decision_note` = NULL WHERE `id` = ? AND `status` = 'pending'", array($now, $accessId));
			$db->query();

			$secrets = self::activate(self::get($accessId), true);
			$access = self::get($accessId);

			ConfigboxMachineAccessMail::tellCreated($access);
			self::dispatchEvent(ConfigboxWebhookEvents::MACHINE_ACCESS_CREATED, $access, 'client');

			return array('access' => $access, 'created' => true, 'secret' => $secrets['secret'], 'punchoutSecret' => $secrets['punchoutSecret']);
		}

		ConfigboxMachineAccessMail::notifyStoreOfRequest($access);
		ConfigboxMachineAccessMail::confirmRequest($access);

		return array('access' => $access, 'created' => false, 'secret' => null, 'punchoutSecret' => null);
	}

	/**
	 * @param array $fields
	 * @param array $context
	 * @return array column => value
	 * @throws KenedoValidationException with one issue per field
	 */
	protected static function validate(array $fields, array $context) {

		$get = function($key) use ($fields) { return isset($fields[$key]) ? trim((string) $fields[$key]) : ''; };
		$issues = array();
		$issue = function($field, $message) use (&$issues) { $issues[] = array('field' => $field, 'label' => $field, 'message' => $message); };

		$name = $get('name');
		if ($name === '') {
			$issue('name', KText::_('MACHINE_ACCESS_NAME_MISSING', 'Please give the access a name, for example the name of your purchasing system.'));
		}
		elseif (mb_strlen($name) > self::NAME_MAX_LENGTH) {
			$issue('name', sprintf(KText::_('MACHINE_ACCESS_NAME_TOO_LONG', 'Please use at most %s characters for the name.'), self::NAME_MAX_LENGTH));
		}

		if ($get('purpose') === '') {
			$issue('purpose', KText::_('MACHINE_ACCESS_PURPOSE_MISSING', 'Please tell us in a few words what the system should do in our shop.'));
		}

		$email = $get('contact_email');
		if ($email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
			$issue('contact_email', KText::_('MACHINE_ACCESS_CONTACT_EMAIL_INVALID', 'Please enter the e-mail address of the person who looks after the system.'));
		}

		$powers = $get('powers');
		if (!array_key_exists($powers, self::getPowers())) {
			$powers = self::POWER_READ;
		}
		if ($powers === self::POWER_ORDERS && !$context['mayOrder']) {
			$powers = self::POWER_QUOTES;
		}

		$limits = array();
		foreach (array('order_limit_net', 'order_limit_month_net') as $field) {
			$value = $get($field);
			if ($value !== '' && ConfigboxCommerce2Mandate::normaliseLimit($value) === null) {
				$issue($field, KText::_('MACHINE_ACCESS_LIMIT_INVALID', 'Please enter an amount above zero, or leave the field empty for no limit.'));
			}
			$limits[$field] = ($powers === self::POWER_ORDERS) ? ConfigboxCommerce2Mandate::normaliseLimit($value) : null;
		}

		$allow = self::parseAllowList($get('ip_allowlist'));
		if ($allow['invalid']) {
			$issue('ip_allowlist', sprintf(KText::_('MACHINE_ACCESS_IP_INVALID', 'These are not addresses or address ranges: %s'), implode(', ', $allow['invalid'])));
		}

		$punchout = $get('punchout');
		if (!in_array($punchout, array('cxml', 'oci'), true) || $powers === self::POWER_READ || !ConfigboxPunchoutHelper::isAvailable()) {
			$punchout = '';
		}

		if ($issues) {
			throw new KenedoValidationException($issues[0]['message'], $issues);
		}

		$optional = function($value, $length) { return ($value !== '') ? mb_substr($value, 0, $length) : null; };

		return array(
			'name'                  => $name,
			'software'              => $optional($get('software'), 255),
			'purpose'               => mb_substr($get('purpose'), 0, 4000),
			'contact_name'          => $optional($get('contact_name'), 255),
			'contact_email'         => mb_substr($email, 0, 255),
			'volume'                => $optional($get('volume'), 255),
			'powers'                => $powers,
			'order_limit_net'       => $limits['order_limit_net'],
			'order_limit_month_net' => $limits['order_limit_month_net'],
			'ip_allowlist'          => $allow['entries'] ? implode("\n", $allow['entries']) : null,
			'punchout_protocol'     => ($punchout !== '') ? $punchout : null,
		);
	}

	/**
	 * Staff (or the regional sales manager) decide a request.
	 *
	 * @param int    $accessId
	 * @param bool   $approve
	 * @param string $note     The store's message to the customer.
	 * @param int    $byUserId The back-office user.
	 * @return object The access, decided.
	 * @throws KenedoValidationException
	 */
	public static function decide($accessId, $approve, $note = '', $byUserId = 0) {

		$access = self::get($accessId);

		if (!$access || $access->status !== self::STATUS_PENDING) {
			throw new KenedoValidationException(KText::_('MACHINE_ACCESS_NOT_PENDING', 'This request is not waiting for a decision any more.'));
		}

		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
		$note = trim((string) $note);

		// Conditional, so two people deciding at once decide once.
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_machine_access` SET `status` = :status, `decision_note` = :note, `decided_at` = :now, `decided_by_user_id` = :user, `updated_at` = :now WHERE `id` = :id AND `status` = 'pending'", array(
			'status' => $approve ? self::STATUS_ACTIVE : self::STATUS_DECLINED,
			'note'   => ($note !== '') ? mb_substr($note, 0, 2000) : null,
			'now'    => $now,
			'user'   => (int) $byUserId,
			'id'     => (int) $accessId,
		));
		$db->query();

		if ((int) $db->getAffectedRows() !== 1) {
			throw new KenedoValidationException(KText::_('MACHINE_ACCESS_NOT_PENDING', 'This request is not waiting for a decision any more.'));
		}

		if ($approve) {
			try {
				// The secrets are made, and nobody sees them: the customer creates the one they use.
				self::activate(self::get($accessId), false);
			}
			catch (Exception $e) {
				$db->setPreparedQuery("UPDATE `#__cbx_machine_access` SET `status` = 'pending', `decided_at` = NULL, `decided_by_user_id` = NULL WHERE `id` = ?", array((int) $accessId));
				$db->query();
				throw $e;
			}
		}

		$access = self::get($accessId);

		ConfigboxMachineAccessMail::sendDecision($access);
		self::dispatchEvent(ConfigboxWebhookEvents::MACHINE_ACCESS_DECIDED, $access, $approve ? 'approved' : 'declined');

		KLog::log('System access '.(int) $accessId.' was '.($approve ? 'approved' : 'declined').' by back-office user '.(int) $byUserId.'.', 'debug');

		return $access;
	}

	/**
	 * Makes what an approved access needs: its account, its OAuth client, its PunchOut account.
	 *
	 * @param object $access
	 * @param bool   $reveal Whether the secrets are for the person on the page (true) or for nobody (staff approved).
	 * @return array secret, punchoutSecret (clear, or null)
	 * @throws Exception
	 */
	protected static function activate($access, $reveal) {

		$db = KenedoPlatform::getDb();
		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
		$isCompany = ($access->kind === self::KIND_COMPANY);

		if ($access->kind === self::KIND_PERSONAL) {
			$serviceCbUserId = (int) $access->owner_cb_user_id;
		}
		else {
			$serviceCbUserId = self::createServiceAccount($access);
		}

		$servicePartyId = (int) ConfigboxCommerce2Party::getPartyIdForCbUser($serviceCbUserId);

		// The system may use what an agent may: its own account is enabled (a personal access enables
		// the person's account - the store just agreed to a system working for it).
		if ($access->kind !== self::KIND_PERSONAL || self::getMode($serviceCbUserId) === 'on_request') {
			ConfigboxAgentAccess::setAccountUse($serviceCbUserId, ConfigboxAgentAccess::USE_ENABLED);
		}

		$mayOrder = ($access->kind === self::KIND_PARTNER && $servicePartyId) ? ConfigboxCommerce2Partner::mayPlaceOrders($servicePartyId) : true;
		$scopes = self::getScopesFor((string) $access->powers, $mayOrder);

		// A company's buyer carries its limits in the company (the approvers decide above them);
		// everybody else's system carries them on its connection.
		$clientLimit = $isCompany ? null : $access->order_limit_net;
		$client = ConfigboxOauthHelper::createMachineClient((string) $access->name, $serviceCbUserId, $scopes, $clientLimit);

		if ($isCompany && $servicePartyId) {
			self::writeMemberLimits($access, $servicePartyId);
		}
		else {
			self::writeConnectionMonthLimit($client['client_id'], $serviceCbUserId, $access->order_limit_month_net);
		}

		$punchoutId = null;
		$punchoutSecret = null;

		if (!empty($access->punchout_protocol)) {
			$punchout = ConfigboxPunchoutHelper::createAccount((string) $access->name, (string) $access->punchout_protocol, self::makeIdentity($access), $serviceCbUserId);
			$punchoutId = (int) $punchout['id'];
			$punchoutSecret = $punchout['secret'];
		}

		$db->setPreparedQuery("UPDATE `#__cbx_machine_access` SET `service_cb_user_id` = :cb, `service_party_id` = :party, `client_id` = :client, `punchout_account_id` = :po,
				`activated_at` = :now, `secret_set_at` = :secretAt, `updated_at` = :now WHERE `id` = :id", array(
			'cb'       => $serviceCbUserId,
			'party'    => $servicePartyId ? $servicePartyId : null,
			'client'   => $client['client_id'],
			'po'       => $punchoutId,
			'now'      => $now,
			'secretAt' => $reveal ? $now : null,
			'id'       => (int) $access->id,
		));
		$db->query();

		if ($reveal) {
			self::parkSecret((int) $access->id, $client['client_secret'], $punchoutSecret);
		}

		return array('secret' => $reveal ? $client['client_secret'] : null, 'punchoutSecret' => $reveal ? $punchoutSecret : null);
	}

	/**
	 * The account a company's or a sales partner's system shops as: a host account nobody can sign in
	 * with (an address at a reserved domain, a random password nobody is told), the shop account linked
	 * to it, and its place in the company.
	 *
	 * @param object $access
	 * @return int The shop account (cb user id).
	 * @throws Exception
	 */
	protected static function createServiceAccount($access) {

		if (!empty($access->service_cb_user_id)) {
			return (int) $access->service_cb_user_id;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id` FROM `#__cbx_company` WHERE `party_id` = ?", array((int) $access->company_party_id));
		$companyId = (int) $db->loadResult();

		if (!$companyId) {
			throw new Exception('The company of system access '.(int) $access->id.' is not in the shop any more.');
		}

		$email = 'system-'.(int) $access->id.'-'.strtolower(ConfigboxApiTokenHelper::randomUrlToken(6)).'@'.self::SYSTEM_MAIL_DOMAIN;
		$email = preg_replace('/[^a-z0-9@.\-]/', 'x', $email);

		$created = (array) KenedoPlatform::p()->createPlatformUser(array(
			'email'        => $email,
			'firstname'    => (string) $access->name,
			'lastname'     => '',
			'sendHostMail' => false,
		), 'machine_access');

		$platformUserId = (int) ($created['platformUserId'] ?? 0);

		if (empty($created['ok']) || !$platformUserId) {
			throw new Exception('The account for system access '.(int) $access->id.' could not be made: '.(string) ($created['message'] ?? ''));
		}

		$cbUserId = (int) ConfigboxUserHelper::getUserIdByPlatformUserId($platformUserId);

		if (!$cbUserId) {
			$cbUserId = (int) ConfigboxUserHelper::createNewUser();
		}

		ConfigboxUserHelper::linkUserToPlatformUser($cbUserId, $platformUserId, mb_substr((string) $access->name, 0, 255), '', $email, '');

		$db->setPreparedQuery("UPDATE `#__configbox_users` SET `billing_company_name` = :company, `shipping_company_name` = :company, `language_tag` = :lang WHERE `id` = :id",
			array('company' => mb_substr((string) $access->company_name, 0, 255), 'lang' => (string) $access->language_tag, 'id' => $cbUserId));
		$db->query();
		ConfigboxUserHelper::resetUserCache($cbUserId);

		// Its place in the company: a colleague like the others (a buyer in a buying company).
		ConfigboxCommerce2Partner::addPersonByCbUser($companyId, $cbUserId);

		$partyId = (int) ConfigboxCommerce2Party::getPartyIdForCbUser($cbUserId);

		// What people read about it: its name, and the address of the person who looks after it - the
		// approval mails and the "who placed it" lines reach a person, never the reserved address.
		$db->setPreparedQuery("UPDATE `#__cbx_party` SET `display_name` = :name, `email` = :email WHERE `id` = :id",
			array('name' => mb_substr((string) $access->name, 0, 255), 'email' => (string) $access->contact_email, 'id' => $partyId));
		$db->query();

		ConfigboxCommerce2Mandate::flushCache();
		self::flushCache();

		return $cbUserId;
	}

	/**
	 * A buying company's system: a buyer with the access's limits.
	 *
	 * @param object $access
	 * @param int    $servicePartyId
	 */
	protected static function writeMemberLimits($access, $servicePartyId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_party_relationship` SET `role` = :role, `order_limit_net` = :perOrder, `order_limit_month_net` = :perMonth, `updated_at` = :now
			WHERE `from_party_id` = :person AND `to_party_id` = :company AND `relation` = 'works_at'", array(
			'role'     => ConfigboxCommerce2Mandate::ROLE_BUYER,
			'perOrder' => ($access->order_limit_net !== null) ? (float) $access->order_limit_net : null,
			'perMonth' => ($access->order_limit_month_net !== null) ? (float) $access->order_limit_month_net : null,
			'now'      => KenedoTimeHelper::getFormattedOnly('now', 'datetime'),
			'person'   => (int) $servicePartyId,
			'company'  => (int) $access->company_party_id,
		));
		$db->query();

		ConfigboxCommerce2Mandate::flushCache();
	}

	/**
	 * The monthly limit of a system that is no company's buyer: on its connection, where an AI agent's is.
	 *
	 * @param string     $clientId
	 * @param int        $cbUserId
	 * @param mixed      $perMonth
	 */
	protected static function writeConnectionMonthLimit($clientId, $cbUserId, $perMonth) {

		if (ConfigboxUpdateHelper::tableExists('#__cbx_agent_connection') == false) {
			return;
		}

		$key = 'client:'.$clientId.'|user:'.(int) $cbUserId;
		$perMonth = ConfigboxCommerce2Mandate::normaliseLimit($perMonth);
		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id` FROM `#__cbx_agent_connection` WHERE `connection_key` = ?", array($key));
		$rowId = (int) $db->loadResult();

		if ($rowId) {
			$db->setPreparedQuery("UPDATE `#__cbx_agent_connection` SET `order_limit_month_net` = ?, `updated_at` = ? WHERE `id` = ?", array($perMonth, $now, $rowId));
		}
		else {
			$db->setPreparedQuery("INSERT INTO `#__cbx_agent_connection` (`connection_key`, `cb_user_id`, `order_limit_net`, `order_limit_month_net`, `updated_at`) VALUES (?, ?, NULL, ?, ?)", array($key, (int) $cbUserId, $perMonth, $now));
		}
		$db->query();
	}

	/**
	 * The identity the purchasing system sends (cXML sender identity, OCI user name): readable and
	 * unique - the company's name and the access's number.
	 *
	 * @param object $access
	 * @return string
	 */
	public static function makeIdentity($access) {

		$base = (trim((string) $access->company_name) !== '') ? (string) $access->company_name : (string) $access->name;
		$base = strtolower(trim(preg_replace('/[^A-Za-z0-9]+/', '-', iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $base)), '-'));
		$base = ($base !== '') ? mb_substr($base, 0, 40) : 'system';

		return $base.'-'.(int) $access->id;
	}

	// ================================================================================================
	// Changing an access
	// ================================================================================================

	/**
	 * A new secret for the system (or for its PunchOut account). The old one stops at once, and so
	 * does every access token it fetched.
	 *
	 * @param int    $accessId
	 * @param int    $cbUserId The customer doing it.
	 * @param string $which    client | punchout
	 * @return string The new secret (clear, shown once).
	 * @throws KenedoValidationException
	 */
	public static function newSecret($accessId, $cbUserId, $which = 'client', $overlapSeconds = 0) {

		$access = self::get($accessId);

		if (!self::mayManage($access, $cbUserId) || $access->status !== self::STATUS_ACTIVE) {
			throw new KenedoValidationException(KText::_('MACHINE_ACCESS_NOT_YOURS', 'This access cannot be changed from your account.'));
		}

		$db = KenedoPlatform::getDb();
		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');

		if ($which === 'punchout') {

			if (empty($access->punchout_account_id)) {
				throw new KenedoValidationException(KText::_('MACHINE_ACCESS_NO_PUNCHOUT', 'This access has no PunchOut.'));
			}

			$set = ConfigboxPunchoutHelper::setSecret((int) $access->punchout_account_id, '', $overlapSeconds);
			$secret = $set['secret'];

			$db->setPreparedQuery("UPDATE `#__cbx_machine_access` SET `punchout_prev_until` = ? WHERE `id` = ?", array($set['previousUntil'], (int) $access->id));
			$db->query();

			self::parkSecret((int) $access->id, null, $secret);
		}
		elseif ($which === 'api_key') {

			if ((string) $access->auth_method !== self::AUTH_API_KEY) {
				throw new KenedoValidationException(KText::_('MACHINE_ACCESS_NOT_API_KEY', 'This access does not sign in with an API key.'));
			}

			$secret = self::mintApiKey($access);
			self::parkSecret((int) $access->id, $secret, null);
		}
		else {

			$client = ConfigboxOauthHelper::getClient((string) $access->client_id);
			$overlapSeconds = ConfigboxPunchoutHelper::normaliseOverlap($overlapSeconds);
			$until = ($overlapSeconds > 0 && !empty($access->secret_set_at)) ? KenedoTimeHelper::getFormattedOnly('+'.$overlapSeconds.' seconds', 'datetime') : null;

			$secret = ConfigboxApiTokenHelper::randomUrlToken(32);

			$db->setPreparedQuery("UPDATE `#__configbox_oauth_clients` SET `client_secret_hash` = ?, `client_secret_prev_hash` = ?, `client_secret_prev_until` = ?, `auth_method` = 'client_secret' WHERE `client_id` = ?", array(
				ConfigboxApiTokenHelper::hashSecret($secret),
				($until && $client) ? (string) $client->client_secret_hash : null,
				$until,
				(string) $access->client_id,
			));
			$db->query();

			$db->setPreparedQuery("UPDATE `#__cbx_machine_access` SET `secret_prev_until` = ?, `auth_method` = ? WHERE `id` = ?", array($until, self::AUTH_SECRET, (int) $access->id));
			$db->query();

			// Without an overlap, what the old secret fetched ends with it; with one, those tokens run
			// out by themselves (an hour at most). An API key is not one of them - it has its own
			// button, and the access does not use one any more.
			if (!$until) {
				self::revokeClientTokens($access);
			}
			self::dropApiKey($access);

			self::parkSecret((int) $access->id, $secret, null);
		}

		$firstTime = empty($access->secret_set_at);

		$db->setPreparedQuery("UPDATE `#__cbx_machine_access` SET `secret_set_at` = ?, `updated_at` = ? WHERE `id` = ?", array($now, $now, (int) $access->id));
		$db->query();

		$access = self::get($accessId);

		// Until when the replaced secret still works (an overlap the customer chose), else null.
		$previousUntil = ($which === 'punchout') ? $access->punchout_prev_until : (($which === 'client') ? $access->secret_prev_until : null);
		$previousUntil = $previousUntil ? (string) $previousUntil : null;

		if (!$firstTime || $which === 'punchout') {
			ConfigboxMachineAccessMail::tellSecretChanged($access, $cbUserId, $previousUntil);
		}

		if ($firstTime && $which === 'client') {
			self::dispatchEvent(ConfigboxWebhookEvents::MACHINE_ACCESS_CREATED, $access, $which);
		}
		else {
			self::dispatchEvent(ConfigboxWebhookEvents::MACHINE_ACCESS_SECRET_ROTATED, $access, $which, array('previousUntil' => $previousUntil));
		}

		return $secret;
	}

	/**
	 * Revokes the access tokens a system fetched, its API key left alone.
	 *
	 * @param object $access
	 */
	protected static function revokeClientTokens($access) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__configbox_api_tokens` SET `revoked` = 1 WHERE `client_id` = ? AND `revoked` = 0 AND `id` <> ?", array((string) $access->client_id, (int) $access->api_key_token_id));
		$db->query();
	}

	/**
	 * Revokes an access's API key, if it has one.
	 *
	 * @param object $access
	 */
	protected static function dropApiKey($access) {

		if (empty($access->api_key_token_id)) {
			return;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__configbox_api_tokens` SET `revoked` = 1 WHERE `id` = ?", array((int) $access->api_key_token_id));
		$db->query();
		$db->setPreparedQuery("UPDATE `#__cbx_machine_access` SET `api_key_token_id` = NULL, `api_key_set_at` = NULL WHERE `id` = ?", array((int) $access->id));
		$db->query();
		$access->api_key_token_id = null;
	}

	/**
	 * A new API key for an access (the old one ends at once): an access token of the access's client,
	 * with its scopes and its customer, that does not run out by itself - the company ends it with
	 * "New API key", another sign-in method or the end of the access. Sent in the X-CBX-Api-Key header;
	 * the address list and the limits apply as to every other call of the system.
	 *
	 * @param object $access
	 * @return string The key, shown once.
	 * @throws Exception
	 */
	protected static function mintApiKey($access) {

		$client = ConfigboxOauthHelper::getClient((string) $access->client_id);

		if (!$client || (int) $client->revoked === 1) {
			throw new KenedoValidationException(KText::_('MACHINE_ACCESS_NOT_YOURS', 'This access cannot be changed from your account.'));
		}

		self::dropApiKey($access);

		$scopes = array_values(array_filter(explode(',', (string) $client->scopes)));
		// Ten years: "until replaced". The expiry column needs a date.
		$minted = ConfigboxApiTokenHelper::mintForOauth('API key: '.$access->name, $scopes, (int) $client->cb_user_id, ConfigboxOauthHelper::getResourceUri(), (string) $client->client_id, 10 * 365 * 86400);
		$tokenId = (int) explode('_', $minted['token'])[1];
		ConfigboxApiTokenHelper::recordMaker($tokenId, ConfigboxApiTokenHelper::CREATED_VIA_SYSTEM);

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_machine_access` SET `api_key_token_id` = ?, `api_key_set_at` = ? WHERE `id` = ?", array($tokenId, KenedoTimeHelper::getFormattedOnly('now', 'datetime'), (int) $access->id));
		$db->query();
		$access->api_key_token_id = $tokenId;

		return $minted['token'];
	}

	/**
	 * How the system signs in: with its secret (client_secret_basic / _post), with a key it signs a
	 * short JWT with (private_key_jwt - the company registers the public key or a JWKS URL), or with an
	 * API key in a header (for Power Automate and other connectors that cannot fetch a token).
	 *
	 * Switching to the secret creates a new one (shown once); to an API key creates the key (shown
	 * once); to a key revokes the secret. Whatever the system used before stops working.
	 *
	 * @param int    $accessId
	 * @param int    $cbUserId
	 * @param string $method client_secret, private_key_jwt or api_key
	 * @param array  $fields public_key_pem, jwks_url (private_key_jwt)
	 * @return string|null The new secret or API key, or null for a key.
	 * @throws KenedoValidationException
	 */
	public static function setSignIn($accessId, $cbUserId, $method, array $fields = array()) {

		$access = self::get($accessId);

		if (!self::mayManage($access, $cbUserId) || $access->status !== self::STATUS_ACTIVE) {
			throw new KenedoValidationException(KText::_('MACHINE_ACCESS_NOT_YOURS', 'This access cannot be changed from your account.'));
		}

		if (!in_array($method, array(self::AUTH_SECRET, self::AUTH_KEY, self::AUTH_API_KEY), true)) {
			throw new KenedoValidationException(KText::_('MACHINE_ACCESS_AUTH_UNKNOWN', 'Please choose how the system signs in.'));
		}

		if ($method === self::AUTH_SECRET) {
			return self::newSecret($accessId, $cbUserId, 'client', 0);
		}

		$db = KenedoPlatform::getDb();
		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
		$result = null;

		if ($method === self::AUTH_KEY) {

			$pem = isset($fields['public_key_pem']) ? trim((string) $fields['public_key_pem']) : '';
			$jwksUrl = isset($fields['jwks_url']) ? trim((string) $fields['jwks_url']) : '';
			$problem = ConfigboxClientAssertion::checkRegistration($pem, $jwksUrl);

			if ($problem !== '') {
				throw new KenedoValidationException($problem, array(array('field' => ($pem !== '' || $jwksUrl === '') ? 'public_key_pem' : 'jwks_url', 'label' => KText::_('MACHINE_ACCESS_FIELD_PUBLIC_KEY', 'Public key'), 'message' => $problem)));
			}

			// The secret is replaced by one nobody knows: the client stays a machine client.
			$db->setPreparedQuery("UPDATE `#__configbox_oauth_clients` SET `auth_method` = 'private_key_jwt', `public_key_pem` = ?, `jwks_url` = ?, `jwks_cache` = NULL, `jwks_cached_at` = NULL,
				`client_secret_hash` = ?, `client_secret_prev_hash` = NULL, `client_secret_prev_until` = NULL WHERE `client_id` = ?", array(
				($pem !== '') ? $pem : null,
				($pem === '' && $jwksUrl !== '') ? $jwksUrl : null,
				ConfigboxApiTokenHelper::hashSecret(ConfigboxApiTokenHelper::randomUrlToken(32)),
				(string) $access->client_id,
			));
			$db->query();

			self::revokeClientTokens($access);
			self::dropApiKey($access);
		}
		else {

			$db->setPreparedQuery("UPDATE `#__configbox_oauth_clients` SET `auth_method` = 'api_key', `client_secret_hash` = ?, `client_secret_prev_hash` = NULL, `client_secret_prev_until` = NULL WHERE `client_id` = ?", array(
				ConfigboxApiTokenHelper::hashSecret(ConfigboxApiTokenHelper::randomUrlToken(32)),
				(string) $access->client_id,
			));
			$db->query();

			self::revokeClientTokens($access);
			$result = self::mintApiKey($access);
			self::parkSecret((int) $access->id, $result, null);
		}

		$db->setPreparedQuery("UPDATE `#__cbx_machine_access` SET `auth_method` = ?, `secret_prev_until` = NULL, `secret_set_at` = ?, `updated_at` = ? WHERE `id` = ?", array($method, $now, $now, (int) $access->id));
		$db->query();

		$access = self::get($accessId);
		ConfigboxMachineAccessMail::tellSecretChanged($access, $cbUserId);
		self::dispatchEvent(ConfigboxWebhookEvents::MACHINE_ACCESS_SECRET_ROTATED, $access, 'sign_in:'.$method);

		return $result;
	}

	/**
	 * The limits and the address list of an active access, as its company changes them.
	 *
	 * @param int   $accessId
	 * @param int   $cbUserId
	 * @param array $fields order_limit_net, order_limit_month_net, ip_allowlist
	 * @return object The access.
	 * @throws KenedoValidationException
	 */
	public static function saveSettings($accessId, $cbUserId, array $fields) {

		$access = self::get($accessId);

		if (!self::mayManage($access, $cbUserId) || !in_array($access->status, array(self::STATUS_ACTIVE, self::STATUS_PENDING), true)) {
			throw new KenedoValidationException(KText::_('MACHINE_ACCESS_NOT_YOURS', 'This access cannot be changed from your account.'));
		}

		$issues = array();
		$limits = array();

		foreach (array('order_limit_net', 'order_limit_month_net') as $field) {
			$value = isset($fields[$field]) ? trim((string) $fields[$field]) : '';
			if ($value !== '' && ConfigboxCommerce2Mandate::normaliseLimit($value) === null) {
				$issues[] = array('field' => $field, 'label' => $field, 'message' => KText::_('MACHINE_ACCESS_LIMIT_INVALID', 'Please enter an amount above zero, or leave the field empty for no limit.'));
			}
			$limits[$field] = ($access->powers === self::POWER_ORDERS) ? ConfigboxCommerce2Mandate::normaliseLimit($value) : null;
		}

		$allow = self::parseAllowList(isset($fields['ip_allowlist']) ? (string) $fields['ip_allowlist'] : '');

		if ($allow['invalid']) {
			$issues[] = array('field' => 'ip_allowlist', 'label' => 'ip_allowlist', 'message' => sprintf(KText::_('MACHINE_ACCESS_IP_INVALID', 'These are not addresses or address ranges: %s'), implode(', ', $allow['invalid'])));
		}

		if ($issues) {
			throw new KenedoValidationException($issues[0]['message'], $issues);
		}

		// Spelled out: taking a limit off writes NULL, which updateObject() leaves alone.
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_machine_access` SET `order_limit_net` = ?, `order_limit_month_net` = ?, `ip_allowlist` = ?, `updated_at` = ? WHERE `id` = ?", array(
			$limits['order_limit_net'], $limits['order_limit_month_net'], $allow['entries'] ? implode("\n", $allow['entries']) : null,
			KenedoTimeHelper::getFormattedOnly('now', 'datetime'), (int) $access->id,
		));
		$db->query();

		$access = self::get($accessId);

		if ($access->status === self::STATUS_ACTIVE) {
			if ($access->kind === self::KIND_COMPANY && $access->service_party_id) {
				self::writeMemberLimits($access, (int) $access->service_party_id);
			}
			else {
				$db->setPreparedQuery("UPDATE `#__configbox_oauth_clients` SET `order_limit_net` = ? WHERE `client_id` = ?", array($access->order_limit_net, (string) $access->client_id));
				$db->query();
				self::writeConnectionMonthLimit((string) $access->client_id, (int) $access->service_cb_user_id, $access->order_limit_month_net);
			}
		}

		return $access;
	}

	/**
	 * Ends an access: the client is switched off with its tokens, the PunchOut account too, the
	 * system's account leaves the company (its documents stay). A request that waits is withdrawn.
	 *
	 * @param int    $accessId
	 * @param string $by       customer | store
	 * @param int    $cbUserId The customer doing it (for `customer`).
	 * @return object The access.
	 * @throws KenedoValidationException
	 */
	public static function revoke($accessId, $by = 'customer', $cbUserId = 0) {

		$access = self::get($accessId);

		if (!$access || ($by === 'customer' && !self::mayManage($access, $cbUserId))) {
			throw new KenedoValidationException(KText::_('MACHINE_ACCESS_NOT_YOURS', 'This access cannot be changed from your account.'));
		}

		if (!in_array($access->status, array(self::STATUS_ACTIVE, self::STATUS_PENDING), true)) {
			throw new KenedoValidationException(KText::_('MACHINE_ACCESS_ENDED_ALREADY', 'This access has ended already.'));
		}

		$db = KenedoPlatform::getDb();
		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');

		if (!empty($access->client_id)) {
			ConfigboxOauthHelper::revokeMachineClient((string) $access->client_id);
		}

		if (!empty($access->punchout_account_id)) {
			ConfigboxPunchoutHelper::revokeAccount((int) $access->punchout_account_id);
		}

		if ($access->kind !== self::KIND_PERSONAL && !empty($access->service_party_id)) {
			$db->setPreparedQuery("UPDATE `#__cbx_party_relationship` SET `valid_to` = ?, `updated_at` = ? WHERE `from_party_id` = ? AND `relation` = 'works_at' AND `valid_to` IS NULL",
				array($now, $now, (int) $access->service_party_id));
			$db->query();
			ConfigboxCommerce2Mandate::flushCache();
			ConfigboxCommerce2Partner::flushCache();
			ConfigboxCommerce2Company::flushCache();
		}

		$db->setPreparedQuery("UPDATE `#__cbx_machine_access` SET `status` = 'revoked', `revoked_at` = ?, `revoked_by` = ?, `updated_at` = ? WHERE `id` = ?", array($now, ($by === 'store') ? 'store' : 'customer', $now, (int) $access->id));
		$db->query();

		$access = self::get($accessId);

		ConfigboxMachineAccessMail::tellRevoked($access, $by);
		self::dispatchEvent(ConfigboxWebhookEvents::MACHINE_ACCESS_REVOKED, $access, $by);

		return $access;
	}

	// ================================================================================================
	// The secret, once
	// ================================================================================================

	/**
	 * Keeps a new secret for the next rendering of the page, which shows it once and forgets it.
	 */
	protected static function parkSecret($accessId, $secret, $punchoutSecret) {

		$parked = (array) KSession::get(self::SECRET_SESSION_KEY, array(), 'com_configbox');
		$entry = isset($parked[$accessId]) ? (array) $parked[$accessId] : array();

		if ($secret !== null) {
			$entry['secret'] = (string) $secret;
		}
		if ($punchoutSecret !== null) {
			$entry['punchoutSecret'] = (string) $punchoutSecret;
		}

		$parked[$accessId] = $entry;
		KSession::set(self::SECRET_SESSION_KEY, $parked, 'com_configbox');
	}

	/**
	 * @return array access id => array(secret?, punchoutSecret?) - and forgotten from here on.
	 */
	public static function takeParkedSecrets() {
		$parked = (array) KSession::get(self::SECRET_SESSION_KEY, array(), 'com_configbox');
		KSession::set(self::SECRET_SESSION_KEY, array(), 'com_configbox');
		return $parked;
	}

	// ================================================================================================
	// What the purchasing system needs
	// ================================================================================================

	/**
	 * The values to enter in the purchasing system, for this site.
	 *
	 * @param object $access
	 * @return array
	 */
	public static function getSetupValues($access) {

		$scopes = array();
		if (!empty($access->client_id)) {
			$client = ConfigboxOauthHelper::getClient((string) $access->client_id);
			$scopes = $client ? array_values(array_filter(explode(',', (string) $client->scopes))) : array();
		}

		$issuer = ConfigboxOauthHelper::getIssuer();

		$authMethod = !empty($access->auth_method) ? (string) $access->auth_method : self::AUTH_SECRET;

		$values = array(
			'clientId'       => (string) $access->client_id,
			'tokenUrl'       => ConfigboxOauthHelper::getEndpoint('token'),
			'grantType'      => 'client_credentials',
			'authMethod'     => $authMethod,
			'authMethods'    => ($authMethod === self::AUTH_KEY) ? 'private_key_jwt' : (($authMethod === self::AUTH_API_KEY) ? 'api_key' : 'client_secret_basic, client_secret_post'),
			'apiKeyHeader'   => self::API_KEY_HEADER,
			'audience'       => ConfigboxOauthHelper::getEndpoint('token'),
			'algorithms'     => implode(', ', array_keys(ConfigboxClientAssertion::ALGORITHMS)),
			'scope'          => implode(' ', $scopes),
			'resource'       => ConfigboxOauthHelper::getResourceUri(),
			'mcpUrl'         => ConfigboxOauthHelper::getResourceUri(),
			'apiUrl'         => $issuer.'/cbx-api/v1/',
			'metadataUrl'    => $issuer.'/.well-known/oauth-authorization-server',
			'punchout'       => null,
		);

		if (!empty($access->punchout_account_id)) {

			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT `id`, `protocol`, `identity`, `published` FROM `#__cbx_punchout_account` WHERE `id` = ?", array((int) $access->punchout_account_id));
			$account = $db->loadObject();

			if ($account) {
				$values['punchout'] = array(
					'protocol' => (string) $account->protocol,
					'url'      => $issuer.'/cbx-api/punchout/'.(($account->protocol === 'oci') ? 'oci' : 'cxml'),
					'identity' => (string) $account->identity,
				);
			}
		}

		return $values;
	}

	/**
	 * The command line a technician runs to see that the system's secret works: one token request.
	 *
	 * @param object $access
	 * @return string
	 */
	public static function getTestCommand($access) {
		if ((string) $access->auth_method === self::AUTH_API_KEY) {
			return 'curl -s -H "'.self::API_KEY_HEADER.': YOUR_API_KEY" '.ConfigboxOauthHelper::getIssuer().'/cbx-api/v1/';
		}
		return 'curl -s -u "'.$access->client_id.':YOUR_SECRET" -d grant_type=client_credentials '.ConfigboxOauthHelper::getEndpoint('token');
	}

	/**
	 * "Check the setup": every gate a call of the system passes, asked now, in words. The secret
	 * itself cannot be checked here - only its hash is kept; getTestCommand() is how it is tried.
	 *
	 * @param object $access
	 * @return array[] label, ok (bool), text
	 */
	public static function checkSetup($access) {

		$checks = array();
		$add = function($label, $ok, $text) use (&$checks) { $checks[] = array('label' => $label, 'ok' => (bool) $ok, 'text' => $text); };

		$active = ($access->status === self::STATUS_ACTIVE);
		$add(KText::_('MACHINE_ACCESS_CHECK_ACTIVE', 'The access is active'), $active, $active ? '' : KText::_('MACHINE_ACCESS_CHECK_ACTIVE_NO', 'It waits for approval or has ended.'));

		$client = !empty($access->client_id) ? ConfigboxOauthHelper::getClient((string) $access->client_id) : null;
		$clientOk = ($client && (int) $client->revoked === 0);
		$add(KText::_('MACHINE_ACCESS_CHECK_CLIENT', 'The client ID is valid'), $clientOk, $clientOk ? '' : KText::_('MACHINE_ACCESS_CHECK_CLIENT_NO', 'The client is switched off.'));

		$secretOk = !empty($access->secret_set_at);
		$add(KText::_('MACHINE_ACCESS_CHECK_SECRET', 'A secret was created'), $secretOk, $secretOk ? '' : KText::_('MACHINE_ACCESS_CHECK_SECRET_NO', 'Create the secret and enter it in your system.'));

		$serviceId = (int) $access->service_cb_user_id;
		$mayUse = ($serviceId > 0 && (!ConfigboxAgentAccess::isSwitchedOn() || ConfigboxAgentAccess::mayUseAgents($serviceId)));
		$add(KText::_('MACHINE_ACCESS_CHECK_ALLOWED', 'The shop lets the system in'), $mayUse, $mayUse ? '' : ($serviceId ? ConfigboxAgentAccess::getRefusal($serviceId) : ''));

		if ($access->kind !== self::KIND_PERSONAL) {
			$memberOk = false;
			if (!empty($access->service_party_id)) {
				$ids = ConfigboxCommerce2Party::getOrganizationIds((int) $access->service_party_id);
				$memberOk = in_array((int) $access->company_party_id, $ids, true);
			}
			$add(KText::_('MACHINE_ACCESS_CHECK_MEMBER', 'The system belongs to your company'), $memberOk, $memberOk ? '' : KText::_('MACHINE_ACCESS_CHECK_MEMBER_NO', 'Its account is not in the company any more.'));
		}

		$entries = self::parseAllowList((string) $access->ip_allowlist);
		$add(KText::_('MACHINE_ACCESS_CHECK_IP', 'Addresses'), true, $entries['entries']
			? sprintf(KText::_('MACHINE_ACCESS_CHECK_IP_LIST', 'Only from: %s'), implode(', ', $entries['entries']))
			: KText::_('MACHINE_ACCESS_CHECK_IP_ANY', 'From any address.'));

		return $checks;
	}

	/**
	 * @param object $access
	 * @return string|null When the system last fetched a token or called, UTC.
	 */
	public static function getLastUsed($access) {

		if (empty($access->client_id)) {
			return null;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT MAX(GREATEST(COALESCE(`last_used`, `created`), `created`)) FROM `#__configbox_api_tokens` WHERE `client_id` = ?", array((string) $access->client_id));
		$value = $db->loadResult();

		if (!empty($access->punchout_account_id)) {
			$db->setPreparedQuery("SELECT `last_used` FROM `#__cbx_punchout_account` WHERE `id` = ?", array((int) $access->punchout_account_id));
			$punchout = $db->loadResult();
			if ($punchout && (!$value || strcmp((string) $punchout, (string) $value) > 0)) {
				$value = $punchout;
			}
		}

		return $value ? (string) $value : null;
	}

	// ================================================================================================
	// The address list
	// ================================================================================================

	/**
	 * @param string $text One address or range per line (or separated by commas or spaces): 203.0.113.7,
	 *                     203.0.113.0/24, 2001:db8::/32
	 * @return array entries (string[]), invalid (string[])
	 */
	public static function parseAllowList($text) {

		$out = array('entries' => array(), 'invalid' => array());

		foreach (preg_split('/[\s,;]+/', trim((string) $text)) as $entry) {

			if ($entry === '') {
				continue;
			}

			$parts = explode('/', $entry, 2);
			$ip = $parts[0];
			$valid = (filter_var($ip, FILTER_VALIDATE_IP) !== false);

			if ($valid && isset($parts[1])) {
				$max = (strpos($ip, ':') !== false) ? 128 : 32;
				$valid = (ctype_digit($parts[1]) && (int) $parts[1] <= $max);
			}

			if ($valid) {
				if (!in_array($entry, $out['entries'], true)) {
					$out['entries'][] = $entry;
				}
			}
			else {
				$out['invalid'][] = $entry;
			}
		}

		return $out;
	}

	/**
	 * @param string $ip
	 * @param string $entry An address or a range (CIDR)
	 * @return bool
	 */
	public static function addressMatches($ip, $entry) {

		$parts = explode('/', $entry, 2);
		$net = @inet_pton($parts[0]);
		$addr = @inet_pton((string) $ip);

		if ($net === false || $addr === false || strlen($net) !== strlen($addr)) {
			return false;
		}

		$bits = isset($parts[1]) ? (int) $parts[1] : strlen($net) * 8;
		$bytes = intdiv($bits, 8);

		if (substr($net, 0, $bytes) !== substr($addr, 0, $bytes)) {
			return false;
		}

		$rest = $bits % 8;

		if ($rest === 0) {
			return true;
		}

		$mask = (0xFF << (8 - $rest)) & 0xFF;

		return ((ord($net[$bytes]) & $mask) === (ord($addr[$bytes]) & $mask));
	}

	/**
	 * Whether the caller of this request may use this client: its access lists no address, or the
	 * caller's (REMOTE_ADDR only - a forwarded-for header is the caller's to write) is on the list.
	 *
	 * @param string $clientId
	 * @return bool
	 */
	public static function isAddressAllowed($clientId) {

		if ((string) $clientId === '' || strpos((string) $clientId, ConfigboxOauthHelper::MACHINE_PREFIX) !== 0) {
			return true;
		}

		$access = self::getByClientId($clientId);

		if (!$access) {
			return true;
		}

		$list = self::parseAllowList((string) $access->ip_allowlist);

		if (!$list['entries']) {
			return true;
		}

		$ip = isset($_SERVER['REMOTE_ADDR']) ? (string) $_SERVER['REMOTE_ADDR'] : '';

		foreach ($list['entries'] as $entry) {
			if (self::addressMatches($ip, $entry)) {
				return true;
			}
		}

		return false;
	}

	// ================================================================================================
	// Approvals above a sales partner's system's limit
	// ================================================================================================

	/**
	 * Who decides an order a system parked above its own limit, where it is no company's buyer: the
	 * people of its sales partner (a system cannot sign in to approve). null when the requester is
	 * no such system - the ordinary rules apply.
	 *
	 * @param int $requesterPartyId
	 * @return int[]|null party ids
	 */
	public static function getDeciderPartyIds($requesterPartyId) {

		$access = self::getByServiceParty($requesterPartyId);

		if (!$access || $access->kind !== self::KIND_PARTNER) {
			return null;
		}

		$ids = array();

		foreach (ConfigboxCommerce2Party::getMemberIds((int) $access->company_party_id) as $partyId) {
			if ((int) $partyId !== (int) $requesterPartyId && !self::getByServiceParty($partyId)) {
				$ids[] = (int) $partyId;
			}
		}

		return $ids;
	}

	/** Forget the systems read for people - after a system account was made. */
	public static function flushCache() {
		self::$memoDecidedBy = array();
		self::$memoOwnedBy = array();
	}

	/** @var array party id => int[] (memo of getSystemPartyIdsDecidedBy()) */
	protected static $memoDecidedBy = array();

	/** @var array party id => int[] (memo of getSystemPartyIdsOwnedBy()) */
	protected static $memoOwnedBy = array();

	/**
	 * The other way round from getDeciderPartyIds(): the accounts of the sales partner systems whose
	 * parked orders this person decides - every partner-kind system of the partners they work at, unless
	 * the person is a system themselves. Read by the "own documents" visibility of a partner's employee
	 * (ConfigboxCommerce2PartnerTeam::ownDocumentsCondition()), so whoever is asked to decide can see
	 * what they decide. Keep the two in step.
	 *
	 * @param int $personPartyId
	 * @return int[] service party ids
	 */
	public static function getSystemPartyIdsDecidedBy($personPartyId) {

		$personPartyId = (int) $personPartyId;

		if ($personPartyId <= 0) {
			return array();
		}

		if (!array_key_exists($personPartyId, self::$memoDecidedBy)) {

			$ids = array();

			if (ConfigboxUpdateHelper::tableExists('#__cbx_machine_access') && !self::getByServiceParty($personPartyId)) {
				$db = KenedoPlatform::getDb();
				$db->setPreparedQuery("SELECT DISTINCT a.`service_party_id`
					FROM `#__cbx_machine_access` AS a
					JOIN `#__cbx_party_relationship` AS r ON r.`to_party_id` = a.`company_party_id` AND r.`from_party_id` = :person
						AND r.`relation` = 'works_at' AND (r.`valid_to` IS NULL OR r.`valid_to` > UTC_TIMESTAMP())
					WHERE a.`kind` = 'partner' AND a.`service_party_id` IS NOT NULL AND a.`service_party_id` != :person2",
					array('person' => $personPartyId, 'person2' => $personPartyId));
				$ids = array_map('intval', (array) $db->loadResultList());
			}

			self::$memoDecidedBy[$personPartyId] = $ids;
		}

		return self::$memoDecidedBy[$personPartyId];
	}

	/**
	 * The accounts of the sales partner systems this person set up (whatever their state now: what a
	 * system raised before it was ended stays the person's to see). Read by the "own documents"
	 * visibility of a partner's employee - a system's quotes and orders are its owner's own.
	 *
	 * @param int $personPartyId
	 * @return int[] service party ids
	 */
	public static function getSystemPartyIdsOwnedBy($personPartyId) {

		$personPartyId = (int) $personPartyId;

		if ($personPartyId <= 0) {
			return array();
		}

		if (!array_key_exists($personPartyId, self::$memoOwnedBy)) {
			if (ConfigboxUpdateHelper::tableExists('#__cbx_machine_access') == false) {
				return array();
			}
			$db = KenedoPlatform::getDb();
			$db->setPreparedQuery("SELECT DISTINCT `service_party_id` FROM `#__cbx_machine_access`
				WHERE `owner_party_id` = :person AND `kind` = 'partner' AND `service_party_id` IS NOT NULL",
				array('person' => $personPartyId));
			self::$memoOwnedBy[$personPartyId] = array_map('intval', (array) $db->loadResultList());
		}

		return self::$memoOwnedBy[$personPartyId];
	}

	// ================================================================================================
	// The back office's queue
	// ================================================================================================

	/** @return int */
	public static function countPending() {

		if (ConfigboxUpdateHelper::tableExists('#__cbx_machine_access') == false) {
			return 0;
		}

		return count(self::getPendingRequests());
	}

	/**
	 * The requests waiting, oldest first, that the back-office user may see: staff all; a regional
	 * sales manager those whose decision is theirs (where the store lets managers decide).
	 *
	 * @return object[]
	 */
	public static function getPendingRequests() {

		$rows = self::load("a.`status` = 'pending'");

		if (ConfigboxCommerce2ManagerScope::isRestricted()) {
			$rows = array_values(array_filter($rows, function($row) { return self::mayDecide($row); }));
		}

		return $rows;
	}

	/**
	 * Whether the back-office user may decide this request: staff always; a regional sales manager
	 * where the store lets the managers decide (ConfigboxAgentAccess::mayDecideRequest(), since 3.8.80).
	 *
	 * @param object $access
	 * @return bool
	 */
	public static function mayDecide($access) {

		if (ConfigboxCommerce2ManagerScope::isRestricted() == false) {
			return true;
		}

		if (method_exists('ConfigboxAgentAccess', 'mayDecideRequest')) {
			$request = new stdClass();
			$request->cb_user_id = (int) $access->owner_cb_user_id;
			return (bool) ConfigboxAgentAccess::mayDecideRequest($request);
		}

		return false;
	}

	/** @return bool Whether Account requests has this kind to show. */
	public static function hasQueue() {
		return (ConfigboxAgentAccess::isSwitchedOn() && (self::anyOnRequest() || self::countPending() > 0));
	}

	/** @return bool */
	protected static function anyOnRequest() {

		if (method_exists('ConfigboxAgentAccess', 'anyOnRequest')) {
			return (bool) ConfigboxAgentAccess::anyOnRequest();
		}

		return (ConfigboxAgentAccess::getMode() === ConfigboxAgentAccess::MODE_ON_REQUEST);
	}

	/**
	 * The waiting requests as the Account requests screen lists them.
	 *
	 * @return object[]
	 */
	public static function getQueueRows() {

		$rows = self::getPendingRequests();

		foreach ($rows as $row) {
			$row->request_type = self::REQUEST_TYPE;
			$row->display_name = (string) $row->requested_by_name;
			$row->email = (string) $row->requested_by_email;
			$row->created_at = $row->requested_at;
			$row->company_name = ($row->company_name !== '') ? $row->company_name : (string) $row->requested_by_name;
			$row->info = array();
			$row->similar = array();
		}

		return $rows;
	}

	// ================================================================================================
	// Webhooks
	// ================================================================================================

	/**
	 * @param object $access
	 * @return array An access as a program reads it. Never a secret.
	 */
	public static function project($access) {
		return array(
			'id'               => (int) $access->id,
			'kind'             => (string) $access->kind,
			'name'             => (string) $access->name,
			'software'         => ($access->software !== null) ? (string) $access->software : null,
			'purpose'          => (string) $access->purpose,
			'company'          => ($access->company_name !== '') ? (string) $access->company_name : null,
			'requestedBy'      => array('customerId' => (int) $access->owner_cb_user_id, 'name' => (string) $access->requested_by_name, 'email' => (string) $access->requested_by_email),
			'technicalContact' => array('name' => (string) $access->contact_name, 'email' => (string) $access->contact_email),
			'volume'           => ($access->volume !== null) ? (string) $access->volume : null,
			'powers'           => (string) $access->powers,
			'orderLimitNet'    => ($access->order_limit_net !== null) ? number_format((float) $access->order_limit_net, 2, '.', '') : null,
			'orderLimitMonthNet' => ($access->order_limit_month_net !== null) ? number_format((float) $access->order_limit_month_net, 2, '.', '') : null,
			'punchout'         => ($access->punchout_protocol !== null) ? (string) $access->punchout_protocol : null,
			'ipAllowList'      => self::parseAllowList((string) $access->ip_allowlist)['entries'],
			'status'           => (string) $access->status,
			'clientId'         => ($access->client_id !== null) ? (string) $access->client_id : null,
			'decisionNote'     => ($access->decision_note !== null) ? (string) $access->decision_note : null,
			'requestedAt'      => $access->requested_at,
			'decidedAt'        => $access->decided_at,
			'revokedAt'        => $access->revoked_at,
		);
	}

	protected static function dispatchEvent($event, $access, $what, array $context = array()) {
		// The canonical envelope (ConfigboxWebhookEvents::emit): the resource is the machine-access
		// resource exactly as GET /v1/commerce/machine-accesses/{id} returns it; `what` says which
		// part of the lifecycle (approved/declined, client/punchout, customer/store).
		$context = array_merge(array('what' => (string) $what), $context);
		if ($event === ConfigboxWebhookEvents::MACHINE_ACCESS_DECIDED && (string) $access->decision_note !== '') {
			$context['note'] = (string) $access->decision_note;
		}
		ConfigboxWebhookEvents::emit($event, (int) $access->id, array(), $context, $what.':'.microtime(true));
	}

	// ================================================================================================
	// Links
	// ================================================================================================

	/** @return string The customer's page (the AI agents section), absolute. */
	public static function getPageUrl() {
		return ConfigboxAgentAccess::getPageUrl().'#machine-access';
	}

	/** @return string The storefront task's link, before routing. */
	public static function getTaskLink($task) {
		return 'index.php?option=com_configbox&controller=machineaccess&task='.$task;
	}

}

/**
 * The e-mails around system accesses. Plain text in the store's e-mail frame, never fatal - the rules
 * (and the test seam `ConfigboxCommerce2PartnerMail::$dispatched`) of the other request mails.
 */
class ConfigboxMachineAccessMail extends ConfigboxAgentAccessMail {

	/**
	 * @param object $access
	 * @return string[] Who on the customer's side hears about it: the person who asked and the technical contact.
	 */
	protected static function customerRecipients($access) {
		$list = array();
		foreach (array((string) $access->requested_by_email, (string) $access->contact_email) as $address) {
			$address = trim($address);
			if ($address !== '' && filter_var($address, FILTER_VALIDATE_EMAIL) !== false && !in_array($address, $list, true)) {
				$list[] = $address;
			}
		}
		return $list;
	}

	protected static function values($access) {
		return array(
			'{name}'      => (string) $access->requested_by_name,
			'{access}'    => (string) $access->name,
			'{company}'   => ($access->company_name !== '') ? (string) $access->company_name : (string) $access->requested_by_name,
			'{shop_name}' => self::shopName(),
			'{page_url}'  => ConfigboxMachineAccess::getPageUrl(),
			'{message}'   => trim((string) $access->decision_note),
		);
	}

	public static function notifyStoreOfRequest($access) {

		return self::guarded('store notification about system access request '.(int) $access->id, function() use ($access) {

			$powers = ConfigboxMachineAccess::getPowers();
			$lines = array(
				sprintf(KText::_('MACHINE_ACCESS_MAIL_STORE_INTRO', '%1$s asks for an access for a system that works in your shop without a person: %2$s.'),
					$access->requested_by_name.(($access->company_name !== '') ? ' ('.$access->company_name.')' : ''), $access->name),
				'',
				KText::_('MACHINE_ACCESS_FIELD_SOFTWARE', 'Which software').': '.(string) $access->software,
				KText::_('MACHINE_ACCESS_FIELD_POWERS', 'What it may do').': '.(isset($powers[$access->powers]) ? $powers[$access->powers] : $access->powers),
				KText::_('MACHINE_ACCESS_FIELD_CONTACT', 'Technical contact').': '.trim($access->contact_name.' <'.$access->contact_email.'>'),
				KText::_('MACHINE_ACCESS_FIELD_VOLUME', 'Expected volume').': '.(string) $access->volume,
				KText::_('MACHINE_ACCESS_FIELD_PURPOSE', 'What it should do').':',
				(string) $access->purpose,
				'',
			);

			$url = self::backOfficeUrl('&controller=companies&show=requests&request_type='.ConfigboxMachineAccess::REQUEST_TYPE);
			$lines[] = ($url !== '')
				? KText::_('MACHINE_ACCESS_MAIL_STORE_DECIDE', 'Approve or decline the request here:')."\n".$url
				: KText::_('MACHINE_ACCESS_MAIL_STORE_DECIDE_NO_LINK', 'Approve or decline the request in the back office under Account requests.');

			$recipients = method_exists('ConfigboxAgentAccess', 'getRequestNotifyAddresses')
				? ConfigboxAgentAccess::getRequestNotifyAddresses((int) $access->owner_cb_user_id)
				: ConfigboxAgentAccess::getNotifyAddresses();

			return self::sendToAll($recipients, sprintf(KText::_('MACHINE_ACCESS_MAIL_STORE_SUBJECT', 'System access requested: %s'), $access->name), implode("\n", $lines));
		});
	}

	public static function confirmRequest($access) {

		return self::guarded('confirmation of system access request '.(int) $access->id, function() use ($access) {
			$values = self::values($access);
			return self::sendToAll(self::customerRecipients($access),
				strtr(KText::_('MACHINE_ACCESS_MAIL_RECEIVED_SUBJECT', 'Your request for a system access at {shop_name}'), $values),
				strtr(KText::_('MACHINE_ACCESS_MAIL_RECEIVED_BODY', "Hello,\n\nwe have received the request for an access for {access} ({company}).\n\nWe will look at it and write to you as soon as it is decided.\n\nYou can see the request here: {page_url}\n\nBest regards\n{shop_name}"), $values));
		});
	}

	public static function sendDecision($access) {

		return self::guarded('decision on system access '.(int) $access->id, function() use ($access) {

			$values = self::values($access);

			if ($access->status === ConfigboxMachineAccess::STATUS_ACTIVE) {
				$subject = KText::_('MACHINE_ACCESS_MAIL_APPROVED_SUBJECT', 'The access for {access} is ready at {shop_name}');
				$body = KText::_('MACHINE_ACCESS_MAIL_APPROVED_BODY', "Hello,\n\nwe have approved the access for {access} ({company}).\n\n{message}\n\nThe next step is yours: open the page below, create the secret and enter it with the other values in your system.\n{page_url}\n\nBest regards\n{shop_name}");
			}
			else {
				$subject = KText::_('MACHINE_ACCESS_MAIL_DECLINED_SUBJECT', 'About your request for a system access at {shop_name}');
				$body = KText::_('MACHINE_ACCESS_MAIL_DECLINED_BODY', "Hello,\n\nwe have looked at the request for an access for {access} ({company}) and cannot approve it.\n\n{message}\n\nBest regards\n{shop_name}");
			}

			return self::sendToAll(self::customerRecipients($access), strtr($subject, $values), strtr($body, $values));
		});
	}

	public static function tellCreated($access) {

		return self::guarded('creation of system access '.(int) $access->id, function() use ($access) {
			$values = self::values($access);
			return self::sendToAll(self::customerRecipients($access),
				strtr(KText::_('MACHINE_ACCESS_MAIL_CREATED_SUBJECT', 'An access for {access} was set up at {shop_name}'), $values),
				strtr(KText::_('MACHINE_ACCESS_MAIL_CREATED_BODY', "Hello,\n\nan access for the system {access} ({company}) was set up in our shop. Its secret was shown once to the person who set it up.\n\nYou can see the access, check it and revoke it here: {page_url}\n\nBest regards\n{shop_name}"), $values));
		});
	}

	/**
	 * @param object $access
	 * @param int $cbUserId
	 * @param string|null $previousUntil When the replaced secret still works until a time (an overlap), that time.
	 */
	public static function tellSecretChanged($access, $cbUserId, $previousUntil = null) {

		return self::guarded('new secret of system access '.(int) $access->id, function() use ($access, $previousUntil) {
			$values = self::values($access);
			if ($previousUntil) {
				$values['{until}'] = KenedoTimeHelper::getFormatted($previousUntil);
				$body = KText::_('MACHINE_ACCESS_MAIL_ROTATED_OVERLAP_BODY', "Hello,\n\na new secret was created for the access of {access} ({company}). The old secret keeps working until {until}: enter the new one in the system before then.\n\nIf you did not expect this, look at the access here: {page_url}\n\nBest regards\n{shop_name}");
			}
			else {
				$body = KText::_('MACHINE_ACCESS_MAIL_ROTATED_BODY', "Hello,\n\na new secret was created for the access of {access} ({company}). The old secret does not work any more: enter the new one in the system.\n\nIf you did not expect this, look at the access here: {page_url}\n\nBest regards\n{shop_name}");
			}
			return self::sendToAll(self::customerRecipients($access),
				strtr(KText::_('MACHINE_ACCESS_MAIL_ROTATED_SUBJECT', 'New secret for {access} at {shop_name}'), $values),
				strtr($body, $values));
		});
	}

	public static function tellRevoked($access, $by) {

		return self::guarded('revocation of system access '.(int) $access->id, function() use ($access, $by) {

			$values = self::values($access);
			$sent = self::sendToAll(self::customerRecipients($access),
				strtr(KText::_('MACHINE_ACCESS_MAIL_REVOKED_SUBJECT', 'The access for {access} at {shop_name} has ended'), $values),
				strtr(($by === 'store')
					? KText::_('MACHINE_ACCESS_MAIL_REVOKED_BY_STORE_BODY', "Hello,\n\nwe have ended the access of {access} ({company}). The system cannot sign in any more.\n\nPlease contact us if you have questions.\n\nBest regards\n{shop_name}")
					: KText::_('MACHINE_ACCESS_MAIL_REVOKED_BODY', "Hello,\n\nthe access of {access} ({company}) was ended from your account. The system cannot sign in any more.\n\nBest regards\n{shop_name}"), $values));

			if ($by !== 'store') {
				self::sendToAll(ConfigboxAgentAccess::getNotifyAddresses(), sprintf(KText::_('MACHINE_ACCESS_MAIL_STORE_REVOKED_SUBJECT', 'System access ended by the customer: %s'), $access->name),
					sprintf(KText::_('MACHINE_ACCESS_MAIL_STORE_REVOKED_BODY', 'The access of %1$s for %2$s was ended by the customer.'), $access->name, $values['{company}']));
			}

			return $sent;
		});
	}

}
