<?php
require __DIR__.'/guard/older_cbx.php';
/**
 * Company change requests, and who of a buying company may set up AI agents.
 *
 * 1. #__cbx_company_change_request: a sales partner asks the store to change its company details
 *    (ConfigboxCommerce2CompanyChange). The proposed values wait here - the company record stays as
 *    it is until somebody in the back office saves them onto it, or declines. One open request per
 *    company; a new one replaces it.
 * 2. `change_requested` on #__cbx_company: 1 while the company has an open request - what the
 *    companies list marks and filters by. Kept in step by ConfigboxCommerce2CompanyChange only.
 * 3. `agents_allowed` on #__cbx_party_relationship: whether the company lets this member set up AI
 *    agents (1, the default) or not (0). Read by ConfigboxAgentAccess::mayUseAgents() after the
 *    store's and the account's own setting.
 *
 * Idempotent: guarded by tableExists / tableFieldExists / keyExists / getFkConstraintName.
 */

defined('CB_VALID_ENTRY') or die();

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbx_company_change_request') == false) {
	$db->setQuery("
		CREATE TABLE `#__cbx_company_change_request` (
			`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
			`company_id` INT UNSIGNED NOT NULL,
			`requested_by_party_id` INT UNSIGNED NULL DEFAULT NULL,
			`via_agent` TINYINT(1) NOT NULL DEFAULT 0,
			`status` VARCHAR(16) NOT NULL DEFAULT 'pending',
			`proposed_values` MEDIUMTEXT NULL,
			`previous_values` MEDIUMTEXT NULL,
			`applied_values` MEDIUMTEXT NULL,
			`message` TEXT NULL,
			`decision_note` TEXT NULL,
			`requested_at` DATETIME NULL DEFAULT NULL,
			`decided_at` DATETIME NULL DEFAULT NULL,
			`decided_by_user_id` INT UNSIGNED NULL DEFAULT NULL,
			`created_at` DATETIME NULL DEFAULT NULL,
			`updated_at` DATETIME NULL DEFAULT NULL,
			PRIMARY KEY (`id`),
			KEY `company_status` (`company_id`, `status`),
			KEY `status` (`status`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
	");
	$db->query();
}

if (ConfigboxUpdateHelper::getFkConstraintName('#__cbx_company_change_request', 'company_id') == '') {
	$db->setQuery("ALTER TABLE `#__cbx_company_change_request` ADD CONSTRAINT `fk_company_change_request_company` FOREIGN KEY (`company_id`) REFERENCES `#__cbx_company` (`id`) ON DELETE CASCADE");
	$db->query();
}

if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_company', 'change_requested') == false) {
	$db->setQuery("ALTER TABLE `#__cbx_company` ADD `change_requested` TINYINT(1) NOT NULL DEFAULT 0");
	$db->query();
}

if (ConfigboxUpdateHelper::keyExists('#__cbx_company', 'change_requested') == false) {
	$db->setQuery("ALTER TABLE `#__cbx_company` ADD KEY `change_requested` (`change_requested`)");
	$db->query();
}

if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_party_relationship', 'agents_allowed') == false) {
	$db->setQuery("ALTER TABLE `#__cbx_party_relationship` ADD `agents_allowed` TINYINT(1) NOT NULL DEFAULT 1");
	$db->query();
}
