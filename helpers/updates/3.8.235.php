<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.235 - Company accounts: suspending a colleague, and handing a leaver's quotes and orders over.
 *
 *   Martin, reviewing the customer area's Company tab: "what happens to the ownership of the quotes and
 *   orders of the deleted user?" and "maybe add 'suspend account'".
 *
 *   #__cbx_party_relationship
 *     suspended_at            when an administrator of the buying company (or the store) suspended
 *                             this member - NULL = active. A suspended member cannot sign in, their
 *                             sessions end and their API keys / AI agent connections are refused
 *                             (ConfigboxCommerce2Mandate::isSuspendedCbUser()).
 *     suspended_by_party_id   the company administrator who did it (NULL: the store's staff)
 *
 *   #__cbx_quote / #__cbx_order
 *     handed_over_from_party_id  the member whose document this was before an administrator took them
 *                                out of the company account: the document now belongs to that
 *                                administrator (author / customer), this column keeps who made it.
 *     handed_over_at             when that happened
 *
 *   All nullable, no data written: nothing is suspended or handed over before this version.
 *   Idempotent: every column is guarded.
 *
 * @see ConfigboxCommerce2Mandate::suspendMember(), ConfigboxCommerce2Mandate::removeMember()
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbx_party_relationship')) {

	if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_party_relationship', 'suspended_at') == false) {
		$db->setQuery("ALTER TABLE `#__cbx_party_relationship` ADD `suspended_at` DATETIME NULL DEFAULT NULL");
		$db->query();
	}

	if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_party_relationship', 'suspended_by_party_id') == false) {
		$db->setQuery("ALTER TABLE `#__cbx_party_relationship` ADD `suspended_by_party_id` INT UNSIGNED NULL DEFAULT NULL");
		$db->query();
	}
}

foreach (array('#__cbx_quote', '#__cbx_order') as $table) {

	if (ConfigboxUpdateHelper::tableExists($table) == false) {
		continue;
	}

	if (ConfigboxUpdateHelper::tableFieldExists($table, 'handed_over_from_party_id') == false) {
		$db->setQuery("ALTER TABLE `".$table."` ADD `handed_over_from_party_id` INT UNSIGNED NULL DEFAULT NULL");
		$db->query();
	}

	if (ConfigboxUpdateHelper::tableFieldExists($table, 'handed_over_at') == false) {
		$db->setQuery("ALTER TABLE `".$table."` ADD `handed_over_at` DATETIME NULL DEFAULT NULL");
		$db->query();
	}
}
