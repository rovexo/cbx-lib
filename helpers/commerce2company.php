<?php
defined('CB_VALID_ENTRY') or die();

/**
 * Companies - of every kind.
 *
 * Whoever signs in is a person; the store deals with their COMPANY. A company is one `cbx_company`
 * row (plus the organization party that stands for it on documents), and its people are the person
 * parties tied to that party by a `works_at` relationship, each with a `cbx_company_user` row.
 *
 * `company_type` says what the company is to the store:
 *
 *  - sales_partner   - sells the store's products on. Everything a partner has (partner code, prices
 *                      and conditions, commission, territories, its own customers) is read through
 *                      ConfigboxCommerce2Partner, which looks at companies of this type only.
 *  - direct_customer - buys for itself. Its people carry a role (buyer, approver, administrator) and
 *                      order limits, see ConfigboxCommerce2Mandate.
 *
 * What the store agrees with a company reaches all of its people. The customer group is the first
 * such thing: a person in a company gets the COMPANY's group (see getCustomerGroupIdForPlatformUser());
 * the group on their own shop account only counts while they belong to no company, or the company
 * names none.
 *
 * A person belongs to one company.
 */
class ConfigboxCommerce2Company {

	const TYPE_SALES_PARTNER = 'sales_partner';
	const TYPE_DIRECT_CUSTOMER = 'direct_customer';

	/**
	 * @var array[] platform user id => int|false
	 */
	protected static $groupByPlatformUser = array();

	/**
	 * @var array[] party id => object|false
	 */
	protected static $byParty = array();

	/**
	 * @return string[] type => label
	 */
	public static function getTypes() {
		return array(
			self::TYPE_DIRECT_CUSTOMER => KText::_('COMMERCE2_COMPANY_TYPE_DIRECT', 'Direct customer'),
			self::TYPE_SALES_PARTNER   => KText::_('COMMERCE2_COMPANY_TYPE_PARTNER', 'Sales partner'),
		);
	}

	/**
	 * @param int $companyId
	 * @return object|null The cbx_company row.
	 */
	/**
	 * @param string|null $code Two-letter country code
	 * @return int|null The id of that country in the store's list, NULL when it has none
	 */
	public static function getCountryIdForCode($code) {

		$code = strtoupper(trim((string) $code));

		if (strlen($code) !== 2) {
			return null;
		}

		$db = KenedoPlatform::getDb();
		$db->setPreparedQuery("SELECT `id` FROM `#__configbox_countries` WHERE `country_2_code` = :code ORDER BY `id` LIMIT 1", array('code' => $code));
		$id = $db->loadResult();

		return $id ? (int) $id : null;
	}

	/**
	 * @param int|null $countryId
	 * @return string|null The country's two-letter code, NULL when there is no such country
	 */
	public static function getCountryCodeForId($countryId) {

		if (empty($countryId)) {
			return null;
		}

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT `country_2_code` FROM `#__configbox_countries` WHERE `id` = ".(int) $countryId);
		$code = $db->loadResult();

		return (strlen((string) $code) === 2) ? strtoupper((string) $code) : null;
	}

	public static function getCompany($companyId) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT * FROM `#__cbx_company` WHERE `id` = ".(int) $companyId);
		$row = $db->loadObject();

		return $row ? $row : null;
	}

	/**
	 * The company a person belongs to - of either type, whatever its status.
	 *
	 * @param int $personPartyId
	 * @return object|null The cbx_company row.
	 */
	public static function getCompanyForParty($personPartyId) {

		$personPartyId = (int) $personPartyId;

		if ($personPartyId === 0) {
			return null;
		}

		if (!array_key_exists($personPartyId, self::$byParty)) {

			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT c.*
				FROM `#__cbx_party_relationship` AS r
				JOIN `#__cbx_company` AS c ON c.`party_id` = r.`to_party_id`
				WHERE r.`from_party_id` = ".$personPartyId." AND r.`relation` = 'works_at'
					AND (r.`valid_to` IS NULL OR r.`valid_to` > UTC_TIMESTAMP())
				ORDER BY r.`is_primary` DESC, r.`id`
				LIMIT 1");
			$row = $db->loadObject();

			self::$byParty[$personPartyId] = $row ? $row : false;
		}

		return self::$byParty[$personPartyId] ? self::$byParty[$personPartyId] : null;
	}

	/**
	 * The company behind a shop account.
	 *
	 * @param int $cbUserId
	 * @return object|null
	 */
	public static function getCompanyForCbUser($cbUserId) {

		$partyId = ConfigboxCommerce2Party::getPartyIdForCbUser($cbUserId, false);

		return $partyId ? self::getCompanyForParty($partyId) : null;
	}

	/**
	 * The customer group a signed-in account gets from its company - the one place "group by company"
	 * is decided. ConfigboxUserHelper::getUser() asks this for every account it loads.
	 *
	 * A company that is suspended, or names no group (or one that no longer exists), decides nothing:
	 * the account's own group counts then.
	 *
	 * @param int|string $platformUserId
	 * @return int|null
	 */
	public static function getCustomerGroupIdForPlatformUser($platformUserId) {

		$platformUserId = (int) $platformUserId;

		if ($platformUserId === 0) {
			return null;
		}

		if (!array_key_exists($platformUserId, self::$groupByPlatformUser)) {

			$groupId = false;

			try {
				$db = KenedoPlatform::getDb();
				$db->setQuery("SELECT c.`customer_group_id`
					FROM `#__cbx_party` AS p
					JOIN `#__cbx_party_relationship` AS r ON r.`from_party_id` = p.`id` AND r.`relation` = 'works_at'
						AND (r.`valid_to` IS NULL OR r.`valid_to` > UTC_TIMESTAMP())
					JOIN `#__cbx_company` AS c ON c.`party_id` = r.`to_party_id`
					JOIN `#__configbox_groups` AS g ON g.`id` = c.`customer_group_id`
					WHERE p.`platform_user_id` = ".$platformUserId." AND p.`kind` = 'person' AND c.`status` = 'approved'
					ORDER BY r.`is_primary` DESC, r.`id`
					LIMIT 1");
				$found = $db->loadResult();
				$groupId = $found ? (int) $found : false;
			}
			catch (Exception $e) {
				// A site in the middle of an upgrade has no company table yet. Its accounts keep their own group.
				$groupId = false;
			}

			self::$groupByPlatformUser[$platformUserId] = $groupId;
		}

		return self::$groupByPlatformUser[$platformUserId] ? self::$groupByPlatformUser[$platformUserId] : null;
	}

	/**
	 * The store's default customer group: the setting `default_customer_group_id`, else the group
	 * with the lowest id (the one the installation creates).
	 *
	 * @return int|null null on a store without any group
	 */
	public static function getStoreDefaultGroupId() {

		$db = KenedoPlatform::getDb();
		$groupId = (int) CbSettings::getInstance()->get('default_customer_group_id');

		if ($groupId) {
			$db->setQuery("SELECT `id` FROM `#__configbox_groups` WHERE `id` = ".$groupId);
			$groupId = (int) $db->loadResult();
		}

		if (!$groupId) {
			$db->setQuery("SELECT MIN(`id`) FROM `#__configbox_groups`");
			$groupId = (int) $db->loadResult();
		}

		return $groupId ? $groupId : null;
	}

	/**
	 * The customer group a sales partner gets when nobody chose one (a company added by approving an
	 * account request, a fixture, an import): the group most of the given people's shop accounts are
	 * in - so their prices stay what they were - else the store's default group.
	 *
	 * @param int[] $personPartyIds The people who sign in for the company, if any are known yet.
	 * @return int|null
	 * @see helpers/updates/3.8.50.php - the same rule, for the sales partners that had no group
	 */
	public static function getDefaultPartnerGroupId(array $personPartyIds = array()) {

		$personPartyIds = array_filter(array_map('intval', $personPartyIds));

		if ($personPartyIds) {

			$db = KenedoPlatform::getDb();
			$db->setQuery("SELECT u.`group_id`
				FROM `#__cbx_party` AS p
				JOIN `#__configbox_users` AS u ON u.`platform_user_id` = p.`platform_user_id`
				JOIN `#__configbox_groups` AS g ON g.`id` = u.`group_id`
				WHERE p.`id` IN (".implode(',', $personPartyIds).") AND p.`platform_user_id` > 0
				GROUP BY u.`group_id`
				ORDER BY COUNT(*) DESC, u.`group_id`
				LIMIT 1");
			$groupId = (int) $db->loadResult();

			if ($groupId) {
				return $groupId;
			}
		}

		return self::getStoreDefaultGroupId();
	}

	/**
	 * What a shop account says about its company - the starting point for a company record made from
	 * it. The account's billing address becomes the company's address.
	 *
	 * @param int $cbUserId
	 * @return object|null Company columns by name, plus `platform_user_id`; null when there is no such account.
	 */
	public static function getProfileFromCbUser($cbUserId) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("SELECT u.*, co.`country_2_code` AS `country_code`
			FROM `#__configbox_users` AS u
			LEFT JOIN `#__configbox_countries` AS co ON co.`id` = u.`billing_country_id`
			WHERE u.`id` = ".(int) $cbUserId);
		$user = $db->loadObject();

		if (!$user) {
			return null;
		}

		$personName = trim($user->billing_first_name.' '.$user->billing_last_name);

		$profile = new stdClass();
		// A private person's "company" is the person - the store can still keep conditions for it.
		$profile->company_name = (trim((string) $user->billing_company_name) !== '') ? trim((string) $user->billing_company_name) : $personName;
		$profile->company_email = self::textOrNull($user->billing_email, 255);
		$profile->company_phone = self::textOrNull($user->billing_phone, 60);
		$profile->tax_id = self::textOrNull($user->vat_number, 60);
		$profile->address_line1 = self::textOrNull($user->billing_address_line_1, 255);
		$profile->address_line2 = self::textOrNull($user->billing_address_line_2, 255);
		$profile->postal_code = self::textOrNull($user->billing_postal_code, 20);
		$profile->city = self::textOrNull($user->billing_city, 120);
		$profile->country_code = (strlen((string) $user->country_code) === 2) ? strtoupper($user->country_code) : null;
		$profile->contact_first_name = self::textOrNull($user->billing_first_name, 120);
		$profile->contact_last_name = self::textOrNull($user->billing_last_name, 120);
		$profile->customer_group_id = ((int) $user->group_id > 0) ? (int) $user->group_id : null;
		$profile->platform_user_id = (int) $user->platform_user_id;
		$profile->is_temporary = (int) $user->is_temporary;

		return $profile;
	}

	/**
	 * Creates a company: the organization party and the company record.
	 *
	 * @param string $type    sales_partner | direct_customer
	 * @param object $profile Company columns by name; company_name is needed.
	 * @return object The cbx_company row.
	 * @throws KenedoValidationException
	 */
	public static function create($type, $profile) {

		if (!isset(self::getTypes()[$type])) {
			throw new KenedoValidationException('"'.$type.'" is not a company type. Use one of: '.implode(', ', array_keys(self::getTypes())).'.');
		}

		$name = isset($profile->company_name) ? trim((string) $profile->company_name) : '';

		if ($name === '') {
			throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_NAME_NEEDED', 'Please enter the company\'s name.'));
		}

		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');
		$columns = ConfigboxUpdateHelper::getColumnNames('#__cbx_company');

		$company = new stdClass();

		foreach ((array) $profile as $column => $value) {
			if (isset($columns[$column]) && $value !== null && $value !== '') {
				$company->$column = $value;
			}
		}

		if (!empty($company->country_code) && isset($columns['country_id'])) {
			$company->country_id = self::getCountryIdForCode($company->country_code);
		}

		$company->id = null;
		$company->company_type = $type;
		$company->company_name = mb_substr($name, 0, 255);
		$company->party_id = !empty($profile->party_id) ? (int) $profile->party_id : ConfigboxCommerce2Partner::createOrganizationParty($company);
		$company->status = 'approved';
		$company->pricing_mode = 'inherit';
		$company->may_place_orders = 1;
		$company->customer_disclosure = 'inherit';

		// A sales partner has a customer group; one that comes without gets the store's default.
		if ($type === self::TYPE_SALES_PARTNER && empty($company->customer_group_id)) {
			$company->customer_group_id = self::getDefaultPartnerGroupId();
		}

		$company->applied_at = $now;
		$company->created_at = $now;
		$company->updated_at = $now;

		KenedoPlatform::getDb()->insertObject('#__cbx_company', $company, 'id');

		self::flushCache();

		ConfigboxWebhookEvents::emit(ConfigboxWebhookEvents::COMPANY_CREATED, (int) $company->id, array(), array(), 'created');

		return self::getCompany((int) $company->id);
	}

	/**
	 * Makes a company from what a shop account says about it, and puts the account's person in it -
	 * the one step behind the back office's "Create company" button.
	 *
	 * @param int    $cbUserId
	 * @param string $type sales_partner | direct_customer
	 * @return object The cbx_company row.
	 * @throws KenedoValidationException
	 */
	public static function createForCbUser($cbUserId, $type = self::TYPE_DIRECT_CUSTOMER) {

		$profile = self::getProfileFromCbUser($cbUserId);

		if (!$profile || $profile->platform_user_id === 0 || $profile->is_temporary === 1) {
			throw new KenedoValidationException(KText::_('COMMERCE2_COMPANY_NEEDS_ACCOUNT', 'Only a customer with a shop account can belong to a company. This one has not registered.'));
		}

		$personPartyId = (int) ConfigboxCommerce2Party::getPartyIdForCbUser($cbUserId);
		$existing = self::getCompanyForParty($personPartyId);

		if ($existing) {
			throw new KenedoValidationException(sprintf(KText::_('COMMERCE2_COMPANY_HAS_ONE', 'This customer belongs to %s already.'), $existing->company_name));
		}

		unset($profile->platform_user_id, $profile->is_temporary);

		$db = KenedoPlatform::getDb();
		$db->startTransaction();

		try {
			$company = self::create($type, $profile);
			ConfigboxCommerce2Partner::addPersonParty((int) $company->id, $personPartyId);
			$db->commitTransaction();
		}
		catch (Exception $e) {
			$db->rollbackTransaction();
			throw $e;
		}

		self::flushCache();

		return $company;
	}

	/**
	 * Records a person as a company's user (the row the back office lists). The `works_at`
	 * relationship is what makes them one; this is its record.
	 *
	 * @param int $companyId
	 * @param int $personPartyId
	 */
	public static function markUser($companyId, $personPartyId) {

		$company = self::getCompany($companyId);

		if (!$company) {
			return;
		}

		$db = KenedoPlatform::getDb();
		$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');

		$db->setPreparedQuery("INSERT INTO `#__cbx_company_user` (`party_id`, `company_id`, `status`, `request_type`, `company_name`, `requested_at`, `decided_at`, `created_at`, `updated_at`)
			VALUES (:party, :company, 'approved', :type, :name, :requested, :decided, :created, :updated)
			ON DUPLICATE KEY UPDATE `company_id` = VALUES(`company_id`), `status` = 'approved', `request_type` = VALUES(`request_type`),
				`decided_at` = COALESCE(`decided_at`, VALUES(`decided_at`)), `updated_at` = VALUES(`updated_at`)", array(
			'party'     => (int) $personPartyId,
			'company'   => (int) $company->id,
			'type'      => ($company->company_type === self::TYPE_SALES_PARTNER) ? self::TYPE_SALES_PARTNER : self::TYPE_DIRECT_CUSTOMER,
			'name'      => (string) $company->company_name,
			'requested' => $now,
			'decided'   => $now,
			'created'   => $now,
			'updated'   => $now,
		));
		$db->query();

		self::flushCache();
	}

	/**
	 * Brings a company's people in line with its type. In a company that buys for itself everybody has
	 * a role (the one who has been there longest administers it, the others buy); a sales partner's
	 * employees have none - that is how ConfigboxCommerce2Mandate tells the two apart.
	 *
	 * @param int $companyId
	 */
	public static function applyTypeToUsers($companyId) {

		$company = self::getCompany($companyId);

		if (!$company) {
			return;
		}

		$db = KenedoPlatform::getDb();
		$where = "`to_party_id` = ".(int) $company->party_id." AND `relation` = 'works_at'";

		if ($company->company_type === self::TYPE_SALES_PARTNER) {
			$db->setQuery("UPDATE `#__cbx_party_relationship` SET `role` = NULL, `order_limit_net` = NULL, `order_limit_month_net` = NULL WHERE ".$where." AND `role` IS NOT NULL");
			$db->query();
		}
		else {
			$db->setQuery("SELECT COUNT(*) FROM `#__cbx_party_relationship` WHERE ".$where." AND `role` = 'admin'");

			if ((int) $db->loadResult() === 0) {
				$db->setQuery("UPDATE `#__cbx_party_relationship` SET `role` = 'admin' WHERE ".$where." ORDER BY `id` LIMIT 1");
				$db->query();
			}

			$db->setQuery("UPDATE `#__cbx_party_relationship` SET `role` = 'buyer' WHERE ".$where." AND `role` IS NULL");
			$db->query();
		}

		ConfigboxCommerce2Mandate::flushCache();
		ConfigboxCommerce2Partner::flushCache();
	}

	/**
	 * Forgets that a person was a company's user (after their `works_at` relationship is gone).
	 *
	 * @param int $personPartyId
	 * @param int $companyPartyId The company's organization party.
	 */
	public static function unmarkUser($personPartyId, $companyPartyId) {

		$db = KenedoPlatform::getDb();
		$db->setQuery("DELETE cu FROM `#__cbx_company_user` AS cu
			JOIN `#__cbx_company` AS c ON c.`id` = cu.`company_id`
			WHERE cu.`party_id` = ".(int) $personPartyId." AND c.`party_id` = ".(int) $companyPartyId);
		$db->query();

		self::flushCache();
	}

	/**
	 * Forget what was looked up - after anything that changes who belongs where, or a company's group.
	 * Also resets the shop accounts ConfigboxUserHelper remembers, since their group comes from here.
	 */
	public static function flushCache() {
		self::$groupByPlatformUser = array();
		self::$byParty = array();
		ConfigboxUserHelper::resetUserCache();
	}

	/**
	 * @param mixed $value
	 * @param int   $length
	 * @return string|null
	 */
	protected static function textOrNull($value, $length) {
		$value = trim((string) $value);
		return ($value !== '') ? mb_substr($value, 0, $length) : null;
	}

}
