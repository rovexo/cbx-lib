<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * Every sales partner has a customer group.
 *
 * The group was optional ("keep their current group"); it is required for a sales partner now, since
 * it is what gives the partner's people their prices. A sales partner that has none gets
 *   1. the group most of its employees' shop accounts are in - so nobody's prices change - else
 *   2. the store's default customer group (the setting), else
 *   3. the group with the lowest id (the one the installation creates).
 * Direct customers are left alone: no group there means each person keeps their own.
 *
 * The same rule as ConfigboxCommerce2Company::getDefaultPartnerGroupId(). Re-running finds no sales
 * partner without a group and changes nothing.
 */

$db = KenedoPlatform::getDb();

$hasCompanies = ConfigboxUpdateHelper::tableExists('#__cbx_company')
	&& ConfigboxUpdateHelper::tableFieldExists('#__cbx_company', 'customer_group_id')
	&& ConfigboxUpdateHelper::tableFieldExists('#__cbx_company', 'company_type');

if ($hasCompanies && ConfigboxUpdateHelper::tableExists('#__configbox_groups')) {

	$defaultGroupId = 0;

	if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_config', 'default_customer_group_id')) {
		$db->setQuery("SELECT g.`id` FROM `#__configbox_config` AS c JOIN `#__configbox_groups` AS g ON g.`id` = c.`default_customer_group_id` LIMIT 1");
		$defaultGroupId = (int) $db->loadResult();
	}

	if (!$defaultGroupId) {
		$db->setQuery("SELECT MIN(`id`) FROM `#__configbox_groups`");
		$defaultGroupId = (int) $db->loadResult();
	}

	$db->setQuery("SELECT `id`, `party_id` FROM `#__cbx_company` WHERE `company_type` = 'sales_partner' AND `customer_group_id` IS NULL");
	$partners = (array) $db->loadObjectList();

	$canReadEmployees = ConfigboxUpdateHelper::tableExists('#__cbx_party')
		&& ConfigboxUpdateHelper::tableExists('#__cbx_party_relationship')
		&& ConfigboxUpdateHelper::tableFieldExists('#__configbox_users', 'group_id');

	foreach ($partners as $partner) {

		$groupId = 0;

		if ($canReadEmployees && (int) $partner->party_id > 0) {
			$db->setQuery("SELECT u.`group_id`
				FROM `#__cbx_party_relationship` AS r
				JOIN `#__cbx_party` AS p ON p.`id` = r.`from_party_id` AND p.`platform_user_id` > 0
				JOIN `#__configbox_users` AS u ON u.`platform_user_id` = p.`platform_user_id`
				JOIN `#__configbox_groups` AS g ON g.`id` = u.`group_id`
				WHERE r.`relation` = 'works_at' AND r.`to_party_id` = ".(int) $partner->party_id."
				GROUP BY u.`group_id`
				ORDER BY COUNT(*) DESC, u.`group_id`
				LIMIT 1");
			$groupId = (int) $db->loadResult();
		}

		if (!$groupId) {
			$groupId = $defaultGroupId;
		}

		// A store without any customer group: nothing to assign. The form asks for one on the next save.
		if ($groupId) {
			$db->setQuery("UPDATE `#__cbx_company` SET `customer_group_id` = ".$groupId." WHERE `id` = ".(int) $partner->id." AND `customer_group_id` IS NULL");
			$db->query();
		}
	}
}
