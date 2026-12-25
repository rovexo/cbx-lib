<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxPunchoutHelper — the shop as a PunchOut catalogue (OCI and cXML).
 *
 * A purchasing system (SAP Ariba, Coupa, SAP SRM, Jaggaer ...) does not order in a shop. It sends
 * its user INTO the shop, lets them fill a cart there, and takes the cart back as a requisition;
 * the order itself arrives later through the buyer's own approval chain. Two wire formats do this:
 *
 *   OCI   (SAP)   the browser arrives with USERNAME / PASSWORD / HOOK_URL; the cart goes back as
 *                 form fields NEW_ITEM-DESCRIPTION[1] ... posted to HOOK_URL.
 *   cXML          a server-to-server PunchOutSetupRequest answers with a StartPage URL; the cart
 *                 goes back as a PunchOutOrderMessage posted to the BrowserFormPost URL.
 *
 * Both are SERIALIZERS over the same thing - the cart and its configurations - which is why this
 * is one helper: accounts and sessions, one neutral list of items, two renderings.
 *
 * WHO THE VISITOR IS. A PunchOut account is bound to one shop customer; whoever arrives through it
 * shops as that customer, so the prices are that customer's group's. The buying organisation's
 * individual users stay unknown to the shop, as they are to any PunchOut catalogue.
 *
 * WHAT A LINE CARRIES. A configured product has no fixed article number, so the line's part id is
 * its configuration code where the product has one, else the
 * SKU; the cart position id travels as the auxiliary id, and the answers go along as the long text.
 *
 * @see ConfigboxControllerPunchout
 */
class ConfigboxPunchoutHelper {

	const PROTOCOL_OCI = 'oci';
	const PROTOCOL_CXML = 'cxml';

	/** How long a session may be started and used. A requisition is filled in one sitting. */
	const SESSION_LIFETIME = 28800;

	const SESSION_KEY = 'punchout_session_id';

	/**
	 * Where a secret made in the back office waits for the one page rendering that shows it
	 * (ConfigboxViewPunchoutadmin takes it and forgets it). Never in an address, never in the database.
	 */
	const FLASH_KEY_NEW_SECRET = 'punchoutadmin_new_secret';

	// ================================================================================================
	// Accounts
	// ================================================================================================

	/**
	 * @return string[]
	 */
	public static function getProtocols() {
		return array(self::PROTOCOL_OCI, self::PROTOCOL_CXML);
	}

	/**
	 * Sets up a PunchOut account for one customer.
	 *
	 * @param string $title    What the account is, for the store's own listing.
	 * @param string $protocol oci|cxml
	 * @param string $identity The user name (OCI) or sender identity (cXML) the buyer's system sends.
	 * @param int    $cbUserId The shop customer whoever arrives shops as.
	 * @param string $secret   Leave empty to have one made.
	 * The three doors call this: the CLI (configbox:punchout:account), the back office (PunchOut and
	 * purchase orders, New PunchOut account) and the MCP tool cbx_create_punchout_account. A system
	 * access a customer set up calls it too (ConfigboxMachineAccess::decide()).
	 *
	 * @return array id, protocol, identity, secret (clear, shown once)
	 * @throws KenedoValidationException What is wrong with the request, in the store's words.
	 */
	public static function createAccount($title, $protocol, $identity, $cbUserId, $secret = '') {

		$protocol = strtolower(trim((string) $protocol));
		$identity = trim((string) $identity);
		$cbUserId = (int) $cbUserId;

		if (!self::isAvailable()) {
			throw new KenedoValidationException(KText::_('PUNCHOUT_NOT_OFFERED', 'This shop does not offer PunchOut: the host shop runs the cart and checkout.'));
		}

		if (!in_array($protocol, self::getProtocols(), true)) {
			$message = KText::_('PUNCHOUT_PROTOCOL_INVALID', 'Choose OCI or cXML.');
			throw new KenedoValidationException($message, array(array('field' => 'protocol', 'message' => $message)));
		}

		if ($identity === '' || mb_strlen($identity) > 190) {
			$message = KText::_('PUNCHOUT_IDENTITY_MISSING', 'An account needs an identity: the user name (OCI) or sender identity (cXML) the purchasing system will send.');
			throw new KenedoValidationException($message, array(array('field' => 'identity', 'message' => $message)));
		}

		$db = KenedoPlatform::getDb();

		$db->setQuery("SELECT `id` FROM `#__configbox_users` WHERE `id` = ".$cbUserId." AND `is_temporary` = 0");
		$customerExists = (bool) $db->loadResult();
		if (!$customerExists) {
			$message = ($cbUserId > 0)
				? sprintf(KText::_('PUNCHOUT_CUSTOMER_UNKNOWN', 'There is no customer with the ID %s. A PunchOut account shops as a customer with an account in this shop.'), $cbUserId)
				: KText::_('PUNCHOUT_CUSTOMER_PICK', 'Pick the customer the account shops as.');
			throw new KenedoValidationException($message, array(array('field' => 'cb_user_id', 'message' => $message)));
		}

		$db->setPreparedQuery("SELECT `id` FROM `#__cbx_punchout_account` WHERE `protocol` = :protocol AND `identity` = :identity", array('protocol' => $protocol, 'identity' => $identity));
		$taken = (bool) $db->loadResult();
		if ($taken) {
			$message = sprintf(KText::_('PUNCHOUT_IDENTITY_TAKEN', 'There already is a %s account with the identity %s.'), strtoupper($protocol), $identity);
			throw new KenedoValidationException($message, array(array('field' => 'identity', 'message' => $message)));
		}

		if ((string) $secret === '') {
			$secret = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
		}

		$account = new stdClass();
		$account->id = null;
		$account->title = (trim((string) $title) !== '') ? mb_substr(trim((string) $title), 0, 190) : $identity;
		$account->protocol = $protocol;
		$account->identity = $identity;
		$account->secret_hash = password_hash((string) $secret, PASSWORD_DEFAULT);
		$account->cb_user_id = $cbUserId;
		$account->published = 1;
		$account->last_used = null;
		$account->created_at = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
		$account->updated_at = $account->created_at;

		$db->insertObject('#__cbx_punchout_account', $account, 'id');

		return array('id' => (int) $account->id, 'protocol' => $protocol, 'identity' => $identity, 'secret' => (string) $secret);
	}

	/**
	 * @param int $accountId
	 * @return bool Whether there was such an account.
	 */
	public static function revokeAccount($accountId) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("UPDATE `#__cbx_punchout_account` SET `published` = 0 WHERE `id` = ".(int) $accountId);
		$db->query();

		return ($db->getAffectedRows() > 0);
	}

	/**
	 * @return object[] The accounts, without their secrets.
	 */
	public static function getAccounts() {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id`, `title`, `protocol`, `identity`, `cb_user_id`, `published`, `last_used`, `created_at` FROM `#__cbx_punchout_account` ORDER BY `id`");
		$rows = $db->loadObjectList();

		return $rows ? $rows : array();
	}

	// ------------------------------------------------------------------------------------------------
	// Managing accounts: one implementation for the CLI, the back office and the MCP tools
	// ------------------------------------------------------------------------------------------------

	/**
	 * Every account as the three doors show it: who it shops as, whether it is on, when it was last
	 * used, and the system access it belongs to (a customer's own setup) if any. Never a secret.
	 *
	 * @param bool $onlyOn Leave out the accounts that are turned off.
	 * @return array[] id, title, protocol, identity, customerId, customer, state (on|off), lastUsed,
	 *                 createdAt, systemAccessId, systemAccessName
	 */
	public static function listAccounts($onlyOn = false) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("
			SELECT a.`id`, a.`title`, a.`protocol`, a.`identity`, a.`cb_user_id`, a.`published`, a.`last_used`, a.`created_at`,
				u.`billing_first_name`, u.`billing_last_name`, u.`billing_email`, u.`billing_company_name`,
				m.`id` AS `access_id`, m.`name` AS `access_name`
			FROM `#__cbx_punchout_account` AS a
			LEFT JOIN `#__configbox_users` AS u ON u.`id` = a.`cb_user_id`
			LEFT JOIN `#__cbx_machine_access` AS m ON m.`punchout_account_id` = a.`id`
			".($onlyOn ? "WHERE a.`published` = 1" : "")."
			ORDER BY a.`published` DESC, a.`id` DESC");
		$rows = (array) $db->loadObjectList();

		$accounts = array();

		foreach ($rows as $row) {
			$accounts[] = array(
				'id'               => (int) $row->id,
				'title'            => (string) $row->title,
				'protocol'         => (string) $row->protocol,
				'identity'         => (string) $row->identity,
				'customerId'       => (int) $row->cb_user_id,
				'customer'         => self::describeCustomer($row),
				'state'            => ((int) $row->published === 1) ? 'on' : 'off',
				'lastUsed'         => $row->last_used ? (string) $row->last_used : null,
				'createdAt'        => $row->created_at ? (string) $row->created_at : null,
				'systemAccessId'   => $row->access_id ? (int) $row->access_id : null,
				'systemAccessName' => $row->access_id ? (string) $row->access_name : null,
			);
		}

		return $accounts;
	}

	/**
	 * @param object $row billing_first_name, billing_last_name, billing_email, billing_company_name
	 * @return string "Name (e-mail) · Company" - how a customer is named next to an account
	 */
	public static function describeCustomer($row) {
		$name = trim($row->billing_first_name.' '.$row->billing_last_name);
		$email = trim((string) $row->billing_email);
		$label = ($name !== '') ? $name.($email !== '' ? ' ('.$email.')' : '') : $email;
		$company = trim((string) $row->billing_company_name);
		return trim($label.(($company !== '' && $label !== '') ? ' · ' : '').$company);
	}

	/**
	 * The customers matching a typed term, for the back office's customer picker: value (customer ID)
	 * and text, as the remote Tom Select takes them (assets/javascript/tomselect.js enhanceRemote).
	 *
	 * @param string $term
	 * @return array[] value, text
	 */
	public static function searchCustomers($term) {
		$options = array();
		foreach (ConfigboxCommerce2Partner::searchShopAccounts($term, 30) as $account) {
			$row = (object) array('billing_first_name' => $account['name'], 'billing_last_name' => '', 'billing_email' => ($account['name'] !== $account['email']) ? $account['email'] : '', 'billing_company_name' => ($account['companyName'] !== '') ? $account['companyName'] : $account['company']);
			$options[] = array('value' => (string) $account['id'], 'text' => self::describeCustomer($row));
		}
		return $options;
	}

	/**
	 * What to give the customer for their purchasing system: the address and how it signs in. One
	 * table, shown by the back office after New PunchOut account and returned by the MCP tool.
	 *
	 * @param string $protocol oci|cxml
	 * @param string $identity
	 * @return array protocol, address, secureOciAddress (OCI only), signIn (field => what goes in)
	 */
	public static function getHandOff($protocol, $identity) {

		$base = rtrim(ConfigboxOauthHelper::getIssuer(), '/').'/cbx-api/punchout/';

		if ($protocol === self::PROTOCOL_CXML) {
			return array(
				'protocol' => self::PROTOCOL_CXML,
				'address'  => $base.'cxml',
				'signIn'   => array(
					'Sender Identity' => (string) $identity,
					'SharedSecret'    => KText::_('PUNCHOUT_HANDOFF_THE_SECRET', 'the secret above'),
				),
			);
		}

		return array(
			'protocol'         => self::PROTOCOL_OCI,
			'address'          => $base.'oci',
			'secureOciAddress' => $base.'secureOci',
			'signIn'           => array(
				'USERNAME' => (string) $identity,
				'PASSWORD' => KText::_('PUNCHOUT_HANDOFF_THE_SECRET', 'the secret above'),
			),
		);
	}

	/**
	 * The system access an account belongs to, if a customer set it up through one.
	 *
	 * @param int $accountId
	 * @return object|null id, name, status
	 */
	public static function getSystemAccess($accountId) {
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id`, `name`, `status` FROM `#__cbx_machine_access` WHERE `punchout_account_id` = ? ORDER BY `id` DESC LIMIT 1", array((int) $accountId));
		$access = $db->loadObject();
		return $access ? $access : null;
	}

	/**
	 * The account, on, and not part of a system access - or why it cannot be changed here. An account
	 * a customer set up with a system access is ended or given a new secret THERE, so the access, the
	 * customer's e-mail and the webhook all stay in step (ConfigboxMachineAccess::revoke()/newSecret()).
	 *
	 * @param int $accountId
	 * @return object The account, without its secrets.
	 * @throws KenedoValidationException
	 */
	protected static function getManageableAccount($accountId) {

		$account = self::getAccount($accountId);

		if (!$account || (int) $account->published !== 1) {
			throw new KenedoValidationException(sprintf(KText::_('PUNCHOUT_ACCOUNT_NOT_ON', 'There is no PunchOut account with the ID %s that is still on.'), (int) $accountId));
		}

		$access = self::getSystemAccess($accountId);

		if ($access) {
			throw new KenedoValidationException(sprintf(KText::_('PUNCHOUT_ACCOUNT_OF_SYSTEM_ACCESS', 'This account belongs to the system access %s. End it or change its secret under System accesses, so the customer is told.'), $access->name));
		}

		return $account;
	}

	/**
	 * Turns an account off for good - the CLI's --revoke, the back office's Revoke, cbx_revoke_punchout_account.
	 *
	 * @param int $accountId
	 * @return array id, identity, protocol, state (off)
	 * @throws KenedoValidationException No such account that is on, or one of a system access.
	 */
	public static function endAccount($accountId) {
		$account = self::getManageableAccount($accountId);
		self::revokeAccount((int) $account->id);
		return array('id' => (int) $account->id, 'identity' => (string) $account->identity, 'protocol' => (string) $account->protocol, 'state' => 'off');
	}

	/**
	 * Gives an account a new secret - the CLI's --new-secret, the back office's New secret,
	 * cbx_new_punchout_secret. The old one keeps working for the overlap, so the purchasing system can
	 * be switched over without a gap.
	 *
	 * @param int $accountId
	 * @param int $overlapSeconds 0, or one hour to seven days
	 * @return array id, identity, protocol, secret (clear, shown once), previousUntil
	 * @throws KenedoValidationException No such account that is on, or one of a system access.
	 */
	public static function renewSecret($accountId, $overlapSeconds = 0) {
		$account = self::getManageableAccount($accountId);
		$set = self::setSecret((int) $account->id, '', $overlapSeconds);
		return array('id' => (int) $account->id, 'identity' => (string) $account->identity, 'protocol' => (string) $account->protocol, 'secret' => $set['secret'], 'previousUntil' => $set['previousUntil']);
	}

	/**
	 * Saves what the back office sets on an account beyond its identity: the addresses carts may go
	 * to, the buyer's network id, whether its orders were approved in the buyer's system, where the
	 * documents back go and how they are signed, the supplier number for OCI. A key that is not given
	 * stays as it is; an empty outbound_secret keeps the one there is.
	 *
	 * @param int   $accountId
	 * @param array $values return_url_prefixes, network_id, orders_approved_upstream, outbound_url,
	 *                      outbound_identity, outbound_secret, outbound_documents (string[] or csv),
	 *                      oci_vendor_id
	 * @return void
	 * @throws KenedoValidationException
	 */
	public static function saveAccountSettings($accountId, array $values) {

		$issues = array();
		$set = array();

		if (array_key_exists('return_url_prefixes', $values)) {
			$prefixes = array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/', (string) $values['return_url_prefixes'])), 'strlen'));
			foreach ($prefixes as $prefix) {
				if (!preg_match('#^https?://[^\s<>"\']+$#i', $prefix)) {
					$issues[] = array('field' => 'return_url_prefixes', 'label' => KText::_('PUNCHOUT_FIELD_RETURN_PREFIXES', 'Addresses carts may go to'), 'message' => sprintf(KText::_('PUNCHOUT_RETURN_PREFIX_INVALID', '%s is not a web address.'), $prefix));
				}
			}
			$set['return_url_prefixes'] = $prefixes ? implode("\n", $prefixes) : null;
		}

		if (array_key_exists('network_id', $values)) {
			$set['network_id'] = (trim((string) $values['network_id']) !== '') ? mb_substr(trim((string) $values['network_id']), 0, 190) : null;
		}

		if (array_key_exists('orders_approved_upstream', $values)) {
			$set['orders_approved_upstream'] = !empty($values['orders_approved_upstream']) ? 1 : 0;
		}

		if (array_key_exists('outbound_url', $values)) {
			$url = trim((string) $values['outbound_url']);
			if ($url !== '' && !preg_match('#^https://[^\s<>"\']+$#i', $url)) {
				$issues[] = array('field' => 'outbound_url', 'label' => KText::_('PUNCHOUT_FIELD_OUTBOUND_URL', 'Address for documents'), 'message' => KText::_('PUNCHOUT_NETWORK_URL_HTTPS', 'The address has to start with https://.'));
			}
			$set['outbound_url'] = ($url !== '') ? mb_substr($url, 0, 500) : null;
		}

		if (array_key_exists('outbound_identity', $values)) {
			$set['outbound_identity'] = (trim((string) $values['outbound_identity']) !== '') ? mb_substr(trim((string) $values['outbound_identity']), 0, 190) : null;
		}

		if (!empty($values['outbound_secret'])) {
			$set['outbound_secret'] = ConfigboxSecretStore::encrypt((string) $values['outbound_secret']);
		}

		if (array_key_exists('outbound_documents', $values)) {
			$docs = is_array($values['outbound_documents']) ? $values['outbound_documents'] : explode(',', (string) $values['outbound_documents']);
			$docs = array_values(array_intersect(ConfigboxPunchoutDocuments::getTypes(), array_map('trim', $docs)));
			// An empty choice is stored as "none" - an empty column means "all of them".
			$set['outbound_documents'] = $docs ? implode(',', $docs) : 'none';
		}

		if (array_key_exists('oci_vendor_id', $values)) {
			$set['oci_vendor_id'] = (trim((string) $values['oci_vendor_id']) !== '') ? mb_substr(trim((string) $values['oci_vendor_id']), 0, 64) : null;
		}

		if ($issues) {
			throw new KenedoValidationException(KText::_('PUNCHOUT_ACCOUNT_INCOMPLETE', 'Please check the PunchOut settings.'), $issues);
		}

		if (!$set) {
			return;
		}

		$set['updated_at'] = KenedoTimeHelper::getFormattedOnly('now', 'datetime');

		$sql = array();
		foreach (array_keys($set) as $column) {
			$sql[] = "`".$column."` = :".$column;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_punchout_account` SET ".implode(', ', $sql)." WHERE `id` = :id", $set + array('id' => (int) $accountId));
		$db->query();
	}

	/**
	 * @param int $accountId
	 * @return object|null The account, with its secrets left out.
	 */
	public static function getAccount($accountId) {
		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_punchout_account` WHERE `id` = ".(int) $accountId);
		$account = $db->loadObject();
		if (!$account) {
			return null;
		}
		$account->has_outbound_secret = ((string) $account->outbound_secret !== '');
		unset($account->secret_hash, $account->secret_prev_hash, $account->outbound_secret);
		return $account;
	}

	/** The shortest and the longest time a replaced secret keeps working (one hour, seven days). */
	const OVERLAP_MIN = 3600;
	const OVERLAP_MAX = 604800;

	/**
	 * Gives an account a new secret. The one it had keeps working for $overlapSeconds (1 hour to 7
	 * days), so the buyer's system can be switched over without a gap; 0 ends it at once.
	 *
	 * @param int    $accountId
	 * @param string $secret        Leave empty to have one made.
	 * @param int    $overlapSeconds
	 * @return array secret (clear, shown once), previousUntil (store time) or null
	 */
	public static function setSecret($accountId, $secret = '', $overlapSeconds = 0) {

		if ((string) $secret === '') {
			$secret = rtrim(strtr(base64_encode(random_bytes(24)), '+/', '-_'), '=');
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `secret_hash` FROM `#__cbx_punchout_account` WHERE `id` = ".(int) $accountId);
		$current = (string) $db->loadResult();

		$overlapSeconds = self::normaliseOverlap($overlapSeconds);
		$until = ($overlapSeconds > 0 && $current !== '') ? KenedoTimeHelper::getFormattedOnly('+'.$overlapSeconds.' seconds', 'datetime') : null;

		$db->setPreparedQuery("UPDATE `#__cbx_punchout_account` SET `secret_hash` = ?, `secret_prev_hash` = ?, `secret_prev_until` = ?, `updated_at` = ? WHERE `id` = ?", array(
			password_hash((string) $secret, PASSWORD_DEFAULT),
			$until ? $current : null,
			$until,
			KenedoTimeHelper::getFormattedOnly('now', 'datetime'),
			(int) $accountId,
		));
		$db->query();

		return array('secret' => (string) $secret, 'previousUntil' => $until);
	}

	/**
	 * An overlap in seconds, held to what the customer may choose: none, or one hour to seven days.
	 *
	 * @param int $seconds
	 * @return int
	 */
	public static function normaliseOverlap($seconds) {
		$seconds = (int) $seconds;
		if ($seconds <= 0) {
			return 0;
		}
		return max(self::OVERLAP_MIN, min(self::OVERLAP_MAX, $seconds));
	}

	/**
	 * The account a purchasing system's credentials belong to.
	 *
	 * One answer for an unknown identity, a wrong secret and a switched-off account: saying which
	 * tells a prober what it got right. An unknown identity still costs a hash verification, so the
	 * two cannot be told apart by how long the answer takes either. A replaced secret is accepted
	 * until the end of its overlap (setSecret()).
	 *
	 * @param string $protocol
	 * @param string $identity
	 * @param string $secret
	 * @return object|null
	 */
	public static function authenticate($protocol, $identity, $secret) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_punchout_account` WHERE `protocol` = :protocol AND `identity` = :identity AND `published` = 1",
			array('protocol' => (string) $protocol, 'identity' => trim((string) $identity)));
		$account = $db->loadObject();

		return self::secretMatches($account, $secret) ? $account : null;
	}

	/**
	 * @param object|null $account
	 * @param string      $secret
	 * @return bool Whether the secret is the account's current one, or its previous one within the overlap.
	 */
	protected static function secretMatches($account, $secret) {

		$hash = $account ? (string) $account->secret_hash : '$2y$10$usesomesillystringforsalttomakeitlongenoughtoverifyx.abcdefghijk';

		if (password_verify((string) $secret, $hash) && $account) {
			return true;
		}

		if ($account && !empty($account->secret_prev_hash) && !empty($account->secret_prev_until)
			&& strcmp((string) $account->secret_prev_until, KenedoTimeHelper::getFormattedOnly('now', 'datetime')) > 0) {
			return password_verify((string) $secret, (string) $account->secret_prev_hash);
		}

		return false;
	}

	// ================================================================================================
	// The supplier network (SAP Ariba Network and the like)
	// ================================================================================================

	/**
	 * The store's account on a supplier network. On SAP Ariba a supplier is ONE network account (its
	 * ANID) for all its buyers: a buyer's documents arrive with the network as the Sender (identity
	 * "AribaNetwork" and the supplier's shared secret), the buyer's ANID as From and the store's ANID
	 * as To. Which buyer it is - and so which customer - is the PunchOut account whose `network_id`
	 * is that From identity.
	 *
	 * @return array enabled, anid, senderIdentity, orderUrl (documents to the network), testUrl, hasSecret
	 */
	public static function getNetworkSettings() {
		return array(
			'enabled'        => ((string) ConfigboxSystemVars::getVar('punchout_network_enabled') === '1'),
			'anid'           => trim((string) ConfigboxSystemVars::getVar('punchout_network_anid')),
			'senderIdentity' => (trim((string) ConfigboxSystemVars::getVar('punchout_network_sender')) !== '') ? trim((string) ConfigboxSystemVars::getVar('punchout_network_sender')) : 'AribaNetwork',
			'orderUrl'       => trim((string) ConfigboxSystemVars::getVar('punchout_network_document_url')),
			'testUrl'        => trim((string) ConfigboxSystemVars::getVar('punchout_network_test_url')),
			'hasSecret'      => (trim((string) ConfigboxSystemVars::getVar('punchout_network_secret')) !== ''),
		);
	}

	/**
	 * Saves the network account. An empty secret keeps the one there is.
	 *
	 * @param array $values enabled, anid, senderIdentity, orderUrl, testUrl, secret
	 * @return void
	 * @throws KenedoValidationException
	 */
	public static function saveNetworkSettings(array $values) {

		$issues = array();
		$anid = trim((string) (isset($values['anid']) ? $values['anid'] : ''));
		$enabled = !empty($values['enabled']);

		if ($enabled && $anid === '') {
			$issues[] = array('field' => 'anid', 'label' => KText::_('PUNCHOUT_NETWORK_ANID', 'Your network ID (ANID)'), 'message' => KText::_('PUNCHOUT_NETWORK_ANID_MISSING', 'Enter the network ID of your supplier account, for example AN01234567890.'));
		}

		foreach (array('orderUrl', 'testUrl') as $key) {
			$url = trim((string) (isset($values[$key]) ? $values[$key] : ''));
			if ($url !== '' && !preg_match('#^https://[^\s<>"\']+$#i', $url)) {
				$issues[] = array('field' => $key, 'label' => $key, 'message' => KText::_('PUNCHOUT_NETWORK_URL_HTTPS', 'The address has to start with https://.'));
			}
		}

		if ($enabled && empty($values['secret']) && trim((string) ConfigboxSystemVars::getVar('punchout_network_secret')) === '') {
			$issues[] = array('field' => 'secret', 'label' => KText::_('PUNCHOUT_NETWORK_SECRET', 'Shared secret'), 'message' => KText::_('PUNCHOUT_NETWORK_SECRET_MISSING', 'Enter the shared secret you set in your supplier account.'));
		}

		if ($issues) {
			throw new KenedoValidationException(KText::_('PUNCHOUT_NETWORK_INCOMPLETE', 'The network account is not complete.'), $issues);
		}

		ConfigboxSystemVars::setVar('punchout_network_enabled', $enabled ? '1' : '0');
		ConfigboxSystemVars::setVar('punchout_network_anid', $anid);
		ConfigboxSystemVars::setVar('punchout_network_sender', trim((string) (isset($values['senderIdentity']) ? $values['senderIdentity'] : '')));
		ConfigboxSystemVars::setVar('punchout_network_document_url', trim((string) (isset($values['orderUrl']) ? $values['orderUrl'] : '')));
		ConfigboxSystemVars::setVar('punchout_network_test_url', trim((string) (isset($values['testUrl']) ? $values['testUrl'] : '')));

		if (!empty($values['secret'])) {
			// Kept encrypted, not hashed: the store signs its own documents to the network with it.
			ConfigboxSystemVars::setVar('punchout_network_secret', ConfigboxSecretStore::encrypt((string) $values['secret']));
		}
	}

	/** @return string The network's shared secret in clear, '' when none is set. */
	public static function getNetworkSecret() {
		$stored = trim((string) ConfigboxSystemVars::getVar('punchout_network_secret'));
		return ($stored !== '') ? (string) ConfigboxSecretStore::decrypt($stored) : '';
	}

	/**
	 * The account a cXML document's header names - directly (the account's own identity and secret
	 * as the Sender), or through the store's supplier network (the network as the Sender with the
	 * network's shared secret, the buyer's network id as a From credential).
	 *
	 * @param array $header As parseCxmlHeader() reads it.
	 * @return object|null
	 */
	public static function authenticateCxml(array $header) {

		$direct = self::authenticate(self::PROTOCOL_CXML, $header['senderIdentity'], $header['secret']);

		if ($direct) {
			return $direct;
		}

		$network = self::getNetworkSettings();

		if (!$network['enabled'] || strcasecmp($header['senderIdentity'], $network['senderIdentity']) !== 0) {
			return null;
		}

		$secret = self::getNetworkSecret();

		if ($secret === '' || !hash_equals($secret, (string) $header['secret'])) {
			return null;
		}

		// The document must be addressed to this store's network account.
		if ($network['anid'] !== '' && !in_array($network['anid'], $header['toIdentities'], true)) {
			return null;
		}

		if (!$header['fromIdentities']) {
			return null;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_punchout_account` WHERE `protocol` = 'cxml' AND `published` = 1 AND `network_id` IN (:ids) ORDER BY `id` LIMIT 1",
			array('ids' => array_values($header['fromIdentities'])));
		$account = $db->loadObject();

		return $account ? $account : null;
	}

	// ================================================================================================
	// Where carts may go
	// ================================================================================================

	/**
	 * Whether a cart may be sent to this address for this account (OCI HOOK_URL, cXML BrowserFormPost).
	 *
	 * Without a list of its own the account sends only to https addresses. With one, only to addresses
	 * that start with one of its entries (an entry may name an http address on purpose, for an
	 * internal SAP system). Otherwise anybody who learnt the credentials could have the buyer's
	 * configured carts posted anywhere.
	 *
	 * @param object $account
	 * @param string $url
	 * @return bool
	 */
	public static function isReturnUrlAllowed($account, $url) {

		$url = trim((string) $url);

		if (!preg_match('#^https?://[^\s<>"\']+$#i', $url) || mb_strlen($url) > 2000) {
			return false;
		}

		$prefixes = self::getReturnUrlPrefixes($account);

		if (!$prefixes) {
			return (stripos($url, 'https://') === 0);
		}

		foreach ($prefixes as $prefix) {
			if (stripos($url, $prefix) === 0) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @param object $account
	 * @return string[]
	 */
	public static function getReturnUrlPrefixes($account) {
		$raw = isset($account->return_url_prefixes) ? (string) $account->return_url_prefixes : '';
		return array_values(array_filter(array_map('trim', preg_split('/[\r\n,]+/', $raw)), 'strlen'));
	}

	// ================================================================================================
	// Sessions
	// ================================================================================================

	/**
	 * Opens a session for an authenticated account: where the cart goes back to, and a one-time
	 * token the browser starts it with.
	 *
	 * @param object $account
	 * @param string $returnUrl    HOOK_URL (OCI) or the BrowserFormPost URL (cXML).
	 * @param string $returnTarget The frame the buyer's system wants the form posted into (OCI ~TARGET).
	 * @param string $buyerCookie  cXML's BuyerCookie, echoed back with the cart.
	 * @param array  $options      operation (create|edit|inspect), auxIds (the lines to reopen),
	 *                             ociCharset, ociVersion, secure (secure OCI: the cart is fetched by
	 *                             the buyer's server with a transmission id - handed back as
	 *                             `transmissionId` in $options)
	 * @return string The clear token (only its hash is kept).
	 * @throws Exception
	 */
	public static function openSession($account, $returnUrl, $returnTarget = '', $buyerCookie = '', array &$options = array()) {

		$returnUrl = trim((string) $returnUrl);

		// A PunchOut account shops as a customer the way an agent's connection does, so the store's
		// rule about who may use an agent holds for it too (ConfigboxAgentAccess).
		if (ConfigboxAgentAccess::isSwitchedOn() && !ConfigboxAgentAccess::mayUseAgents((int) $account->cb_user_id)) {
			throw new Exception(ConfigboxAgentAccess::getRefusal((int) $account->cb_user_id));
		}

		if (!self::isReturnUrlAllowed($account, $returnUrl)) {
			throw new Exception(self::getReturnUrlPrefixes($account)
				? 'The address to return the cart to is not one this account may send carts to. The store lists the allowed addresses with the account.'
				: 'The address to return the cart to has to be an https URL.');
		}

		$operation = (isset($options['operation']) && in_array($options['operation'], array('create', 'edit', 'inspect'), true)) ? $options['operation'] : 'create';
		$auxIds = isset($options['auxIds']) ? array_values(array_unique(array_filter(array_map('strval', (array) $options['auxIds']), 'strlen'))) : array();

		// Edit and inspect reopen lines the buyer's system holds: they must be lines this account sent.
		if ($operation !== 'create') {
			$known = self::getLinesByAuxId((int) $account->id, $auxIds);
			if (!$auxIds || count($known) !== count($auxIds)) {
				throw new Exception('The lines to '.$operation.' are not lines this shop sent to this account.');
			}
		}

		// A frame name, never markup: it ends up in a form's target attribute.
		$returnTarget = preg_match('/^[A-Za-z0-9_\-]{1,64}$/', (string) $returnTarget) ? (string) $returnTarget : '';

		$token = bin2hex(random_bytes(32));

		$session = new stdClass();
		$session->id = null;
		$session->account_id = (int) $account->id;
		$session->token_hash = hash('sha256', $token);
		$session->protocol = (string) $account->protocol;
		$session->cb_user_id = (int) $account->cb_user_id;
		$session->return_url = $returnUrl;
		$session->return_target = $returnTarget;
		$session->buyer_cookie = mb_substr((string) $buyerCookie, 0, 255);
		$session->created_at = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
		$session->expires_at = KenedoTimeHelper::nowUtc('Y-m-d H:i:s', strtotime($session->created_at.' UTC') + self::SESSION_LIFETIME);
		$session->started_at = null;
		$session->returned_at = null;
		$session->operation = $operation;
		$session->reopen_aux_ids = $auxIds ? implode(',', $auxIds) : null;
		$session->oci_charset = !empty($options['ociCharset']) ? mb_substr(strtolower((string) $options['ociCharset']), 0, 32) : null;
		$session->oci_version = !empty($options['ociVersion']) ? mb_substr((string) $options['ociVersion'], 0, 8) : null;
		$session->transmission_id_hash = null;

		if (!empty($options['secure'])) {
			$transmissionId = bin2hex(random_bytes(16));
			$session->transmission_id_hash = hash('sha256', $transmissionId);
			$options['transmissionId'] = $transmissionId;
		}

		$db = KenedoPlatform::getDb();
		$db->insertObject('#__cbx_punchout_session', $session, 'id');

		$db->setQuery("UPDATE `#__cbx_punchout_account` SET `last_used` = '".$db->getEscaped($session->created_at)."' WHERE `id` = ".(int) $account->id);
		$db->query();

		return $token;
	}

	/**
	 * Starts a session in THIS browser: signs it in as the account's customer and remembers the
	 * session, so the cart page offers to send the cart back. A token starts a session once.
	 *
	 * @param string $token
	 * @return object The session.
	 * @throws Exception
	 */
	public static function startSession($token) {

		$db = KenedoPlatform::getDb();
		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');

		$db->setPreparedQuery("SELECT * FROM `#__cbx_punchout_session` WHERE `token_hash` = :hash", array('hash' => hash('sha256', (string) $token)));
		$session = $db->loadObject();

		if (!$session || $session->started_at !== null || strcmp((string) $session->expires_at, $now) < 0) {
			throw new Exception('This PunchOut link is not valid any more. Please start again from your purchasing system.');
		}

		// Claimed with a conditional update, so two browsers racing on one link cannot both win.
		$db->setQuery("UPDATE `#__cbx_punchout_session` SET `started_at` = '".$db->getEscaped($now)."' WHERE `id` = ".(int) $session->id." AND `started_at` IS NULL");
		$db->query();

		if ($db->getAffectedRows() < 1) {
			throw new Exception('This PunchOut link is not valid any more. Please start again from your purchasing system.');
		}

		if (!ConfigboxUserHelper::loginUser((int) $session->cb_user_id, true)) {
			throw new Exception('The shop account behind this PunchOut connection cannot be signed in. Please contact the store.');
		}

		KSession::set(self::SESSION_KEY, (int) $session->id, 'com_configbox');

		// Every session starts with an empty cart of its own: the account is shared by the buying
		// organisation, and what somebody left in it - or an earlier edit put in it - is not this
		// requisition.
		$cartModel = KenedoModel::getModel('ConfigboxModelCart');
		$cartModel->resetCart();
		$cartModel->setSessionCartId((int) $cartModel->createCart());

		$hostCart = self::getHostCart();

		if ($hostCart) {
			$db->setPreparedQuery("UPDATE `#__cbx_punchout_session` SET `host_cart_id` = ? WHERE `id` = ?", array((int) $hostCart->start(), (int) $session->id));
			$db->query();
		}

		$session->started_at = $now;

		if (isset($session->operation) && $session->operation !== 'create' && (string) $session->reopen_aux_ids !== '') {
			self::reopenLines($session);

			if ($hostCart) {
				$hostCart->fill((int) $cartModel->getSessionCartId());
			}
		}

		return $session;
	}

	/**
	 * Puts the lines an edit or inspect names back into this browser's cart: each frozen line is
	 * configured again from its answers, with its quantity. A line whose product changed since is
	 * left out and the reason logged - the visitor sees the cart without it.
	 *
	 * @param object $session
	 * @return array[] The reports per quote (ConfigboxStorefrontSpecHelper::reviseQuote())
	 */
	public static function reopenLines($session) {

		$lines = self::getLinesByAuxId((int) $session->account_id, explode(',', (string) $session->reopen_aux_ids));
		$byQuote = array();

		foreach ($lines as $line) {
			$byQuote[(int) $line->quote_id][] = (int) $line->quote_line_id;
		}

		$reports = array();
		$cbUserId = (int) $session->cb_user_id;

		foreach ($byQuote as $quoteId => $lineIds) {
			try {
				$reports[] = ConfigboxStorefrontMcpHelper::runForShop($cbUserId, function() use ($quoteId, $cbUserId, $lineIds) {
					return ConfigboxStorefrontSpecHelper::reviseQuote($quoteId, $cbUserId, $lineIds);
				});
			}
			catch (Exception $e) {
				KLog::log('PunchOut session '.(int) $session->id.' could not reopen quote '.(int) $quoteId.': '.$e->getMessage(), 'warning');
			}
		}

		return $reports;
	}

	/**
	 * The PunchOut session this browser is in, if it is in one that can still return a cart.
	 *
	 * @return object|null
	 */
	public static function getActiveSession() {

		$sessionId = (int) KSession::get(self::SESSION_KEY, 0, 'com_configbox');

		if ($sessionId < 1) {
			return null;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_punchout_session` WHERE `id` = ".$sessionId);
		$session = $db->loadObject();

		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');

		if (!$session || $session->returned_at !== null || strcmp((string) $session->expires_at, $now) < 0) {
			return null;
		}

		// The browser has to still be the account's customer: signing in as somebody else ends it.
		if ((int) ConfigboxUserHelper::getUserId() !== (int) $session->cb_user_id) {
			return null;
		}

		return $session;
	}

	/**
	 * Ends the session after its cart went back: it cannot return a second cart, and the shared
	 * account is signed out of this browser.
	 *
	 * @param object $session
	 * @return void
	 */
	public static function closeSession($session) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("UPDATE `#__cbx_punchout_session` SET `returned_at` = '".$db->getEscaped(KenedoTimeHelper::getFormattedOnly('now', 'datetime'))."' WHERE `id` = ".(int) $session->id);
		$db->query();

		KSession::set(self::SESSION_KEY, 0, 'com_configbox');
	}

	// ================================================================================================
	// The cart, neutrally
	// ================================================================================================

	/**
	 * The cart as a requisition: one item per line, in terms both formats can carry.
	 *
	 * @param object $cartDetails From ConfigboxModelCart::getCartDetails()
	 * @return array[] description, longText, quantity, unit, unitPriceNet, currency, partId, auxId,
	 *                 leadTimeDays, classification {domain, code}|null, manufacturer, manufacturerPartId
	 * @throws Exception When a price may not be shown to this customer - a requisition without
	 *                   prices is not one.
	 */
	public static function buildItems($cartDetails) {

		ConfigboxConfigurationCodes::prepareForDocument($cartDetails->positions);

		$cart = ConfigboxConfiguratorApiHelper::projectCart($cartDetails, true);
		$items = array();

		foreach ($cart['positions'] as $position) {

			if (!isset($position['lineTotal']['net']) || $position['lineTotal']['net'] === null) {
				throw new Exception(KText::_('PUNCHOUT_NO_PRICES', 'This cart cannot be transferred: a price in it is not available to your account. Please contact the store.'));
			}

			$product = ConfigboxCacheHelper::getProduct((int) $position['productId']);
			$quantity = max(1, (int) $position['quantity']);

			$answers = array();
			foreach (isset($position['selections']) ? $position['selections'] : array() as $selection) {
				if (isset($selection['outputValue']) && (string) $selection['outputValue'] !== '') {
					$answers[] = $selection['questionTitle'].': '.$selection['outputValue'];
				}
			}

			$cartPosition = isset($cartDetails->positions[(int) $position['cartPositionId']]) ? $cartDetails->positions[(int) $position['cartPositionId']] : null;
			$code = $cartPosition ? ConfigboxConfigurationCodes::getDocumentColumns($cartPosition)['configuration_code'] : null;
			$sku = ($product && !empty($product->sku)) ? (string) $product->sku : '';
			$identifiers = $product ? ConfigboxStorefrontCatalogHelper::getIdentifiers($product) : array();

			$classification = null;
			if (isset($identifiers['unspsc'])) {
				$classification = array('domain' => 'UNSPSC', 'code' => $identifiers['unspsc']);
			}
			elseif (isset($identifiers['eclass'])) {
				$classification = array('domain' => 'ECLASS', 'code' => $identifiers['eclass']);
			}

			$items[] = array(
				'description'        => (string) $position['title'],
				'longText'           => implode('; ', $answers),
				'quantity'           => $quantity,
				'unit'               => ($product && !empty($product->order_unit)) ? strtoupper((string) $product->order_unit) : 'C62',
				'unitPriceNet'       => number_format(round((float) $position['lineTotal']['net'] / $quantity, 2), 2, '.', ''),
				// In the base currency, whatever currency the buyer is looking at (projectCart() above).
				'currency'           => (string) ConfigboxCurrencyHelper::getBaseCurrency()->code,
				'partId'             => ($code !== null) ? $code : (($sku !== '') ? $sku : 'CBX-'.(int) $position['productId']),
				'auxId'              => (string) (int) $position['cartPositionId'],
				'leadTimeDays'       => ($product && isset($product->dispatch_time) && $product->dispatch_time !== null && $product->dispatch_time !== '') ? (int) $product->dispatch_time : null,
				'classification'     => $classification,
				'eclass'             => isset($identifiers['eclass']) ? $identifiers['eclass'] : '',
				'manufacturer'       => isset($identifiers['brand']) ? $identifiers['brand'] : '',
				'manufacturerPartId' => isset($identifiers['mpn']) ? $identifiers['mpn'] : '',
			);
		}

		return $items;
	}

	// ================================================================================================
	// The requisition, frozen
	// ================================================================================================

	/**
	 * The host shop's side of a PunchOut session, where the host owns the cart (Magento): the buyer fills
	 * the HOST's cart, so a session needs one of its own, and what goes back is read from it. The object
	 * has start(), fill($cbCartId), toConfigboxCart() and close().
	 *
	 * Optional platform method getPunchoutHostCart(); null where ConfigBox's own cart is the cart.
	 *
	 * @return object|null
	 */
	public static function getHostCart() {
		$platform = KenedoPlatform::p();
		return method_exists($platform, 'getPunchoutHostCart') ? $platform->getPunchoutHostCart() : null;
	}

	/**
	 * Tells the store that a purchase order was refused because `ai` is not in the licence any more
	 * (spec §6.2). Once a day at most - a buyer's system retries.
	 *
	 * @return void
	 */
	public static function notifyStoreOfRefusedOrder() {

		$today = gmdate('Y-m-d');

		if ((string) ConfigboxSystemVars::getVar('punchout_refused_order_mail') === $today) {
			return;
		}

		ConfigboxSystemVars::setVar('punchout_refused_order_mail', $today);

		try {
			$store = ConfigboxStoreHelper::getStoreRecord();
			$to = (!empty($store->shopemailsales)) ? $store->shopemailsales : KenedoPlatform::p()->getMailerFromEmail();
			$from = $to;
			$fromName = (!empty($store->shopname)) ? $store->shopname : KenedoPlatform::p()->getMailerFromName();
			$name = ConfigboxLicense::getAddonName(ConfigboxLicense::ADDON_AI);

			$subject = KText::_('PUNCHOUT_REFUSED_ORDER_SUBJECT', 'A purchase order from a purchasing system was refused');
			$body = str_replace('{addon}', $name, KText::_('PUNCHOUT_REFUSED_ORDER_BODY', 'A purchasing system sent your shop a purchase order, and it was refused: {addon} is not part of your CBX licence any more. The buyer’s system will try again and tell its users. Add it to your licence again to take purchase orders - see the Licence screen in the back office.'));

			KenedoPlatform::p()->sendEmail($from, $fromName, $to, $subject, ConfigboxMailHelper::frameText($body), true);
		}
		catch (Throwable $e) {
			KLog::log('PunchOut: telling the store about a refused purchase order failed: '.$e->getMessage(), 'error');
		}
	}

	/**
	 * Whether this shop can do PunchOut at all: it runs its own cart, or the host shop that runs it has
	 * a PunchOut side (getHostCart()). Not without the `ai` add-on.
	 *
	 * @return bool
	 */
	public static function isAvailable() {
		// Purchasing systems are the `ai` add-on (spec §3.1).
		if (!ConfigboxLicense::has(ConfigboxLicense::ADDON_AI)) {
			return false;
		}
		return !ConfigboxCommerce2Settings::hostOwnsCheckout() || self::getHostCart() !== null;
	}

	/**
	 * Whether a returned cart is frozen into a quote, so a purchase order can be matched against it
	 * later (cXML OrderRequest) and the buyer's system can reopen it (edit / inspect). Commerce 2 owns
	 * quotes; with it off a PunchOut cart goes back as it is and cannot be reopened.
	 *
	 * @return bool
	 */
	public static function freezesRequisitions() {
		return ConfigboxCommerce2Settings::isEnabled() && self::isAvailable();
	}

	/**
	 * Whether a purchase order the buyer's system sends (cXML OrderRequest) becomes an order here.
	 *
	 * @return bool
	 */
	public static function takesPurchaseOrders() {
		return self::freezesRequisitions() && (!ConfigboxCommerce2Settings::hostOwnsCheckout() || ConfigboxCommerce2Settings::purchaseOrdersBecomeHostOrders());
	}

	/**
	 * Freezes the cart that goes back into a quote of the account's customer (source `punchout`) and
	 * gives every line a random auxiliary id that names exactly that frozen line. The items' prices
	 * become the frozen lines' prices - what goes to the buyer's system is what an order will cost.
	 *
	 * @param object  $session
	 * @param object  $cartDetails
	 * @param array[] $items As buildItems() made them, in cart order; auxId and unitPriceNet are rewritten.
	 * @return int The quote id
	 * @throws Exception
	 */
	public static function freezeRequisition($session, $cartDetails, array &$items) {

		$cbUserId = (int) $session->cb_user_id;
		$partyId = (int) ConfigboxCommerce2Party::getPartyIdForCbUser($cbUserId, true);

		if (!$partyId) {
			throw new Exception('The shop account behind this PunchOut connection has no customer record.');
		}

		if (Commerce2QuoteService::resolvePricingMode($partyId, $cbUserId) !== 'auto') {
			throw new Exception(KText::_('PUNCHOUT_NO_PRICES', 'This cart cannot be transferred: a price in it is not available to your account. Please contact the store.'));
		}

		// Taxed for the customer's default addresses, not by the session that priced the cart
		list($billingAddressId, $shippingAddressId) = Commerce2FreezeService::defaultAddressIds($partyId);

		$quoteId = Commerce2QuoteService::createFromCart(array(
			'cartId'          => (int) $cartDetails->id,
			'authorPartyId'   => $partyId,
			'customerPartyId' => $partyId,
			'billingAddressId' => $billingAddressId ?: null,
			'shippingAddressId' => $shippingAddressId ?: null,
			'cbUserId'        => $cbUserId,
			'buyerNote'       => null,
			// A purchasing system gets the cart in the store's base currency, whatever the buyer prefers:
			// the order it sends back is checked against these prices and this currency.
			'currencyId'      => (int) ConfigboxCurrencyHelper::getBaseCurrency()->id,
		));

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("UPDATE `#__cbx_quote` SET `source` = 'punchout' WHERE `id` = ?", array((int) $quoteId));
		$db->query();

		$db->setQuery("SELECT * FROM `#__cbx_quote_line` WHERE `quote_id` = ".(int) $quoteId." ORDER BY `ordering`, `id`");
		$lines = $db->loadObjectList();

		if (!$lines || count($lines) !== count($items)) {
			throw new Exception('The cart could not be frozen line by line. Please try again.');
		}

		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
		$discounts = ConfigboxDocumentDiscount::getByLine('quote', $quoteId);

		foreach ($lines as $index => $line) {

			// The quote keeps the customer group's discount apart from its lines. A requisition has prices
			// per line only, so each line's share comes off its price.
			$quantity = max(1, (int) $line->quantity);
			$lineDiscount = isset($discounts[(int) $line->id]) ? $discounts[(int) $line->id] : 0.0;
			$unit = number_format(round(((float) $line->line_total_net - $lineDiscount) / $quantity, 2), 2, '.', '');
			$auxId = 'CBX-'.strtoupper(bin2hex(random_bytes(10)));

			$items[$index]['auxId'] = $auxId;
			$items[$index]['unitPriceNet'] = $unit;
			$items[$index]['quantity'] = (int) $line->quantity;

			$row = new stdClass();
			$row->id = null;
			$row->aux_id = $auxId;
			$row->account_id = (int) $session->account_id;
			$row->session_id = (int) $session->id;
			$row->quote_id = (int) $quoteId;
			$row->quote_line_id = (int) $line->id;
			$row->part_id = mb_substr((string) $items[$index]['partId'], 0, 255);
			$row->quantity = (int) $line->quantity;
			$row->unit_price_net = $unit;
			$row->currency = (string) $items[$index]['currency'];
			$row->created_at = $now;
			$db->insertObject('#__cbx_punchout_line', $row, 'id');
		}

		$db->setPreparedQuery("UPDATE `#__cbx_punchout_session` SET `quote_id` = ? WHERE `id` = ?", array((int) $quoteId, (int) $session->id));
		$db->query();

		return (int) $quoteId;
	}

	/**
	 * The frozen lines behind auxiliary ids, of one account.
	 *
	 * @param int      $accountId
	 * @param string[] $auxIds
	 * @return object[] aux_id => row (joined with the quote's status and converted_order_id)
	 */
	public static function getLinesByAuxId($accountId, array $auxIds) {

		$auxIds = array_values(array_unique(array_filter(array_map('strval', $auxIds), 'strlen')));

		if (!$auxIds) {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT l.*, q.`status` AS `quote_status`, q.`converted_order_id`, ql.`product_id`
			FROM `#__cbx_punchout_line` AS l
			JOIN `#__cbx_quote` AS q ON q.`id` = l.`quote_id`
			JOIN `#__cbx_quote_line` AS ql ON ql.`id` = l.`quote_line_id`
			WHERE l.`account_id` = :account AND l.`aux_id` IN (:ids)", array('account' => (int) $accountId, 'ids' => $auxIds));

		$out = array();
		foreach ((array) $db->loadObjectList() as $row) {
			$out[(string) $row->aux_id] = $row;
		}

		return $out;
	}

	// ================================================================================================
	// OCI
	// ================================================================================================

	/**
	 * The items as OCI form fields - the OCI 4.0 set, plus what OCI 5.0 and SAP's secure OCI add
	 * where the shop knows it: the classification (EXT_CATEGORY with EXT_SCHEMA_TYPE), the supplier's
	 * number in the buyer's system (VENDOR) and the manufacturer (MANUFACTCODE).
	 *
	 * @param array[] $items
	 * @param string  $vendorId The supplier number the buyer's system knows the store by ('' = none).
	 * @return array field name => value, in posting order
	 */
	public static function toOciFields(array $items, $vendorId = '') {

		$fields = array();

		foreach ($items as $index => $item) {

			$n = $index + 1;

			// DESCRIPTION is 40 characters in OCI; the whole configuration goes in the long text.
			$fields['NEW_ITEM-DESCRIPTION['.$n.']'] = mb_substr($item['description'], 0, 40);
			$fields['NEW_ITEM-QUANTITY['.$n.']'] = number_format($item['quantity'], 3, '.', '');
			$fields['NEW_ITEM-UNIT['.$n.']'] = $item['unit'];
			$fields['NEW_ITEM-PRICE['.$n.']'] = $item['unitPriceNet'];
			$fields['NEW_ITEM-CURRENCY['.$n.']'] = $item['currency'];
			$fields['NEW_ITEM-PRICEUNIT['.$n.']'] = '1';
			$fields['NEW_ITEM-VENDORMAT['.$n.']'] = mb_substr($item['partId'], 0, 40);
			$fields['NEW_ITEM-EXT_PRODUCT_ID['.$n.']'] = $item['auxId'];

			if ($item['leadTimeDays'] !== null) {
				$fields['NEW_ITEM-LEADTIME['.$n.']'] = (string) $item['leadTimeDays'];
			}

			if ($item['eclass'] !== '') {
				$fields['NEW_ITEM-MATGROUP['.$n.']'] = mb_substr($item['eclass'], 0, 10);
			}

			if ($item['manufacturerPartId'] !== '') {
				$fields['NEW_ITEM-MANUFACTMAT['.$n.']'] = mb_substr($item['manufacturerPartId'], 0, 40);
			}

			if ($item['classification']) {
				$fields['NEW_ITEM-EXT_CATEGORY['.$n.']'] = mb_substr($item['classification']['code'], 0, 60);
				$fields['NEW_ITEM-EXT_SCHEMA_TYPE['.$n.']'] = strtolower($item['classification']['domain']);
			}

			if ((string) $vendorId !== '') {
				$fields['NEW_ITEM-VENDOR['.$n.']'] = mb_substr((string) $vendorId, 0, 10);
			}

			if ($item['manufacturer'] !== '') {
				$fields['NEW_ITEM-MANUFACTCODE['.$n.']'] = mb_substr($item['manufacturer'], 0, 10);
			}

			if ($item['longText'] !== '') {
				$fields['NEW_ITEM-LONGTEXT_'.$n.':132[]'] = $item['longText'];
			}
		}

		return $fields;
	}

	// ================================================================================================
	// cXML
	// ================================================================================================

	/**
	 * Loads a cXML document safely: no entities, no DTD fetched, no network.
	 *
	 * @param string $xml
	 * @return SimpleXMLElement The cXML root
	 * @throws Exception
	 */
	public static function loadCxml($xml) {

		$xml = trim((string) $xml);

		if ($xml === '' || strlen($xml) > 2097152) {
			throw new Exception('The request is not a cXML document.');
		}

		// A document that declares entities is refused unread: nothing a purchasing system sends
		// needs one, and it is how XML is made to read files or balloon.
		if (stripos($xml, '<!ENTITY') !== false) {
			throw new Exception('The cXML document declares entities, which is not accepted.');
		}

		// The DOCTYPE names the cXML DTD on a remote host; it must not be fetched.
		$xml = preg_replace('/<!DOCTYPE[^>\[]*(\[[^\]]*\])?[^>]*>/i', '', $xml, 1);

		$previous = libxml_use_internal_errors(true);
		$doc = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET);
		libxml_clear_errors();
		libxml_use_internal_errors($previous);

		if ($doc === false || $doc->getName() !== 'cXML') {
			throw new Exception('The request is not a cXML document.');
		}

		return $doc;
	}

	/**
	 * The header of a cXML document: who sends it, for whom, to whom.
	 *
	 * @param SimpleXMLElement $doc
	 * @return array senderIdentity, secret, fromIdentities[], toIdentities[], payloadId, timestamp
	 */
	public static function parseCxmlHeader($doc) {

		$identities = function($node) {
			$out = array();
			if ($node) {
				foreach ($node->Credential as $credential) {
					$identity = trim((string) $credential->Identity);
					if ($identity !== '') {
						$out[] = $identity;
					}
				}
			}
			return $out;
		};

		// A document may come without any of this; it is then from nobody, and refused as that.
		$sender = isset($doc->Header->Sender->Credential) ? $doc->Header->Sender->Credential : null;

		return array(
			'senderIdentity' => $sender ? trim((string) $sender->Identity) : '',
			'secret'         => $sender ? trim((string) $sender->SharedSecret) : '',
			'fromIdentities' => $identities(isset($doc->Header->From) ? $doc->Header->From : null),
			'toIdentities'   => $identities(isset($doc->Header->To) ? $doc->Header->To : null),
			'payloadId'      => trim((string) $doc['payloadID']),
			'timestamp'      => trim((string) $doc['timestamp']),
		);
	}

	/**
	 * Which request a cXML document carries.
	 *
	 * @param SimpleXMLElement $doc
	 * @return string PunchOutSetupRequest, OrderRequest, ... or '' for none
	 */
	public static function getCxmlRequestType($doc) {
		if (!isset($doc->Request)) {
			return '';
		}
		foreach ($doc->Request->children() as $child) {
			return $child->getName();
		}
		return '';
	}

	/**
	 * Reads what a PunchOutSetupRequest says.
	 *
	 * @param string|SimpleXMLElement $xml
	 * @return array identity, secret, buyerCookie, returnUrl, operation (create, edit, inspect),
	 *               auxIds (the lines an edit or inspect names), payloadId, header
	 * @throws Exception
	 */
	public static function parseCxmlSetup($xml) {

		$doc = ($xml instanceof SimpleXMLElement) ? $xml : self::loadCxml($xml);

		$setup = isset($doc->Request->PunchOutSetupRequest) ? $doc->Request->PunchOutSetupRequest : null;

		if (!$setup) {
			throw new Exception('The cXML document carries no PunchOutSetupRequest.');
		}

		$operation = strtolower(trim((string) $setup['operation']));
		if (!in_array($operation, array('create', 'edit', 'inspect'), true)) {
			$operation = 'create';
		}

		$auxIds = array();
		foreach ($setup->ItemOut as $itemOut) {
			$aux = trim((string) $itemOut->ItemID->SupplierPartAuxiliaryID);
			if ($aux !== '') {
				$auxIds[] = $aux;
			}
		}

		$header = self::parseCxmlHeader($doc);

		return array(
			'identity'    => $header['senderIdentity'],
			'secret'      => $header['secret'],
			'buyerCookie' => trim((string) $setup->BuyerCookie),
			'returnUrl'   => trim((string) $setup->BrowserFormPost->URL),
			'operation'   => $operation,
			'auxIds'      => $auxIds,
			'payloadId'   => $header['payloadId'],
			'header'      => $header,
		);
	}

	/**
	 * A cXML response: a status, and on success where the browser goes.
	 *
	 * @param int    $code     200, 400, 401, 429 or 500
	 * @param string $text     The status word ("OK", "Unauthorized" ...).
	 * @param string $message  What went wrong, for a person reading the buyer system's log.
	 * @param string $startUrl The StartPage URL on success.
	 * @return string
	 */
	public static function cxmlResponse($code, $text, $message = '', $startUrl = '') {

		$xml = self::cxmlHead()
			.'<Response><Status code="'.(int) $code.'" text="'.self::x($text).'">'.self::x($message).'</Status>';

		if ($startUrl !== '') {
			$xml .= '<PunchOutSetupResponse><StartPage><URL>'.self::x($startUrl).'</URL></StartPage></PunchOutSetupResponse>';
		}

		return $xml.'</Response></cXML>';
	}

	/**
	 * The items as a cXML PunchOutOrderMessage.
	 *
	 * @param object  $session
	 * @param array[] $items
	 * @param string  $operationAllowed What the buyer's system may do with the lines later: edit (the
	 *                                  lines are frozen and can be reopened), inspect, or create.
	 * @return string
	 */
	public static function toCxmlOrderMessage($session, array $items, $operationAllowed = 'create') {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `identity` FROM `#__cbx_punchout_account` WHERE `id` = ".(int) $session->account_id);
		$buyerIdentity = (string) $db->loadResult();

		$store = ConfigboxStoreHelper::getStoreRecord();
		$supplier = !empty($store->shopname) ? (string) $store->shopname : 'ConfigBox';

		$total = 0.0;
		$currency = 'EUR';
		$lines = '';

		foreach ($items as $item) {

			$total += (float) $item['unitPriceNet'] * $item['quantity'];
			$currency = $item['currency'];

			$lines .= '<ItemIn quantity="'.(int) $item['quantity'].'">'
				.'<ItemID><SupplierPartID>'.self::x($item['partId']).'</SupplierPartID><SupplierPartAuxiliaryID>'.self::x($item['auxId']).'</SupplierPartAuxiliaryID></ItemID>'
				.'<ItemDetail>'
				.'<UnitPrice><Money currency="'.self::x($item['currency']).'">'.self::x($item['unitPriceNet']).'</Money></UnitPrice>'
				.'<Description xml:lang="'.self::x(substr((string) KText::getLanguageTag(), 0, 2)).'">'.self::x($item['description'].($item['longText'] !== '' ? ' - '.$item['longText'] : '')).'</Description>'
				.'<UnitOfMeasure>'.self::x($item['unit']).'</UnitOfMeasure>'
				.($item['classification'] ? '<Classification domain="'.self::x($item['classification']['domain']).'">'.self::x($item['classification']['code']).'</Classification>' : '<Classification domain="UNSPSC"></Classification>')
				.($item['manufacturerPartId'] !== '' ? '<ManufacturerPartID>'.self::x($item['manufacturerPartId']).'</ManufacturerPartID>' : '')
				.($item['manufacturer'] !== '' ? '<ManufacturerName>'.self::x($item['manufacturer']).'</ManufacturerName>' : '')
				.($item['leadTimeDays'] !== null ? '<LeadTime>'.(int) $item['leadTimeDays'].'</LeadTime>' : '')
				.'</ItemDetail>'
				.'</ItemIn>';
		}

		return self::cxmlHead()
			.'<Header>'
			.'<From><Credential domain="NetworkID"><Identity>'.self::x($supplier).'</Identity></Credential></From>'
			.'<To><Credential domain="NetworkID"><Identity>'.self::x($buyerIdentity).'</Identity></Credential></To>'
			.'<Sender><Credential domain="NetworkID"><Identity>'.self::x($supplier).'</Identity></Credential><UserAgent>ConfigBox</UserAgent></Sender>'
			.'</Header>'
			.'<Message><PunchOutOrderMessage>'
			.'<BuyerCookie>'.self::x((string) $session->buyer_cookie).'</BuyerCookie>'
			.'<PunchOutOrderMessageHeader operationAllowed="'.self::x($operationAllowed).'">'
			.'<Total><Money currency="'.self::x($currency).'">'.number_format($total, 2, '.', '').'</Money></Total>'
			.self::cxmlTax($session, $currency)
			.'</PunchOutOrderMessageHeader>'
			.$lines
			.'</PunchOutOrderMessage></Message></cXML>';
	}

	/**
	 * The header's <Tax> of a cart frozen into a quote: the tax that quote charges - worked out for the
	 * customer's address (ConfigboxTaxTreatment), so a buyer abroad sees no VAT and why - in words the
	 * buyer's system shows: "VAT 19%", or the note of a VAT-free export or intra-Community supply. Empty
	 * where nothing was frozen (Commerce off): the prices alone go back, as before.
	 *
	 * @param object $session
	 * @param string $currency
	 * @return string
	 */
	protected static function cxmlTax($session, $currency) {

		// The quote freezeRequisition() made, as it recorded it on the session
		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `quote_id` FROM `#__cbx_punchout_session` WHERE `id` = ?", array((int) $session->id));
		$quoteId = (int) $db->loadResult();

		if (!$quoteId) {
			return '';
		}

		$db->setPreparedQuery("SELECT `total_tax` FROM `#__cbx_quote` WHERE `id` = ?", array($quoteId));
		$tax = (float) $db->loadResult();

		$treatment = ConfigboxTaxTreatment::forQuote($quoteId);

		if ($treatment->exempt && $treatment->note !== '') {
			$description = $treatment->note;
		}
		else {
			$labels = array();
			foreach (Commerce2QuoteService::getTaxesByRate('quote', $quoteId) as $row) {
				$labels[] = Commerce2QuoteService::taxAtRateLabel($row['rate'], isset($row['name']) ? $row['name'] : '');
			}
			$description = $labels ? implode(', ', $labels) : KText::_('COMMERCE2_STORE_TOTAL_TAX');
		}

		return '<Tax><Money currency="'.self::x($currency).'">'.number_format($tax, 2, '.', '').'</Money>'
			.'<Description xml:lang="'.self::x(substr((string) KText::getLanguageTag(), 0, 2)).'">'.self::x($description).'</Description></Tax>';
	}

	/**
	 * Secure OCI: the answer to FUNCTION=INITIALIZE - the session id the browser is launched with and
	 * the transmission id the buyer's server fetches the cart with. SAP's published description names
	 * both values but not the elements; these are the names it uses for them.
	 *
	 * @param string $sessionId
	 * @param string $transmissionId
	 * @param string $startUrl
	 * @return string
	 */
	public static function toSecureOciInitialize($sessionId, $transmissionId, $startUrl) {
		return '<?xml version="1.0" encoding="UTF-8"?>'."\n"
			.'<ocisecurity><SessionId>'.self::x($sessionId).'</SessionId><SessionTransmissionId>'.self::x($transmissionId).'</SessionTransmissionId><URL>'.self::x($startUrl).'</URL></ocisecurity>';
	}

	/**
	 * Secure OCI: the cart as SAP's FUNCTION=RETRIEVEOCI answer - OCIField / OCIValue pairs.
	 *
	 * @param array $fields OCI field name => value
	 * @return string
	 */
	public static function toSecureOciCart(array $fields) {
		$xml = '<?xml version="1.0" encoding="UTF-8"?>'."\n".'<ocisecurity>';
		foreach ($fields as $name => $value) {
			$xml .= '<OCIField>'.self::x($name).'</OCIField><OCIValue>'.self::x($value).'</OCIValue>';
		}
		return $xml.'</ocisecurity>';
	}

	/**
	 * Secure OCI: the session a transmission id belongs to - once. The cart it carries was stored
	 * when the visitor transferred it.
	 *
	 * @param object $account
	 * @param string $transmissionId
	 * @return object|null
	 */
	public static function takeSecureCart($account, $transmissionId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT * FROM `#__cbx_punchout_session` WHERE `account_id` = ? AND `transmission_id_hash` = ?", array((int) $account->id, hash('sha256', (string) $transmissionId)));
		$session = $db->loadObject();

		if (!$session || $session->returned_at === null || $session->retrieved_at !== null || (string) $session->cart_payload === '') {
			return null;
		}

		$db->setPreparedQuery("UPDATE `#__cbx_punchout_session` SET `retrieved_at` = ? WHERE `id` = ? AND `retrieved_at` IS NULL", array(KenedoTimeHelper::getFormattedOnly('now', 'datetime'), (int) $session->id));
		$db->query();

		return ($db->getAffectedRows() > 0) ? $session : null;
	}

	/**
	 * @return string The XML declaration, the DOCTYPE and the opening cXML tag.
	 */
	public static function cxmlHead() {

		$host = parse_url((string) KenedoPlatform::p()->getUrlBase(), PHP_URL_HOST);

		return '<?xml version="1.0" encoding="UTF-8"?>'."\n"
			.'<!DOCTYPE cXML SYSTEM "http://xml.cxml.org/schemas/cXML/1.2.014/cXML.dtd">'."\n"
			.'<cXML payloadID="'.self::x(time().'.'.bin2hex(random_bytes(6)).'@'.($host ? $host : 'configbox')).'" timestamp="'.date('c').'">';
	}

	/**
	 * @param string $value
	 * @return string Escaped for XML text and attributes.
	 */
	public static function x($value) {
		return htmlspecialchars((string) $value, ENT_QUOTES | ENT_XML1, 'UTF-8');
	}

}
