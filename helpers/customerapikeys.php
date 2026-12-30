<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Customer API keys: keys customers and the people of sales partners issue themselves, in the
 * customer or partner area, for their own scripts and systems.
 *
 * WHAT A KEY IS. A row in #__cbx_api_tokens like every other key - hashed, verified and revoked
 * by ConfigboxApiTokenHelper - with `kind` = 'customer' (migration 3.8.160). It is bound to ONE person
 * (cb_user_id) and acts as that person:
 *
 *   - a customer's key sees what that customer sees: their own quotes and orders, and - in a buying
 *     company - their colleagues' (the same visibility the customer area has);
 *   - a sales partner person's key sees the partner's customers and their quotes, nothing else;
 *   - a company administrator may issue a key for a colleague; it is bound to the colleague and stops
 *     working when the issuer is no longer the company's administrator or the colleague left.
 *
 * WHERE IT WORKS. /cbx-api/v1/my/* (read-only REST over the person's documents), the API index and
 * the storefront MCP tools (/cbx-api/mcp) at the key's level. ANYWHERE ELSE it is refused by the
 * router before any scope is looked at (ConfigboxControllerApiv1::authenticateAnyScope()) - default
 * deny, so an endpoint added later is closed to customer keys until somebody opens it on purpose.
 * Its scopes are storefront scopes only, so even without that gate no back-office entity, commerce
 * resource or materials endpoint would accept it; the gate is the second wall, not the only one.
 *
 * PRESETS, NOT RAW SCOPES. A key is made from a named preset that fits a real use (the table in
 * docs/technical/com_configbox_api_tokens_and_scopes.md, "Customer and partner keys"): the four
 * cumulative levels of the AI agent permission (ConfigboxAgentPermission, job U - "See products and
 * prices" < "Configure products and fill the cart" < "Configure products and request quotes" <
 * "Order - within the limits"), two for sales partners, and `custom` for picking the party-side
 * scopes one by one. The preset's key is stored in `level`; the scopes are stored explicitly like on
 * every token, so a preset can change later without touching a key. Until ConfigboxAgentPermission
 * narrows the MCP tools by level, `configure` and `quotes` carry the same scopes (shop:manage).
 *
 * SAFETY ON EVERY REQUEST (checkRequest()): the expiry (a key always has one, at most a year), the
 * optional address list, the store's and the account's permission for machine access
 * (ConfigboxAgentAccess::mayUseAgents() - the same switch the AI agents follow, so blocking an
 * account stops its keys at once), and for a key a company administrator issued: that the issuer is
 * still the holder's company administrator. Plus a request limit per key (rate limit `customer_key`).
 */
class ConfigboxCustomerApiKeys {

	const KIND = 'customer';

	/** Session keys: the key just issued (shown once), and a refused key form. */
	const SESSION_ISSUED = 'customer_api_key_issued';
	const SESSION_REFUSAL = 'customer_api_key_refusal';

	const LEVEL_READ      = 'read';
	const LEVEL_CONFIGURE = 'configure';
	const LEVEL_QUOTES    = 'quotes';
	const LEVEL_ORDERS    = 'orders';
	const PRESET_PARTNER_READ = 'partner_read';
	const PRESET_PARTNER_SYNC = 'partner_sync';
	const PRESET_CUSTOM   = 'custom';

	/** A key always expires; this is the furthest it may. */
	const MAX_DAYS = 365;

	/** What the form offers first. */
	const DEFAULT_DAYS = 90;

	/** How many addresses / ranges one key may list. */
	const MAX_IPS = 20;

	/**
	 * The presets a person may choose from, in the order the form shows them.
	 *
	 * @param bool $forPartner Whether the holder is a person of a sales partner - only they get the
	 *                         partner presets (and the partner scopes under `custom`).
	 * @return array<string, array{label: string, text: string, scopes: string[]}>
	 */
	public static function getPresets($forPartner = false) {

		$s = function ($area, $level) {
			return ConfigboxApiTokenHelper::scope($area, $level);
		};
		$sf = ConfigboxApiTokenHelper::AREA_SHOP;
		$ac = ConfigboxApiTokenHelper::AREA_ACCOUNT;
		$pa = ConfigboxApiTokenHelper::AREA_PARTNER;
		$company = $s(ConfigboxApiTokenHelper::AREA_COMPANY, ConfigboxApiTokenHelper::LEVEL_VIEW);
		$r = ConfigboxApiTokenHelper::LEVEL_VIEW;
		$w = ConfigboxApiTokenHelper::LEVEL_MANAGE;
		$o = ConfigboxApiTokenHelper::LEVEL_ORDER;

		$presets = array(
			self::LEVEL_READ => array(
				'label'  => KText::_('API_KEY_LEVEL_READ', 'See products and prices'),
				'text'   => KText::_('API_KEY_LEVEL_READ_TEXT', 'Reads products with your prices, and your quotes and orders with their status. Changes nothing. For an ERP or a purchasing system that keeps itself up to date.'),
				'scopes' => array($s($sf, $r), $s($ac, $r), $company),
			),
			self::LEVEL_CONFIGURE => array(
				'label'  => KText::_('API_KEY_LEVEL_CONFIGURE', 'Configure products and fill the cart'),
				'text'   => KText::_('API_KEY_LEVEL_CONFIGURE_TEXT', 'Also configures products and puts them in your cart.'),
				'scopes' => array($s($sf, $w), $s($ac, $r), $company),
			),
			self::LEVEL_QUOTES => array(
				'label'  => KText::_('API_KEY_LEVEL_QUOTES', 'Configure products and request quotes'),
				'text'   => KText::_('API_KEY_LEVEL_QUOTES_TEXT', 'Also requests quotes in your name. For a buyer\'s tool that prepares quotes.'),
				'scopes' => array($s($sf, $w), $s($ac, $w), $company),
			),
			self::LEVEL_ORDERS => array(
				'label'  => KText::_('API_KEY_LEVEL_ORDERS', 'Order - within the limits'),
				'text'   => KText::_('API_KEY_LEVEL_ORDERS_TEXT', 'Also accepts quotes and orders in your name, within your order limits. Larger orders wait for approval.'),
				'scopes' => array($s($sf, $o), $s($ac, $w), $company),
			),
		);

		if ($forPartner) {
			$presets[self::PRESET_PARTNER_READ] = array(
				'label'  => KText::_('API_KEY_PRESET_PARTNER_READ', 'Read my customers, their quotes and orders'),
				'text'   => KText::_('API_KEY_PRESET_PARTNER_READ_TEXT', 'Products with your partner prices, your customers, and their quotes and orders. Changes nothing. For a CRM or a report.'),
				'scopes' => array($s($sf, $r), $s($ac, $r), $company, $s($pa, $r)),
			);
			$presets[self::PRESET_PARTNER_SYNC] = array(
				'label'  => KText::_('API_KEY_PRESET_PARTNER_SYNC', 'Keep my customers in sync'),
				'text'   => KText::_('API_KEY_PRESET_PARTNER_SYNC_TEXT', 'Everything above, and adds and changes your customers - for a CRM or a shop that sends its customers here.'),
				'scopes' => array($s($sf, $r), $s($ac, $w), $company, $s($pa, $w)),
			);
		}

		$presets[self::PRESET_CUSTOM] = array(
			'label'  => KText::_('API_KEY_PRESET_CUSTOM', 'Choose the permissions'),
			'text'   => KText::_('API_KEY_PRESET_CUSTOM_TEXT', 'Pick exactly what the key may do.'),
			'scopes' => array(),
		);

		return $presets;
	}

	/**
	 * The scopes `custom` may pick from - the party side only, partner scopes only for a partner.
	 *
	 * @param bool $forPartner
	 * @return string[] scope => description
	 */
	public static function getCustomScopes($forPartner = false) {

		$out = array();

		foreach (ConfigboxApiTokenHelper::getScopeDescriptions() as $scope => $description) {
			$parsed = ConfigboxApiTokenHelper::parseScope($scope);
			if (!ConfigboxApiTokenHelper::isStorefrontScope($scope)) {
				continue;
			}
			if ($parsed[0] === ConfigboxApiTokenHelper::AREA_PARTNER && !$forPartner) {
				continue;
			}
			$out[$scope] = $description;
		}

		return $out;
	}

	/**
	 * Whether a person is one of a sales partner's people.
	 *
	 * @param int $cbUserId
	 * @return bool
	 */
	public static function isPartnerPerson($cbUserId) {
		$partyId = (int) ConfigboxCommerce2Party::getPartyIdForCbUser((int) $cbUserId, false);
		return $partyId > 0 && ConfigboxCommerce2Partner::getApprovedPartnerForParty($partyId) !== null;
	}

	/**
	 * The scopes a preset grants (with `custom`: the picked ones, checked).
	 *
	 * @param string   $preset
	 * @param bool     $forPartner
	 * @param string[] $customScopes
	 * @return string[]
	 * @throws KenedoValidationException
	 */
	public static function getScopesForPreset($preset, $forPartner = false, array $customScopes = array()) {

		$presets = self::getPresets($forPartner);

		if (!isset($presets[(string) $preset])) {
			throw new KenedoValidationException(KText::_('API_KEY_UNKNOWN_LEVEL', 'Please choose what the key may do.'));
		}

		if ((string) $preset !== self::PRESET_CUSTOM) {
			return $presets[(string) $preset]['scopes'];
		}

		$allowed = self::getCustomScopes($forPartner);
		$picked = array();

		foreach ($customScopes as $scope) {
			if (!isset($allowed[(string) $scope])) {
				throw new KenedoValidationException(KText::_('API_KEY_UNKNOWN_SCOPE', 'One of the chosen permissions is not available for this key.'));
			}
			$picked[] = (string) $scope;
		}

		if (!$picked) {
			throw new KenedoValidationException(KText::_('API_KEY_NO_SCOPE', 'Please choose at least one permission.'));
		}

		return $picked;
	}

	/**
	 * @param object $row A token row from ConfigboxApiTokenHelper::verify()
	 * @return bool
	 */
	public static function isCustomerKey($row) {
		return isset($row->kind) && (string) $row->kind === self::KIND;
	}

	// ---------------------------------------------------------------------------------------------
	// Who may do what
	// ---------------------------------------------------------------------------------------------

	/**
	 * Whether this person may issue and use API keys at all - the store's and the account's say on
	 * machine access (ConfigboxAgentAccess), which the AI agents follow too.
	 *
	 * @param int $cbUserId
	 * @return bool
	 */
	public static function mayUseKeys($cbUserId) {
		return ((int) $cbUserId > 0 && ConfigboxAgentAccess::mayUseAgents((int) $cbUserId));
	}

	/**
	 * The people a person may issue and manage keys for: themselves, and - for a company's
	 * administrator - every colleague with a shop account.
	 *
	 * @param int $issuerCbUserId
	 * @return int[] cb user id => party id
	 */
	public static function getHolders($issuerCbUserId) {

		$issuerCbUserId = (int) $issuerCbUserId;
		$holders = array($issuerCbUserId => (int) ConfigboxCommerce2Party::getPartyIdForCbUser($issuerCbUserId, false));

		$partyId = $holders[$issuerCbUserId];
		$membership = $partyId ? ConfigboxCommerce2Mandate::getMembership($partyId) : null;

		if ($membership && $membership->role === ConfigboxCommerce2Mandate::ROLE_ADMIN) {
			foreach (ConfigboxCommerce2Mandate::getColleagueIds($partyId) as $colleaguePartyId) {
				foreach (ConfigboxCommerce2Party::getCbUserIdsForParty($colleaguePartyId) as $cbUserId) {
					$holders[(int) $cbUserId] = (int) $colleaguePartyId;
				}
			}
		}

		return $holders;
	}

	/**
	 * The people a person may issue keys for, with their names, the person first - for the form.
	 *
	 * @param int $issuerCbUserId
	 * @return string[] cb user id => name
	 */
	public static function getHolderChoices($issuerCbUserId) {

		$ids = array_keys(self::getHolders($issuerCbUserId));
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id`, TRIM(CONCAT(COALESCE(`billing_first_name`, ''), ' ', COALESCE(`billing_last_name`, ''))) AS `name`, `billing_email` FROM `#__cbx_users` WHERE `id` IN (:ids)", array('ids' => $ids));
		$names = array();

		foreach ((array) $db->loadObjectList() as $row) {
			$names[(int) $row->id] = ($row->name !== '') ? $row->name : (string) $row->billing_email;
		}

		$choices = array();
		foreach ($ids as $id) {
			$choices[(int) $id] = isset($names[(int) $id]) ? $names[(int) $id] : '#'.(int) $id;
		}

		return $choices;
	}

	/**
	 * Whether the issuer is (still) the administrator of the holder's company.
	 *
	 * @param int $issuerCbUserId
	 * @param int $holderCbUserId
	 * @return bool
	 */
	public static function isAdminOf($issuerCbUserId, $holderCbUserId) {

		if ((int) $issuerCbUserId === (int) $holderCbUserId) {
			return true;
		}

		ConfigboxCommerce2Mandate::flushCache();

		return isset(self::getHolders($issuerCbUserId)[(int) $holderCbUserId]);
	}

	// ---------------------------------------------------------------------------------------------
	// Issuing, listing, revoking
	// ---------------------------------------------------------------------------------------------

	/**
	 * Issues a key and returns it in the clear - the only time it can be shown.
	 *
	 * @param int    $issuerCbUserId Who is signed in and issues it
	 * @param int    $holderCbUserId Who it acts as (the issuer, or a colleague the issuer administers)
	 * @param string $name           What the holder calls it ("ERP import")
	 * @param string $preset         One of getPresets()' keys
	 * @param int    $days           How long it works, 1 to MAX_DAYS
	 * @param string $ipText         Optional addresses / CIDR ranges, comma, space or line separated
	 * @param string[] $customScopes With the `custom` preset: the picked scopes
	 * @return array{id:int, token:string, expires:string, scopes:string[]}
	 * @throws KenedoValidationException naming the field
	 */
	public static function issue($issuerCbUserId, $holderCbUserId, $name, $preset, $days, $ipText = '', array $customScopes = array()) {

		$issuerCbUserId = (int) $issuerCbUserId;
		$holderCbUserId = (int) $holderCbUserId ?: $issuerCbUserId;
		$issues = array();

		if (!self::mayUseKeys($issuerCbUserId)) {
			throw new KenedoValidationException(KText::_('API_KEY_NOT_ALLOWED', 'This store has not enabled API access for your account.'));
		}

		if (!isset(self::getHolders($issuerCbUserId)[$holderCbUserId])) {
			$issues[] = self::issue_('holder_id', KText::_('API_KEY_HOLDER_NOT_YOURS', 'You can issue keys for yourself and, as your company\'s administrator, for your colleagues.'));
		}
		elseif ($holderCbUserId !== $issuerCbUserId && !self::mayUseKeys($holderCbUserId)) {
			$issues[] = self::issue_('holder_id', KText::_('API_KEY_HOLDER_NOT_ALLOWED', 'API access is not enabled for this colleague\'s account.'));
		}

		$name = trim((string) $name);
		if ($name === '' || mb_strlen($name) > 100) {
			$issues[] = self::issue_('name', KText::_('API_KEY_NAME_NEEDED', 'Please give the key a name of up to 100 characters, so you can tell your keys apart.'));
		}

		// The partner presets and scopes are for a sales partner's people - decided by the HOLDER.
		$scopes = array();
		try {
			$scopes = self::getScopesForPreset($preset, self::isPartnerPerson($holderCbUserId), $customScopes);
		}
		catch (KenedoValidationException $e) {
			$issues[] = self::issue_('level', $e->getMessage());
		}

		$days = (int) $days;
		if ($days < 1 || $days > self::MAX_DAYS) {
			$issues[] = self::issue_('expires_days', sprintf(KText::_('API_KEY_DAYS_RANGE', 'A key works for 1 to %s days.'), self::MAX_DAYS));
		}

		$ips = array();
		try {
			$ips = self::parseIpList($ipText);
		}
		catch (InvalidArgumentException $e) {
			$issues[] = self::issue_('allowed_ips', $e->getMessage());
		}

		if ($issues) {
			$exception = new KenedoValidationException($issues[0]['message'], $issues);
			throw $exception;
		}

		$minted = ConfigboxApiTokenHelper::mint($name, $scopes, '+'.$days.' days', $holderCbUserId);

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_api_tokens` SET `kind` = :kind, `level` = :level, `allowed_ips` = :ips, `issued_by_user_id` = :issuer WHERE `id` = :id", array(
			'kind'   => self::KIND,
			'level'  => (string) $preset,
			'ips'    => implode(',', $ips),
			'issuer' => $issuerCbUserId,
			'id'     => (int) $minted['id'],
		));
		$db->query();

		ConfigboxApiTokenHelper::recordMaker((int) $minted['id'], ConfigboxApiTokenHelper::CREATED_VIA_CUSTOMER);

		return array('id' => (int) $minted['id'], 'token' => $minted['token'], 'expires' => (string) $minted['expires'], 'scopes' => $minted['scopes']);
	}

	/**
	 * @param string $field
	 * @param string $message
	 * @return array
	 */
	protected static function issue_($field, $message) {
		return array('field' => $field, 'label' => $field, 'message' => $message);
	}

	/**
	 * The keys a person manages: their own and, for a company's administrator, their colleagues'.
	 * Newest first, never with the hash.
	 *
	 * @param int $issuerCbUserId
	 * @return object[] id, name, level, allowed_ips, created, expires, last_used, revoked, cb_user_id,
	 *                  issued_by_user_id, revoked_by, revoke_reason, holder_name, is_own, is_active
	 */
	public static function getKeysFor($issuerCbUserId) {
		return self::loadKeys(array_keys(self::getHolders($issuerCbUserId)), (int) $issuerCbUserId);
	}

	/**
	 * Every customer key, for the back office. Newest first.
	 *
	 * @param int $limit
	 * @return object[] as getKeysFor(), plus holder_email
	 */
	public static function getAllKeys($limit = 500) {
		return self::loadKeys(null, 0, $limit);
	}

	/**
	 * @param int[]|null $holderIds null = everybody
	 * @param int        $viewerCbUserId
	 * @param int        $limit
	 * @return object[]
	 */
	protected static function loadKeys($holderIds, $viewerCbUserId, $limit = 500) {

		$db = KenedoPlatform::getDb();
		$params = array('kind' => self::KIND);
		$where = "t.`kind` = :kind";

		if ($holderIds !== null) {
			if (!$holderIds) {
				return array();
			}
			$where .= " AND t.`cb_user_id` IN (:holders)";
			$params['holders'] = array_map('intval', $holderIds);
		}

		$db->setPreparedQuery("
			SELECT t.`id`, t.`name`, t.`level`, t.`scopes`, t.`allowed_ips`, t.`created`, t.`expires`, t.`last_used`, t.`revoked`,
				t.`cb_user_id`, t.`issued_by_user_id`, t.`revoked_by`, t.`revoke_reason`,
				TRIM(CONCAT(COALESCE(u.`billing_first_name`, ''), ' ', COALESCE(u.`billing_last_name`, ''))) AS `holder_name`,
				u.`billing_email` AS `holder_email`, u.`billing_company_name` AS `holder_company`
			FROM `#__cbx_api_tokens` AS t
			LEFT JOIN `#__cbx_users` AS u ON u.`id` = t.`cb_user_id`
			WHERE ".$where."
			ORDER BY t.`id` DESC
			LIMIT ".max(1, (int) $limit),
			$params
		);

		$rows = (array) $db->loadObjectList();

		foreach ($rows as $row) {
			$row->is_own = ((int) $row->cb_user_id === (int) $viewerCbUserId);
			$row->is_active = ((int) $row->revoked === 0 && !ConfigboxApiTokenHelper::hasExpired($row));
			if (trim((string) $row->holder_name) === '') {
				$row->holder_name = (string) $row->holder_email;
			}
		}

		return $rows;
	}

	/**
	 * Revokes one of the keys this person manages.
	 *
	 * @param int $tokenId
	 * @param int $issuerCbUserId
	 * @return bool false when it is not a customer key this person manages (or does not exist)
	 */
	public static function revokeFor($tokenId, $issuerCbUserId) {

		$row = self::loadKey($tokenId);

		if (!$row || !isset(self::getHolders($issuerCbUserId)[(int) $row->cb_user_id])) {
			return false;
		}

		$by = ((int) $row->cb_user_id === (int) $issuerCbUserId) ? ConfigboxApiTokenHelper::REVOKED_BY_OWNER : ConfigboxApiTokenHelper::REVOKED_BY_COMPANY_ADMIN;
		ConfigboxApiTokenHelper::revoke((int) $row->id, $by, (int) $issuerCbUserId);

		return true;
	}

	/**
	 * Revokes a customer key from the back office. The owner's list then says "Revoked by the store",
	 * with the reason when one was given.
	 *
	 * @param int    $tokenId
	 * @param int    $platformUserId The back-office user who revoked it (0: not known)
	 * @param string $reason
	 * @return bool false when there is no customer key with that id
	 */
	public static function revokeByStore($tokenId, $platformUserId = 0, $reason = '') {

		$row = self::loadKey($tokenId);

		if (!$row) {
			return false;
		}

		ConfigboxApiTokenHelper::revoke((int) $row->id, ConfigboxApiTokenHelper::REVOKED_BY_STORE, (int) $platformUserId, (string) $reason);

		return true;
	}

	/**
	 * @param int $tokenId
	 * @return object|null
	 */
	protected static function loadKey($tokenId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id`, `cb_user_id`, `issued_by_user_id` FROM `#__cbx_api_tokens` WHERE `id` = :id AND `kind` = :kind", array('id' => (int) $tokenId, 'kind' => self::KIND));
		$row = $db->loadObject();
		return $row ? $row : null;
	}

	// ---------------------------------------------------------------------------------------------
	// Every request
	// ---------------------------------------------------------------------------------------------

	/**
	 * Whether a verified customer key may be used for this request, beyond its expiry and revocation
	 * (verify() checked those). An empty array means yes.
	 *
	 * @param object $row     The verified token row
	 * @param string $address The caller's address (REMOTE_ADDR)
	 * @return array empty, or array(status, code, message)
	 */
	public static function checkRequest($row, $address) {

		$ips = self::parseStoredIps(isset($row->allowed_ips) ? $row->allowed_ips : '');

		if ($ips && !self::addressAllowed($address, $ips)) {
			return array(403, 'ADDRESS_NOT_ALLOWED', 'This API key is not accepted from this address.');
		}

		$holder = ConfigboxApiTokenHelper::getBoundUserId($row);

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `is_temporary` FROM `#__cbx_users` WHERE `id` = :id", array('id' => $holder));
		$isTemporary = $db->loadResult();

		if ($holder <= 0 || $isTemporary === null || (int) $isTemporary !== 0) {
			return array(403, 'KEY_HOLDER_GONE', 'The account this API key belongs to no longer exists.');
		}

		if (!self::mayUseKeys($holder)) {
			return array(403, 'API_ACCESS_NOT_ENABLED', 'API access is not enabled for the account this key belongs to.');
		}

		$issuer = isset($row->issued_by_user_id) ? (int) $row->issued_by_user_id : 0;

		if ($issuer > 0 && $issuer !== $holder && !self::isAdminOf($issuer, $holder)) {
			return array(403, 'KEY_ISSUER_NOT_ADMIN', 'This API key was issued by a company administrator who no longer administers this account. Issue a new one.');
		}

		return array();
	}

	/**
	 * The party a customer key acts as, or 0 when the holder has none yet (nothing to read then).
	 *
	 * @param object $row
	 * @return int
	 */
	public static function getPartyId($row) {
		return (int) ConfigboxCommerce2Party::getPartyIdForCbUser(ConfigboxApiTokenHelper::getBoundUserId($row), false);
	}

	// ---------------------------------------------------------------------------------------------
	// Addresses
	// ---------------------------------------------------------------------------------------------

	/**
	 * Reads what a person typed as allowed addresses: IPv4 or IPv6 addresses or CIDR ranges, separated
	 * by commas, spaces or lines. Normalised (no duplicates, a range written as its network).
	 *
	 * @param string $text
	 * @return string[]
	 * @throws InvalidArgumentException naming the entry that is not an address
	 */
	public static function parseIpList($text) {

		$entries = preg_split('/[\s,;]+/', trim((string) $text), -1, PREG_SPLIT_NO_EMPTY);
		$out = array();

		foreach ($entries as $entry) {

			$parts = explode('/', $entry, 2);
			$ip = $parts[0];
			$packed = @inet_pton($ip);

			if ($packed === false || filter_var($ip, FILTER_VALIDATE_IP) === false) {
				throw new InvalidArgumentException(sprintf(KText::_('API_KEY_IP_INVALID', '"%s" is not an IP address or range (like 203.0.113.7 or 203.0.113.0/24).'), $entry));
			}

			$maxBits = strlen($packed) * 8;

			if (isset($parts[1])) {
				if (!ctype_digit($parts[1]) || (int) $parts[1] > $maxBits) {
					throw new InvalidArgumentException(sprintf(KText::_('API_KEY_IP_INVALID', '"%s" is not an IP address or range (like 203.0.113.7 or 203.0.113.0/24).'), $entry));
				}
				$out[] = inet_ntop($packed).'/'.(int) $parts[1];
			}
			else {
				$out[] = inet_ntop($packed);
			}
		}

		$out = array_values(array_unique($out));

		if (count($out) > self::MAX_IPS) {
			throw new InvalidArgumentException(sprintf(KText::_('API_KEY_IP_TOO_MANY', 'At most %s addresses or ranges.'), self::MAX_IPS));
		}

		return $out;
	}

	/**
	 * @param string $stored The column
	 * @return string[]
	 */
	protected static function parseStoredIps($stored) {
		return array_values(array_filter(array_map('trim', explode(',', (string) $stored))));
	}

	/**
	 * Whether an address is one of the entries (an address or a CIDR range).
	 *
	 * @param string   $address
	 * @param string[] $entries
	 * @return bool
	 */
	public static function addressAllowed($address, array $entries) {

		$packedAddress = @inet_pton((string) $address);

		if ($packedAddress === false) {
			return false;
		}

		foreach ($entries as $entry) {

			$parts = explode('/', $entry, 2);
			$packedNet = @inet_pton($parts[0]);

			if ($packedNet === false || strlen($packedNet) !== strlen($packedAddress)) {
				continue;
			}

			$bits = isset($parts[1]) ? (int) $parts[1] : strlen($packedNet) * 8;
			$bytes = intdiv($bits, 8);
			$rest = $bits % 8;

			if (substr($packedNet, 0, $bytes) !== substr($packedAddress, 0, $bytes)) {
				continue;
			}

			if ($rest === 0) {
				return true;
			}

			$mask = chr((0xff << (8 - $rest)) & 0xff);

			if ((ord($packedNet[$bytes]) & ord($mask)) === (ord($packedAddress[$bytes]) & ord($mask))) {
				return true;
			}
		}

		return false;
	}

}
