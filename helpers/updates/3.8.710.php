<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();
/**
 * 3.8.710 - who decided an approval, where the back office has users of its own (Magento):
 *
 *   cbx_company_user.decided_in_back_office                 1 when decided_by_user_id is a back-office user (decided in
 *   cbx_company_change_request.decided_in_back_office         the back office; on Magento an admin user), 0 when it is a
 *   cbx_agent_request.decided_in_back_office                  website account (the storefront's Approvals page, a regional
 *   cbx_machine_access.decided_in_back_office                 sales manager, somebody acted for with actAs()). NULL: decided
 *   cbx_quote.store_approval_decided_in_back_office           before 3.8.710 - looked up as a website account, as before.
 *   cbx_order.store_approval_decided_in_back_office         Copied from the quote with the decider's id.
 *
 * The names are looked up accordingly (ConfigboxApprovals::getDeciderName()). Old decisions are not guessed back.
 *
 * Idempotent: each column is added only when it is missing, one ALTER per table.
 */
$db = KenedoPlatform::getDb();

$columns = array(
	array('#__cbx_company_user', 'decided_in_back_office', 'decided_by_user_id'),
	array('#__cbx_company_change_request', 'decided_in_back_office', 'decided_by_user_id'),
	array('#__cbx_agent_request', 'decided_in_back_office', 'decided_by_user_id'),
	array('#__cbx_machine_access', 'decided_in_back_office', 'decided_by_user_id'),
	array('#__cbx_quote', 'store_approval_decided_in_back_office', 'store_approval_decided_by_user_id'),
	array('#__cbx_order', 'store_approval_decided_in_back_office', 'store_approval_decided_by_user_id'),
);

foreach ($columns as $column) {

	list($table, $field, $after) = $column;

	if (ConfigboxUpdateHelper::tableExists($table) == false || ConfigboxUpdateHelper::tableFieldExists($table, $field)) {
		continue;
	}

	$position = ConfigboxUpdateHelper::tableFieldExists($table, $after) ? ' AFTER `'.$after.'`' : '';

	$db->setQuery("ALTER TABLE `".$table."` ADD `".$field."` TINYINT(1) UNSIGNED NULL DEFAULT NULL".$position);
	$db->query();
}
