<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.390 - Data protection settings (GDPR package).
 *
 * 1. #__configbox_config_privacy: the settings of the new "Data protection" group of the Settings screen, in a side
 *    table of their own (storeExternally, like #__configbox_config_ai): waiting for cookie consent, the privacy policy
 *    address, trusted proxies, log file rotation, the staff activity log and how long orders are kept.
 *
 *    "Wait for cookie consent" (consent_required) is ON for a new install and OFF for an existing one: a store that
 *    is running today has its own cookie banner set up (or none), and statistics, maps and the like going quiet
 *    overnight because nobody told the banner to grant CBX's categories would look like a fault. A store counts as
 *    existing once its first setup is done (system variable post_install_done) - on a fresh install the update
 *    scripts run before that.
 *
 * 2. #__configbox_config_ai.ai_ask_consent: the advisor asks the visitor to agree before the first message. Off.
 *
 * 3. #__cbcheckout_order_records.tracking_consent: whether the customer had agreed to statistics when the checkout
 *    handed over the analytics client id. The server-side purchase message goes to Google only with it.
 *
 * 4. #__configbox_config.ga_api_secret (in the side table): the GA4 Measurement Protocol API secret.
 *
 * Guarded; can run again.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__configbox_config_privacy') == false) {

	$db->setQuery("
	CREATE TABLE `#__configbox_config_privacy` (
		`config_id` INT UNSIGNED NOT NULL,
		`consent_required` VARCHAR(1) NULL DEFAULT '1',
		`privacy_policy_url` VARCHAR(1024) NULL DEFAULT '',
		`trusted_proxies` TEXT NULL,
		`log_retention_days` INT UNSIGNED NULL DEFAULT 90,
		`log_max_size_mb` INT UNSIGNED NULL DEFAULT 20,
		`staff_audit_enabled` VARCHAR(1) NULL DEFAULT '1',
		`staff_audit_retention_days` INT UNSIGNED NULL DEFAULT 0,
		`order_retention_years` INT UNSIGNED NULL DEFAULT 10,
		`ga_api_secret` VARCHAR(255) NULL DEFAULT '',
		PRIMARY KEY (`config_id`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();

}

// A running store keeps statistics and maps as they are; a new one waits for consent.
$isExistingStore = (ConfigboxSystemVars::getVar('post_install_done') == '1');

// One row per config row, so the LEFT JOIN always finds its counterpart.
$db->setQuery("SELECT `id` FROM `#__configbox_config`");
$configIds = $db->loadResultList();

foreach ((array) $configIds as $configId) {

	$db->setQuery("SELECT COUNT(*) FROM `#__configbox_config_privacy` WHERE `config_id` = ".(int) $configId);

	if ((int) $db->loadResult() === 0) {
		$db->setQuery("INSERT INTO `#__configbox_config_privacy` (`config_id`, `consent_required`) VALUES (".(int) $configId.", '".($isExistingStore ? '0' : '1')."')");
		$db->query();
	}

}

if (ConfigboxUpdateHelper::tableExists('#__configbox_config_ai') && ConfigboxUpdateHelper::tableFieldExists('#__configbox_config_ai', 'ai_ask_consent') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_config_ai` ADD `ai_ask_consent` VARCHAR(1) NULL DEFAULT '0'");
	$db->query();
}

if (ConfigboxUpdateHelper::tableExists('#__cbcheckout_order_records') && ConfigboxUpdateHelper::tableFieldExists('#__cbcheckout_order_records', 'tracking_consent') == false) {
	$db->setQuery("ALTER TABLE `#__cbcheckout_order_records` ADD `tracking_consent` TINYINT UNSIGNED NULL DEFAULT NULL");
	$db->query();
}

// The settings record joins the new table from now on.
if (class_exists('CbSettings')) {
	CbSettings::reload();
}
