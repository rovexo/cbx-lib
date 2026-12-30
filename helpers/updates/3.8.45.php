<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * Sales partners: the approval moves from the company to the employee.
 *
 *    `cbx_sales_partner_employee` - one row per person who asked for, or has, a sales partner account.
 *    The person asks (and says which company they work for - informative only, kept as they typed
 *    it); the store approves the PERSON and says which of its sales partner companies they belong to.
 *
 *    `cbx_sales_partner` rows are companies the store keeps itself. They are no longer applied for
 *    and no longer approved: a company is active (`approved`, as before) or `suspended`.
 *
 *    `cbx_sales_partner.partner_code` - the store's own code for the company.
 *
 * Existing data: applications that were still waiting or had been declined become account requests
 * of their people and the company record made for them goes (nothing could hang off it). People of
 * the companies that stay get an approved employee row.
 *
 * @see docs/internal/specs/com_configbox_agentic_procurement_spec.md
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbx_sales_partner') == false) {
	return;
}

if (ConfigboxUpdateHelper::tableFieldExists('#__cbx_sales_partner', 'partner_code') == false) {
	$db->setQuery("ALTER TABLE `#__cbx_sales_partner` ADD `partner_code` VARCHAR(64) NULL DEFAULT NULL AFTER `party_id`, ADD UNIQUE KEY `uniq_sales_partner_code` (`partner_code`)");
	$db->query();
}

if (ConfigboxUpdateHelper::tableExists('#__cbx_sales_partner_employee') == false) {

	$db->setQuery("
	CREATE TABLE `#__cbx_sales_partner_employee` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`party_id` INT UNSIGNED NOT NULL,
		`sales_partner_id` INT UNSIGNED NULL DEFAULT NULL,
		`status` VARCHAR(16) NOT NULL DEFAULT 'pending',
		`company_name` VARCHAR(255) NULL DEFAULT NULL,
		`company_info` TEXT NULL,
		`decision_note` TEXT NULL,
		`requested_at` DATETIME NULL DEFAULT NULL,
		`decided_at` DATETIME NULL DEFAULT NULL,
		`decided_by_user_id` INT UNSIGNED NULL DEFAULT NULL,
		`welcome_sent_at` DATETIME NULL DEFAULT NULL,
		`created_at` DATETIME NULL DEFAULT NULL,
		`updated_at` DATETIME NULL DEFAULT NULL,
		PRIMARY KEY (`id`),
		UNIQUE KEY `uniq_sales_partner_employee_party` (`party_id`),
		KEY `idx_sales_partner_employee_partner` (`sales_partner_id`),
		KEY `idx_sales_partner_employee_status` (`status`),
		CONSTRAINT `fk_sales_partner_employee_party` FOREIGN KEY (`party_id`) REFERENCES `#__cbx_party` (`id`) ON DELETE CASCADE,
		CONSTRAINT `fk_sales_partner_employee_partner` FOREIGN KEY (`sales_partner_id`) REFERENCES `#__cbx_sales_partner` (`id`) ON DELETE CASCADE
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci
	");
	$db->query();
}

// What a request keeps of the company, as the person typed it.
$infoColumns = array();
$existing = ConfigboxUpdateHelper::getColumnNames('#__cbx_sales_partner');

foreach (array('company_email', 'company_phone', 'website', 'tax_id', 'registration_number', 'address_line1', 'address_line2', 'postal_code', 'city', 'country_code', 'contact_first_name', 'contact_last_name', 'contact_role', 'sales_region', 'application_note') as $column) {
	if (isset($existing[$column])) {
		$infoColumns[] = $column;
	}
}

$db->setQuery("SELECT * FROM `#__cbx_sales_partner` ORDER BY `id`");
$partners = (array) $db->loadObjectList();

foreach ($partners as $partner) {

	$companyId = (int) $partner->party_id;
	$isCompany = in_array($partner->status, array('approved', 'suspended'), true);

	$db->setQuery("SELECT `from_party_id` FROM `#__cbx_party_relationship` WHERE `relation` = 'works_at' AND `to_party_id` = ".$companyId." ORDER BY `id`");
	$memberIds = array_map('intval', (array) $db->loadResultList());

	$info = array();
	foreach ($infoColumns as $column) {
		if ($partner->$column !== null && trim((string) $partner->$column) !== '') {
			$info[$column] = (string) $partner->$column;
		}
	}

	foreach ($memberIds as $memberId) {

		$db->setPreparedQuery("INSERT IGNORE INTO `#__cbx_sales_partner_employee`
				(`party_id`, `sales_partner_id`, `status`, `company_name`, `company_info`, `decision_note`, `requested_at`, `decided_at`, `decided_by_user_id`, `created_at`, `updated_at`)
			VALUES (:party, :partner, :status, :name, :info, :note, :requested, :decided, :decidedBy, UTC_TIMESTAMP(), UTC_TIMESTAMP())", array(
			'party'     => $memberId,
			'partner'   => $isCompany ? (int) $partner->id : null,
			'status'    => $isCompany ? 'approved' : (($partner->status === 'rejected') ? 'rejected' : 'pending'),
			'name'      => (string) $partner->company_name,
			'info'      => ($isCompany || !$info) ? null : json_encode($info, JSON_UNESCAPED_UNICODE),
			'note'      => $isCompany ? null : $partner->decision_note,
			'requested' => $partner->applied_at,
			'decided'   => $partner->decided_at,
			'decidedBy' => $partner->decided_by_user_id,
		));
		$db->query();
	}

	if ($isCompany) {
		continue;
	}

	// An application, not a company: its people are no longer tied to it, and it goes.
	$db->setQuery("DELETE FROM `#__cbx_party_relationship` WHERE `relation` = 'works_at' AND `to_party_id` = ".$companyId);
	$db->query();

	$db->setQuery("SELECT
		(SELECT COUNT(*) FROM `#__cbx_quote` WHERE `author_party_id` = ".$companyId." OR `customer_party_id` = ".$companyId." OR `sales_partner_id` = ".(int) $partner->id.")
		+ (SELECT COUNT(*) FROM `#__cbx_order` WHERE `author_party_id` = ".$companyId." OR `customer_party_id` = ".$companyId." OR `sales_partner_id` = ".(int) $partner->id.")
		+ (SELECT COUNT(*) FROM `#__cbx_party` WHERE `owner_agent_party_id` = ".$companyId.")");

	if ((int) $db->loadResult() === 0) {
		$db->setQuery("DELETE FROM `#__cbx_sales_partner` WHERE `id` = ".(int) $partner->id);
		$db->query();
		$db->setQuery("DELETE FROM `#__cbx_party` WHERE `id` = ".$companyId);
		$db->query();
	}
	else {
		// Something hangs off it after all: it stays as a company the store paused.
		$db->setQuery("UPDATE `#__cbx_sales_partner` SET `status` = 'suspended' WHERE `id` = ".(int) $partner->id);
		$db->query();
	}
}
