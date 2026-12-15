<?php
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.265 - Sales partner supervisors: a role for a partner's employees, and who sees which documents.
 *
 *   Martin: "Do sales partner accounts have roles like administrator etc? Make one called supervisor and
 *   they shall be able to see all accounts' orders and quotes. They shall be able to invite new
 *   colleagues, suspend existing accounts."
 *
 *   #__cbx_party_relationship
 *     partner_role   on a sales partner's `works_at` row: `supervisor`, or NULL for an ordinary
 *                    employee. A column of its own and NOT `role`: `role IS NOT NULL` is what marks a
 *                    member of a company that buys for itself everywhere (mandates, approvals, the
 *                    colleagues whose documents a buyer sees, the API's `role`).
 *
 *   #__cbx_company
 *     employee_visibility   what a sales partner's ordinary employees see: `own` (the quotes and orders
 *                           they raised themselves), `all` (every document of the company), `inherit`
 *                           (the store setting `partner_employee_visibility`, `own` unless changed).
 *                           Supervisors always see all of them.
 *
 *   #__cbx_invitation
 *     invited_by_party_id   the partner's supervisor who invited (NULL: the store's staff)
 *
 *   EXISTING sales partners get `all`: before this version every colleague saw every document of the
 *   company, and an update takes nothing away from anybody. Only partners made from now on start with
 *   the store's setting. Nobody is made a supervisor here - that is the store's decision.
 *
 *   Idempotent: every column is guarded, and the existing partners are set only in the run that adds
 *   the column (a later run never overwrites what the store chose).
 *
 * @see ConfigboxCommerce2Partner::seesAllDocuments()
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbx_party_relationship')) {
	if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_party_relationship', 'partner_role') == false) {
		$db->setQuery("ALTER TABLE `#__cbx_party_relationship` ADD `partner_role` VARCHAR(16) NULL DEFAULT NULL");
		$db->query();
	}
}

if (ConfigboxUpdateHelper::tableExists('#__cbx_company')) {
	if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_company', 'employee_visibility') == false) {
		$db->setQuery("ALTER TABLE `#__cbx_company` ADD `employee_visibility` VARCHAR(16) NOT NULL DEFAULT 'inherit'");
		$db->query();

		$db->setQuery("UPDATE `#__cbx_company` SET `employee_visibility` = 'all' WHERE `company_type` = 'sales_partner'");
		$db->query();
	}
}

if (ConfigboxUpdateHelper::tableExists('#__cbx_invitation')) {
	if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_invitation', 'invited_by_party_id') == false) {
		$db->setQuery("ALTER TABLE `#__cbx_invitation` ADD `invited_by_party_id` INT UNSIGNED NULL DEFAULT NULL");
		$db->query();
	}
}
