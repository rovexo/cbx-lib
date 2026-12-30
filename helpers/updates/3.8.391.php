<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.391 - Data protection records (GDPR package).
 *
 * #__configbox_staff_audit: who in the back office looked at, changed, exported or anonymised a customer's data,
 * and when (ConfigboxStaffAudit, list "Staff activity"). One row per action; the subject is named by its id only,
 * so the log itself holds no customer data. Kept as long as the setting staff_audit_retention_days says (0 = for
 * good, the default).
 *
 * #__configbox_privacy_requests: the data protection requests that were carried out - an export or an erasure
 * (anonymisation) - with date, who did it, how it came in, and what was changed per area as counts. No personal
 * data of the customer: after an erasure this row is the proof that it happened.
 *
 * Guarded; can run again.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_staff_audit') == false) {

	$db->setQuery("
	CREATE TABLE `#__configbox_staff_audit` (
		`id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		`created_at` DATETIME NOT NULL,
		`staff_user_id` INT UNSIGNED NULL DEFAULT NULL,
		`staff_name` VARCHAR(190) NULL DEFAULT NULL,
		`action` VARCHAR(24) NOT NULL DEFAULT '',
		`subject_type` VARCHAR(24) NOT NULL DEFAULT '',
		`subject_id` INT UNSIGNED NULL DEFAULT NULL,
		`surface` VARCHAR(24) NULL DEFAULT NULL,
		`note` VARCHAR(500) NULL DEFAULT NULL,
		PRIMARY KEY (`id`),
		KEY `created_at` (`created_at`),
		KEY `subject` (`subject_type`, `subject_id`),
		KEY `staff_user_id` (`staff_user_id`),
		KEY `action` (`action`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();

}

if (ConfigboxUpdateHelper::tableExists('#__configbox_privacy_requests') == false) {

	$db->setQuery("
	CREATE TABLE `#__configbox_privacy_requests` (
		`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
		`kind` VARCHAR(16) NOT NULL DEFAULT '',
		`channel` VARCHAR(24) NOT NULL DEFAULT '',
		`cb_user_id` INT UNSIGNED NULL DEFAULT NULL,
		`party_id` INT UNSIGNED NULL DEFAULT NULL,
		`done_at` DATETIME NOT NULL,
		`done_by_user_id` INT UNSIGNED NULL DEFAULT NULL,
		`done_by_name` VARCHAR(190) NULL DEFAULT NULL,
		`reference` VARCHAR(190) NULL DEFAULT NULL,
		`summary` TEXT NULL,
		PRIMARY KEY (`id`),
		KEY `kind` (`kind`),
		KEY `cb_user_id` (`cb_user_id`),
		KEY `party_id` (`party_id`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();

}
