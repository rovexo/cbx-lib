<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * Companies for everybody.
 *
 * Until here only sales partners had a company record (`cbx_sales_partner`), with their employees in
 * `cbx_sales_partner_employee`. A company that buys for itself was an organization party and nothing
 * else, and a shop account's company was a name typed into its billing address.
 *
 * From here on there is ONE company table for both: `cbx_company`, with `company_type` saying whether
 * the company is a sales partner or a direct customer, and `cbx_company_user` naming its people. What
 * the store agrees with a company (customer group first of all) sits on the company and reaches every
 * one of its people.
 *
 *  1. the two tables are renamed, `company_user.sales_partner_id` becomes `company_id`
 *  2. `company_type` is added - every company there is so far is a sales partner
 *  3. companies that buy for themselves (organization parties with role-carrying members) get their
 *     company record
 *  4. shop accounts that name a company in their billing address get that company: the account's
 *     address becomes the company's address, its customer group the company's group. Accounts join
 *     ONE company when they share a VAT number, or the same name (legal form and punctuation aside)
 *     in the same country and postal code. Accounts without a company name stay as they are.
 *     Where the accounts of a company are in different customer groups, the company gets none: each
 *     person keeps the group of their own account.
 *
 * `sales_partner_id` on territories, product rates, quotes and orders keeps its name: those rows
 * really do point at a sales partner, which is a company of that type.
 */

$db = KenedoPlatform::getDb();

// ---- 1. Rename -----------------------------------------------------------------------------------

if (ConfigboxUpdateHelper::tableExists('#__cbx_sales_partner') && ConfigboxUpdateHelper::tableExists('#__cbx_company') == false) {
	$db->setQuery("RENAME TABLE `#__cbx_sales_partner` TO `#__cbx_company`");
	$db->query();
}

if (ConfigboxUpdateHelper::tableExists('#__cbx_sales_partner_employee') && ConfigboxUpdateHelper::tableExists('#__cbx_company_user') == false) {
	$db->setQuery("RENAME TABLE `#__cbx_sales_partner_employee` TO `#__cbx_company_user`");
	$db->query();
}

if (ConfigboxUpdateHelper::tableExists('#__cbx_company') == false || ConfigboxUpdateHelper::tableExists('#__cbx_company_user') == false) {
	return;
}

if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_company_user', 'sales_partner_id')) {
	$db->setQuery("ALTER TABLE `#__cbx_company_user` CHANGE `sales_partner_id` `company_id` INT UNSIGNED NULL DEFAULT NULL");
	$db->query();
}

// ---- 2. The type ---------------------------------------------------------------------------------

if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_company', 'company_type') == false) {

	$db->setQuery("ALTER TABLE `#__cbx_company`
		ADD `company_type` VARCHAR(16) NOT NULL DEFAULT 'direct_customer' AFTER `party_id`,
		ADD KEY `idx_company_type` (`company_type`)");
	$db->query();

	// Whatever is in the table at this moment came from the sales partner screens.
	$db->setQuery("UPDATE `#__cbx_company` SET `company_type` = 'sales_partner'");
	$db->query();

	// A company the store adds is active unless it says otherwise ('pending' was the old default).
	$db->setQuery("ALTER TABLE `#__cbx_company` MODIFY `status` VARCHAR(16) NOT NULL DEFAULT 'approved'");
	$db->query();
}

$now = KenedoTimeHelper::getFormattedOnly('now', 'datetime');

// ---- 3. Companies that buy for themselves ----------------------------------------------------------

$db->setQuery("SELECT DISTINCT o.`id`, o.`display_name`, o.`email`, o.`phone`, o.`tax_id`, o.`created_at`
	FROM `#__cbx_party` AS o
	JOIN `#__cbx_party_relationship` AS r ON r.`to_party_id` = o.`id` AND r.`relation` = 'works_at' AND r.`role` IS NOT NULL
	LEFT JOIN `#__cbx_company` AS c ON c.`party_id` = o.`id`
	WHERE o.`kind` = 'organization' AND c.`id` IS NULL");
$organizations = $db->loadObjectList();

foreach ($organizations ?: array() as $organization) {

	$db->setPreparedQuery("INSERT INTO `#__cbx_company`
			(`party_id`, `company_type`, `company_name`, `company_email`, `company_phone`, `tax_id`, `status`, `applied_at`, `created_at`, `updated_at`)
		VALUES (:party, 'direct_customer', :name, :email, :phone, :tax, 'approved', :applied, :created, :updated)", array(
		'party'   => (int) $organization->id,
		'name'    => mb_substr((string) $organization->display_name, 0, 255),
		'email'   => $organization->email ?: null,
		'phone'   => $organization->phone ? mb_substr((string) $organization->phone, 0, 60) : null,
		'tax'     => $organization->tax_id ? mb_substr((string) $organization->tax_id, 0, 60) : null,
		'applied' => $organization->created_at ?: $now,
		'created' => $organization->created_at ?: $now,
		'updated' => $now,
	));
	$db->query();
}

// Their members, as the company's users. One person belongs to one company: who is somebody's user
// already (a sales partner's employee) stays that.
$db->setQuery("INSERT IGNORE INTO `#__cbx_company_user`
		(`party_id`, `company_id`, `status`, `company_name`, `requested_at`, `decided_at`, `created_at`, `updated_at`)
	SELECT r.`from_party_id`, c.`id`, 'approved', c.`company_name`, COALESCE(r.`created_at`, '".$db->getEscaped($now)."'), COALESCE(r.`created_at`, '".$db->getEscaped($now)."'), '".$db->getEscaped($now)."', '".$db->getEscaped($now)."'
	FROM `#__cbx_party_relationship` AS r
	JOIN `#__cbx_company` AS c ON c.`party_id` = r.`to_party_id` AND c.`company_type` = 'direct_customer'
	WHERE r.`relation` = 'works_at' AND r.`role` IS NOT NULL AND (r.`valid_to` IS NULL OR r.`valid_to` > UTC_TIMESTAMP())");
$db->query();

// ---- 4. Shop accounts that name a company ----------------------------------------------------------

if (ConfigboxUpdateHelper::tableExists('#__configbox_users') == false) {
	return;
}

$normalizeName = function($name) {
	$name = mb_strtolower(trim((string) $name));
	$name = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $name);
	$name = preg_replace('/\b(gmbh|mbh|ag|kg|og|ug|se|eu|ek|gbr|co|ltd|limited|llc|inc|corp|corporation|plc|sa|sarl|sas|srl|spa|bv|nv|ab|as|oy|aps|sro|doo|kft|sp z o o|company|und|and|the)\b/u', ' ', $name);
	return trim(preg_replace('/\s+/u', ' ', $name));
};

$normalizeCode = function($value) {
	return mb_strtoupper(preg_replace('/[^\p{L}\p{N}]+/u', '', (string) $value));
};

// Accounts somebody can sign in to, that name a company, and whose person belongs to no company yet.
$db->setQuery("SELECT u.`id`, u.`platform_user_id`, u.`billing_company_name`, u.`billing_first_name`, u.`billing_last_name`,
		u.`billing_address_line_1`, u.`billing_address_line_2`, u.`billing_postal_code`, u.`billing_city`,
		u.`billing_email`, u.`billing_phone`, u.`vat_number`, u.`group_id`, u.`created`,
		co.`country_2_code` AS `country_code`, p.`id` AS `party_id`
	FROM `#__configbox_users` AS u
	LEFT JOIN `#__configbox_countries` AS co ON co.`id` = u.`billing_country_id`
	LEFT JOIN `#__cbx_party` AS p ON p.`platform_user_id` = u.`platform_user_id` AND p.`kind` = 'person'
	WHERE u.`is_temporary` = 0 AND u.`platform_user_id` > 0 AND TRIM(u.`billing_company_name`) != ''
		AND NOT EXISTS (
			SELECT 1 FROM `#__cbx_party_relationship` AS r
			WHERE r.`from_party_id` = p.`id` AND r.`relation` = 'works_at' AND (r.`valid_to` IS NULL OR r.`valid_to` > UTC_TIMESTAMP())
		)
		AND NOT EXISTS (SELECT 1 FROM `#__cbx_company_user` AS cu WHERE cu.`party_id` = p.`id`)
	ORDER BY u.`created`, u.`id`");
$accounts = $db->loadObjectList();

if (!$accounts) {
	return;
}

// The direct customers the store keeps already - an account joins one of those before a new one is made.
$byTaxId = array();
$byNamePlace = array();

$db->setQuery("SELECT `id`, `party_id`, `company_name`, `tax_id`, `country_code`, `postal_code`, `customer_group_id` FROM `#__cbx_company` WHERE `company_type` = 'direct_customer'");

foreach ($db->loadObjectList() ?: array() as $company) {

	// Its group: only this script has given one to a direct customer yet, in a run that did not come to its end
	$entry = array('id' => (int) $company->id, 'party_id' => (int) $company->party_id, 'members' => 1, 'group_id' => $company->customer_group_id ? (int) $company->customer_group_id : null);

	if ($normalizeCode($company->tax_id) !== '') {
		$byTaxId[$normalizeCode($company->tax_id)] = $entry;
	}

	$name = $normalizeName($company->company_name);

	if ($name !== '' && $normalizeCode($company->postal_code) !== '') {
		$byNamePlace[$name.'|'.mb_strtoupper((string) $company->country_code).'|'.$normalizeCode($company->postal_code)] = $entry;
	}
}

$groupIds = array();
$db->setQuery("SELECT `id` FROM `#__configbox_groups`");
foreach ($db->loadResultList() ?: array() as $groupId) {
	$groupIds[(int) $groupId] = true;
}

$seenPlatformUsers = array();

foreach ($accounts as $account) {

	// Two ConfigBox users on one host account are one person.
	if (isset($seenPlatformUsers[$account->platform_user_id])) {
		continue;
	}
	$seenPlatformUsers[$account->platform_user_id] = true;

	$companyName = trim((string) $account->billing_company_name);
	$taxKey = $normalizeCode($account->vat_number);
	$name = $normalizeName($companyName);
	$placeKey = ($name !== '' && $normalizeCode($account->billing_postal_code) !== '')
		? $name.'|'.mb_strtoupper((string) $account->country_code).'|'.$normalizeCode($account->billing_postal_code)
		: '';

	$db->startTransaction();

	try {

		// The person's party - a shop account gets one the first time Commerce 2 meets it; here it is now.
		$partyId = (int) $account->party_id;

		if ($partyId === 0) {

			$displayName = trim($account->billing_first_name.' '.$account->billing_last_name);

			$db->setPreparedQuery("INSERT INTO `#__cbx_party`
					(`kind`, `platform_user_id`, `display_name`, `first_name`, `last_name`, `email`, `phone`, `is_anonymous`, `created_at`, `updated_at`)
				VALUES ('person', :platform, :display, :first, :last, :email, :phone, '0', :created, :updated)", array(
				'platform' => (int) $account->platform_user_id,
				'display'  => mb_substr($displayName !== '' ? $displayName : (string) $account->billing_email, 0, 255),
				'first'    => trim((string) $account->billing_first_name) !== '' ? trim((string) $account->billing_first_name) : null,
				'last'     => trim((string) $account->billing_last_name) !== '' ? trim((string) $account->billing_last_name) : null,
				'email'    => trim((string) $account->billing_email) !== '' ? trim((string) $account->billing_email) : null,
				'phone'    => trim((string) $account->billing_phone) !== '' ? trim((string) $account->billing_phone) : null,
				'created'  => $now,
				'updated'  => $now,
			));
			$db->query();
			$partyId = (int) $db->insertid();
		}

		$groupId = isset($groupIds[(int) $account->group_id]) ? (int) $account->group_id : null;
		$company = null;

		if ($taxKey !== '' && isset($byTaxId[$taxKey])) {
			$company = &$byTaxId[$taxKey];
		}
		elseif ($placeKey !== '' && isset($byNamePlace[$placeKey])) {
			$company = &$byNamePlace[$placeKey];
		}

		if ($company === null) {

			$db->setPreparedQuery("INSERT INTO `#__cbx_party` (`kind`, `display_name`, `email`, `phone`, `tax_id`, `is_anonymous`, `created_at`, `updated_at`)
				VALUES ('organization', :name, :email, :phone, :tax, '0', :created, :updated)", array(
				'name'    => mb_substr($companyName, 0, 255),
				'email'   => trim((string) $account->billing_email) !== '' ? trim((string) $account->billing_email) : null,
				'phone'   => trim((string) $account->billing_phone) !== '' ? trim((string) $account->billing_phone) : null,
				'tax'     => trim((string) $account->vat_number) !== '' ? trim((string) $account->vat_number) : null,
				'created' => $now,
				'updated' => $now,
			));
			$db->query();
			$organizationId = (int) $db->insertid();

			$countryCode = (strlen((string) $account->country_code) === 2) ? strtoupper($account->country_code) : null;

			$db->setPreparedQuery("INSERT INTO `#__cbx_company`
					(`party_id`, `company_type`, `company_name`, `company_email`, `company_phone`, `tax_id`,
					 `address_line1`, `address_line2`, `postal_code`, `city`, `country_code`,
					 `contact_first_name`, `contact_last_name`, `status`, `customer_group_id`, `applied_at`, `created_at`, `updated_at`)
				VALUES (:party, 'direct_customer', :name, :email, :phone, :tax, :line1, :line2, :postal, :city, :country,
					:first, :last, 'approved', :groupId, :applied, :created, :updated)", array(
				'party'   => $organizationId,
				'name'    => mb_substr($companyName, 0, 255),
				'email'   => trim((string) $account->billing_email) !== '' ? mb_substr(trim((string) $account->billing_email), 0, 255) : null,
				'phone'   => trim((string) $account->billing_phone) !== '' ? mb_substr(trim((string) $account->billing_phone), 0, 60) : null,
				'tax'     => trim((string) $account->vat_number) !== '' ? mb_substr(trim((string) $account->vat_number), 0, 60) : null,
				'line1'   => trim((string) $account->billing_address_line_1) !== '' ? mb_substr(trim((string) $account->billing_address_line_1), 0, 255) : null,
				'line2'   => trim((string) $account->billing_address_line_2) !== '' ? mb_substr(trim((string) $account->billing_address_line_2), 0, 255) : null,
				'postal'  => trim((string) $account->billing_postal_code) !== '' ? mb_substr(trim((string) $account->billing_postal_code), 0, 20) : null,
				'city'    => trim((string) $account->billing_city) !== '' ? mb_substr(trim((string) $account->billing_city), 0, 120) : null,
				'country' => $countryCode,
				'first'   => trim((string) $account->billing_first_name) !== '' ? mb_substr(trim((string) $account->billing_first_name), 0, 120) : null,
				'last'    => trim((string) $account->billing_last_name) !== '' ? mb_substr(trim((string) $account->billing_last_name), 0, 120) : null,
				'groupId' => $groupId,
				'applied' => $now,
				'created' => $now,
				'updated' => $now,
			));
			$db->query();

			$entry = array('id' => (int) $db->insertid(), 'party_id' => $organizationId, 'members' => 0, 'group_id' => $groupId);

			if ($taxKey !== '') {
				$byTaxId[$taxKey] = $entry;
				$company = &$byTaxId[$taxKey];
				if ($placeKey !== '' && !isset($byNamePlace[$placeKey])) {
					$byNamePlace[$placeKey] = &$byTaxId[$taxKey];
				}
			}
			elseif ($placeKey !== '') {
				$byNamePlace[$placeKey] = $entry;
				$company = &$byNamePlace[$placeKey];
			}
			else {
				$company = &$entry;
			}
		}

		// 'group_id' is what this script gave the company. Its people do not agree on one: it has none, and each keeps their own
		if (isset($company['group_id']) && $company['group_id'] !== $groupId) {
			$db->setPreparedQuery("UPDATE `#__cbx_company` SET `customer_group_id` = NULL WHERE `id` = :id", array('id' => $company['id']));
			$db->query();
			$company['group_id'] = null;
		}

		// The first account of a company administers it (may add colleagues); those after it buy.
		$role = ($company['members'] === 0) ? 'admin' : 'buyer';
		$company['members']++;

		$db->setPreparedQuery("INSERT INTO `#__cbx_party_relationship`
				(`from_party_id`, `to_party_id`, `relation`, `is_primary`, `valid_from`, `role`, `created_at`, `updated_at`)
			VALUES (:person, :company, 'works_at', '1', :validFrom, :role, :created, :updated)", array(
			'person' => $partyId, 'company' => $company['party_id'], 'validFrom' => $now, 'role' => $role, 'created' => $now, 'updated' => $now,
		));
		$db->query();

		$db->setPreparedQuery("INSERT IGNORE INTO `#__cbx_company_user`
				(`party_id`, `company_id`, `status`, `company_name`, `requested_at`, `decided_at`, `created_at`, `updated_at`)
			VALUES (:person, :company, 'approved', :name, :requested, :decided, :created, :updated)", array(
			'person' => $partyId, 'company' => $company['id'], 'name' => mb_substr($companyName, 0, 255),
			'requested' => $now, 'decided' => $now, 'created' => $now, 'updated' => $now,
		));
		$db->query();

		unset($company, $entry);

		$db->commitTransaction();
	}
	catch (Exception $e) {
		$db->rollbackTransaction();
		throw $e;
	}
}
