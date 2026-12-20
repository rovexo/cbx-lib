<?php
defined('CB_VALID_ENTRY') or die();

/**
 * ConfigboxCommerce2Party — the single seam between host-CMS authentication and the Commerce 2 `cbx_party`
 * identity. Everything CMS-specific about "who is logged in" is reached through the KenedoPlatform layer
 * (isLoggedIn / getUserId / getUserFullName), so this helper works unchanged on Joomla / WordPress /
 * Magento 2 — the storefront never touches a CMS user object directly.
 *
 * A logged-in CMS user maps to a `cbx_party` row via `platform_user_id` (the same pattern the legacy flow
 * uses to map a CMS user to `#__configbox_users.platform_user_id`, see helpers/user.php). The party is
 * created lazily on first use so a fresh customer doesn't need a pre-provisioned party.
 *
 * Phase-1 minimal: no organization hierarchy, no relationship rows. "Agent" is a heuristic (owns at least
 * one other party); the deferred org-hierarchy phase will replace isAgent()/listCustomersForAgent() with a
 * real role model — kept here so there is ONE place to change.
 *
 * @see docs/cb4-specs/com_configbox_commerce2_spec.md §5, §8
 * @see [[configbox-commerce2-mode-gate]]
 */
class ConfigboxCommerce2Party {

	/** What a list of an agent's customers carries of each */
	const CUSTOMER_COLUMNS = '`id`, `kind`, `display_name`, `first_name`, `last_name`, `email`, `phone`, `tax_id`, `is_anonymous`, `preferred_currency_id`, `default_billing_address_id`, `default_shipping_address_id`';

	/**
	 * The cbx_party id for the currently logged-in CMS user, or null if nobody is logged in / no party exists
	 * yet. Does NOT create a party — use resolveOrCreateCurrentParty() for that. This is the one for a page
	 * that only shows something: every helper that takes a party id answers "nothing" for none.
	 *
	 * @return int|null
	 */
	public static function getCurrentPartyId() {

		if (!KenedoPlatform::p()->isLoggedIn()) {
			return null;
		}

		$platformUserId = KenedoPlatform::p()->getUserId();

		return self::getPartyIdByPlatformUserId($platformUserId);
	}

	/**
	 * The cbx_party id for the currently logged-in CMS user, creating a bare person-party on first use: for a
	 * task that stores something for the person, and for the checkout. Not for a page that only reads.
	 * Throws if nobody is logged in (the storefront must gate on isLoggedIn() before calling this).
	 *
	 * @return int
	 * @throws Exception when no CMS user is logged in.
	 */
	public static function resolveOrCreateCurrentParty() {

		if (!KenedoPlatform::p()->isLoggedIn()) {
			throw new Exception('ConfigboxCommerce2Party: no CMS user is logged in.');
		}

		$platformUserId = KenedoPlatform::p()->getUserId();

		$partyId = self::getPartyIdByPlatformUserId($platformUserId);
		if ($partyId) {
			return $partyId;
		}

		// Lazily create a person-party linked to this CMS user. Name from the platform layer; email/phone stay
		// empty (the customer fills an address later). display_name defaults in ConfigboxModelParty if blank.
		$model = KenedoModel::getModel('ConfigboxModelParty');

		$data = new stdClass();
		foreach ($model->getProperties() as $name => $prop) {
			if ($prop->getPropertyDefinition('storeExternally')) {
				continue;
			}
			$data->$name = $prop->getPropertyDefinition('default');
		}

		$fullName = trim((string) KenedoPlatform::p()->getUserFullName());

		$data->id = 0;
		$data->kind = 'person';
		$data->display_name = ($fullName !== '') ? $fullName : null; // model fills COMMERCE2_PARTY_UNNAMED if null
		$data->platform_user_id = (string) $platformUserId;
		$data->is_anonymous = 0;

		// store() throws when it cannot, and the exception says whether the caller could have fixed it.
		$model->prepareForStorage($data);
		$model->store($data);

		return (int) $data->id;
	}

	/**
	 * Resolve a platform (CMS) user id to a cbx_party id.
	 *
	 * @param int|string $platformUserId
	 * @return int|null
	 */
	public static function getPartyIdByPlatformUserId($platformUserId) {

		if ($platformUserId === null || $platformUserId === '' || (int) $platformUserId === 0) {
			return null;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `id` FROM `#__cbx_party` WHERE `platform_user_id` = '".$db->getEscaped((string) $platformUserId)."' LIMIT 1");
		$id = $db->loadResult();

		return $id ? (int) $id : null;
	}

	/**
	 * The platform (CMS) user of a party - the other way round.
	 *
	 * @param int $partyId
	 * @return string The platform user id, '' for a party without an account
	 */
	public static function getPlatformUserIdOfParty($partyId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `platform_user_id` FROM `#__cbx_party` WHERE `id` = :id", array('id' => (int) $partyId));
		$userId = $db->loadResult();

		return ($userId === null || (string) $userId === '0') ? '' : (string) $userId;
	}

	/**
	 * The e-mail address to reach a person at - what the checkout puts in its Contact email field. The
	 * party's own address first; somebody with a login often has none on the party (a party made on first
	 * use by resolveOrCreateCurrentParty() starts without one), and then their store account holds it
	 * (`configbox_users.billing_email`, the same fallback Commerce2Quote::projectParty() takes). Works the
	 * same for a person on their own and for a member of a company: both sign in as a person party.
	 *
	 * @param int $partyId
	 * @return string '' when neither has one
	 */
	public static function getContactEmail($partyId) {

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `email`, `platform_user_id` FROM `#__cbx_party` WHERE `id` = :id", array('id' => (int) $partyId));
		$party = $db->loadObject();

		if (!$party) {
			return '';
		}

		$email = trim((string) $party->email);
		if ($email !== '' || empty($party->platform_user_id)) {
			return $email;
		}

		$db->setPreparedQuery("SELECT `billing_email` FROM `#__configbox_users` WHERE `platform_user_id` = :userId AND `is_temporary` = 0 ORDER BY `id` LIMIT 1", array('userId' => (string) $party->platform_user_id));

		return trim((string) $db->loadResult());
	}

	/**
	 * The cbx_party of a ConfigBox user - the bridge a token-bound caller (the storefront MCP server)
	 * needs, because it has no host session to ask. A ConfigBox user and a party meet at the host
	 * account both point to (`platform_user_id`), so a user without one has no party and cannot get
	 * one: quotes and orders belong to somebody who can sign in and see them again.
	 *
	 * @param int  $cbUserId
	 * @param bool $create Create the party when the user has a host account but no party yet.
	 * @return int|null
	 */
	public static function getPartyIdForCbUser($cbUserId, $create = true) {

		$cbUserId = (int) $cbUserId;
		if ($cbUserId === 0) {
			return null;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `platform_user_id`, `billing_first_name` AS `firstname`, `billing_last_name` AS `lastname`, `billing_email` AS `email`, `is_temporary` FROM `#__configbox_users` WHERE `id` = ".$cbUserId);
		$user = $db->loadObject();

		if (!$user || (int) $user->platform_user_id === 0 || (int) $user->is_temporary === 1) {
			return null;
		}

		$partyId = self::getPartyIdByPlatformUserId($user->platform_user_id);

		if ($partyId || !$create) {
			return $partyId;
		}

		$model = KenedoModel::getModel('ConfigboxModelParty');
		$data = self::emptyPartyRecord($model);

		$data->kind = 'person';
		$data->first_name = trim((string) $user->firstname) !== '' ? trim((string) $user->firstname) : null;
		$data->last_name = trim((string) $user->lastname) !== '' ? trim((string) $user->lastname) : null;
		$data->display_name = null;
		$data->email = trim((string) $user->email) !== '' ? trim((string) $user->email) : null;
		$data->platform_user_id = (string) $user->platform_user_id;
		$data->is_anonymous = 0;

		$model->prepareForStorage($data);
		$model->store($data);

		return (int) $data->id;
	}

	/**
	 * The ConfigBox user ids behind a party (through the shared host account). Used to move a sales
	 * partner's people into the partner's customer group when the store approves the company.
	 *
	 * @param int $partyId
	 * @return int[]
	 */
	public static function getCbUserIdsForParty($partyId) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT u.`id` FROM `#__cbx_party` AS p
			JOIN `#__configbox_users` AS u ON u.`platform_user_id` = p.`platform_user_id`
			WHERE p.`id` = ".(int) $partyId." AND p.`platform_user_id` IS NOT NULL AND p.`platform_user_id` != 0");
		$ids = $db->loadResultList();

		return $ids ? array_map('intval', $ids) : array();
	}

	/**
	 * The organizations a person belongs to (works_at, currently valid).
	 *
	 * @param int $partyId
	 * @return int[]
	 */
	public static function getOrganizationIds($partyId) {

		$partyId = (int) $partyId;
		if ($partyId === 0) {
			return array();
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `to_party_id` FROM `#__cbx_party_relationship`
			WHERE `from_party_id` = ".$partyId." AND `relation` = 'works_at'
			AND (`valid_to` IS NULL OR `valid_to` > UTC_TIMESTAMP())
			ORDER BY `is_primary` DESC, `id`");
		$ids = $db->loadResultList();

		return $ids ? array_map('intval', $ids) : array();
	}

	/**
	 * The people of an organization (the reverse of getOrganizationIds()).
	 *
	 * @param int $organizationPartyId
	 * @return int[]
	 */
	public static function getMemberIds($organizationPartyId) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `from_party_id` FROM `#__cbx_party_relationship`
			WHERE `to_party_id` = ".(int) $organizationPartyId." AND `relation` = 'works_at'
			AND (`valid_to` IS NULL OR `valid_to` > UTC_TIMESTAMP())");
		$ids = $db->loadResultList();

		return $ids ? array_map('intval', $ids) : array();
	}

	/**
	 * Every party id a person may act AS when it comes to owning customers and documents: itself and
	 * the organizations it works at. One list, so "is this my customer" and "is this my quote" cannot
	 * disagree about who "me" is.
	 *
	 * @param int $partyId
	 * @return int[]
	 */
	public static function getActingPartyIds($partyId) {

		$partyId = (int) $partyId;
		if ($partyId === 0) {
			return array();
		}

		return array_values(array_unique(array_merge(array($partyId), self::getOrganizationIds($partyId))));
	}

	/**
	 * Whether a party acts as a sales agent - adds, picks and raises documents for customers: it belongs to
	 * an APPROVED sales partner, or it is staff (isStaffParty()).
	 *
	 * Until 4.0.x a party that merely owned a customer counted too (the rule from before sales partners
	 * existed). As the cart exit let any signed-in customer create one, that made every customer an agent
	 * at will - so owning customers no longer decides it. The customers stay where they are.
	 *
	 * @param int $partyId
	 * @return bool
	 */
	public static function isAgent($partyId) {

		$partyId = (int) $partyId;
		if ($partyId === 0) {
			return false;
		}

		if (ConfigboxCommerce2Partner::getApprovedPartnerForParty($partyId)) {
			return true;
		}

		return self::isStaffParty($partyId);
	}

	/**
	 * Whether a party is one of the store's staff on the storefront: its account decides the store's
	 * approvals (ConfigboxApprovals::mayDecideStore()) or prices quotes (ConfigboxQuotePricing::mayPrice()).
	 * Staff may raise documents for customers they keep, like a sales partner's people.
	 *
	 * @param int $partyId
	 * @return bool
	 */
	public static function isStaffParty($partyId) {

		$platformUserId = self::getPlatformUserIdOfParty((int) $partyId);

		if ($platformUserId === '') {
			return false;
		}

		return ConfigboxApprovals::mayDecideStore($platformUserId) || ConfigboxQuotePricing::mayPrice($platformUserId);
	}

	/**
	 * The customers an agent may work for: its own and its company's.
	 *
	 * @param int    $agentPartyId
	 * @param string $term  Only those whose name (the company's, or the person's) or e-mail address has every
	 *                      word of it; '' for all
	 * @param int    $limit The most to return; 0 for all
	 * @return object[]
	 */
	public static function listCustomersForAgent($agentPartyId, $term = '', $limit = 0) {

		$acting = self::getActingPartyIds($agentPartyId);
		if (!$acting) {
			return array();
		}

		$conditions = '';
		$params = array('acting' => $acting);

		foreach (preg_split('/\s+/u', trim((string) $term), -1, PREG_SPLIT_NO_EMPTY) as $n => $word) {
			$conditions .= " AND CONCAT_WS(' ', `display_name`, `first_name`, `last_name`, `email`) LIKE :word".$n;
			$params['word'.$n] = '%'.addcslashes($word, '%_\\').'%';
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT ".self::CUSTOMER_COLUMNS."
			FROM `#__cbx_party`
			WHERE `owner_agent_party_id` IN (:acting)".$conditions."
			ORDER BY `display_name`, `id`", $params, 0, (int) $limit);
		$rows = $db->loadObjectList();

		return $rows ? $rows : array();
	}

	/**
	 * @param int $customerPartyId
	 * @param int $agentPartyId
	 * @return object|null The customer as listCustomersForAgent() has it - null when it is not the agent's
	 */
	public static function getCustomerOfAgent($customerPartyId, $agentPartyId) {

		if (self::agentOwnsCustomer($customerPartyId, $agentPartyId) == false) {
			return null;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT ".self::CUSTOMER_COLUMNS." FROM `#__cbx_party` WHERE `id` = :id", array('id' => (int) $customerPartyId));

		return $db->loadObject();
	}

	/**
	 * The party that owns a customer an agent creates: the agent's sales company when it has an
	 * approved one (so colleagues share the customer), otherwise the agent.
	 *
	 * @param int $agentPartyId
	 * @return int
	 */
	public static function getOwnerPartyIdForAgent($agentPartyId) {

		$partner = ConfigboxCommerce2Partner::getApprovedPartnerForParty($agentPartyId);

		return $partner ? (int) $partner->party_id : (int) $agentPartyId;
	}

	/**
	 * Create a customer party for an agent, or change one it owns. A customer has no login: it is a name
	 * and contact details the agent keeps, so documents can say who they are for.
	 *
	 * @param int   $agentPartyId
	 * @param array $fields   display_name, kind (person|organization), first_name, last_name, email, phone, tax_id, is_anonymous
	 * @param int   $customerPartyId 0 to create
	 * @return int the customer's party id
	 * @throws KenedoValidationException when the data is refused or the customer is not the agent's.
	 */
	public static function saveCustomerForAgent($agentPartyId, array $fields, $customerPartyId = 0) {

		$agentPartyId = (int) $agentPartyId;
		$customerPartyId = (int) $customerPartyId;

		if ($agentPartyId === 0) {
			throw new KenedoValidationException('An agent is required to keep a customer.');
		}

		$model = KenedoModel::getModel('ConfigboxModelParty');

		if ($customerPartyId) {

			if (self::agentOwnsCustomer($customerPartyId, $agentPartyId) == false) {
				throw new KenedoValidationException('That customer is not one of yours.');
			}

			$data = $model->getRecord($customerPartyId);
			if (!$data) {
				throw new KenedoValidationException('That customer is not one of yours.');
			}

		}
		else {
			$data = self::emptyPartyRecord($model);
			$data->kind = 'person';
			$data->owner_agent_party_id = self::getOwnerPartyIdForAgent($agentPartyId);
			$data->platform_user_id = null; // a customer an agent keeps has no login
			$data->is_anonymous = 0;
		}

		if (isset($fields['kind']) && ConfigboxCommerceEnums::isValid('partyKind', $fields['kind'])) {
			$data->kind = $fields['kind'];
		}

		foreach (array('display_name', 'first_name', 'last_name', 'email', 'phone', 'tax_id') as $key) {
			if (array_key_exists($key, $fields)) {
				$value = trim((string) $fields[$key]);
				$data->$key = ($value !== '') ? $value : null;
			}
		}

		if (array_key_exists('is_anonymous', $fields)) {
			$data->is_anonymous = empty($fields['is_anonymous']) ? 0 : 1;
		}

		// The currency the partner's quotes for this customer start in (an enabled one, or none).
		if (array_key_exists('preferred_currency_id', $fields)) {
			try {
				$data->preferred_currency_id = ConfigboxDocumentCurrency::normalizePreference($fields['preferred_currency_id']);
			}
			catch (KenedoValidationException $e) {
				throw new KenedoValidationException($e->getMessage(), array(array('field' => 'preferred_currency_id', 'label' => 'Preferred currency', 'message' => $e->getMessage())));
			}
		}

		// A person's display name follows the name parts when the caller changed those and did not
		// say what to show; prepareForStorage() only fills an EMPTY one.
		if (!array_key_exists('display_name', $fields) && (array_key_exists('first_name', $fields) || array_key_exists('last_name', $fields))) {
			$data->display_name = null;
		}

		$name = trim((string) $data->display_name.' '.(string) $data->first_name.' '.(string) $data->last_name);

		// The one set of rules for the partner area's customer form and cbx_shop_save_customer.
		if ($name === '') {
			$message = KText::_('COMMERCE2_PARTNER_CUSTOMER_NAME_NEEDED', 'A customer needs a name.');
			throw new KenedoValidationException($message, array(array('field' => 'display_name', 'label' => 'Name', 'message' => $message)));
		}

		if (!empty($data->email) && filter_var($data->email, FILTER_VALIDATE_EMAIL) === false) {
			$message = KText::_('COMMERCE2_PARTNER_EMAIL_INVALID', 'That e-mail address is not valid.');
			throw new KenedoValidationException($message, array(array('field' => 'email', 'label' => 'Email', 'message' => $message)));
		}

		$model->prepareForStorage($data);
		$model->store($data);

		return (int) $data->id;
	}

	/**
	 * The older, narrower way in, kept for the storefront picker.
	 *
	 * @param int         $agentPartyId
	 * @param string      $displayName
	 * @param string|null $email
	 * @param bool        $isAnonymous
	 * @return int the new party id
	 * @throws Exception on a storage failure.
	 */
	public static function createCustomerForAgent($agentPartyId, $displayName, $email = null, $isAnonymous = false) {

		return self::saveCustomerForAgent($agentPartyId, array(
			'display_name' => $displayName,
			'email'        => $email,
			'is_anonymous' => $isAnonymous ? 1 : 0,
		));
	}

	/**
	 * Whether a customer is the agent's - its own or its company's. The authorization guard every
	 * path uses before acting on a customer id it was handed.
	 *
	 * @param int $customerPartyId
	 * @param int $agentPartyId
	 * @return bool
	 */
	public static function agentOwnsCustomer($customerPartyId, $agentPartyId) {

		$customerPartyId = (int) $customerPartyId;
		$acting = self::getActingPartyIds($agentPartyId);

		if ($customerPartyId === 0 || !$acting) {
			return false;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT COUNT(*) FROM `#__cbx_party`
			WHERE `id` = ".$customerPartyId." AND `owner_agent_party_id` IN (".implode(',', $acting).")");

		return ((int) $db->loadResult()) > 0;
	}

	/**
	 * A record with every stored property present, at its default (store() wants a complete record).
	 *
	 * @param KenedoModel $model
	 * @return object
	 */
	public static function emptyPartyRecord($model) {

		$data = new stdClass();

		foreach ($model->getProperties() as $name => $prop) {
			if ($prop->getPropertyDefinition('storeExternally')) {
				continue;
			}
			$data->$name = $prop->getPropertyDefinition('default');
		}

		$data->id = 0;

		return $data;
	}

}
