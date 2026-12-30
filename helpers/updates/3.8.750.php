<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.750 - Conversion tracking (docs/internal/specs/com_configbox_conversion_tracking_spec.md).
 *
 * 1. #__configbox_config_tracking: the settings, in a side table of their own (storeExternally, like
 *    #__configbox_config_privacy). A store that reported to Google Analytics before keeps its Measurement ID, its
 *    API secret and its choice for offline payments; for any other store tracking starts switched off.
 * 2. Tracking identifiers of products, product lists and customer groups. ID and name are filled from today's titles
 *    once ("oak-table-42"): from then on they stay as they are when a title changes, which is their whole point.
 * 3. #__configbox_tracking_events: the store's own record of the events, and the queue of the server sender.
 *
 * Guarded; can run again: identifiers somebody has filled in are never overwritten. (Numbered against every branch on
 * 2026-12-24: the highest was 3.8.710.)
 */

$db = KenedoPlatform::getDb();

// 1. Settings

if (ConfigboxUpdateHelper::tableExists('#__configbox_config_tracking') == false) {
	$db->setQuery("
	CREATE TABLE `#__configbox_config_tracking` (
		`config_id` INT UNSIGNED NOT NULL,
		`tracking_enabled` VARCHAR(1) NULL DEFAULT '0',
		`tracking_gtm_container_id` VARCHAR(32) NULL DEFAULT '',
		`tracking_gtm_load` VARCHAR(1) NULL DEFAULT '0',
		`tracking_data_layer` VARCHAR(40) NULL DEFAULT 'dataLayer',
		`tracking_consent_default` VARCHAR(1) NULL DEFAULT '0',
		`tracking_ga4_sender` VARCHAR(16) NULL DEFAULT 'browser',
		`tracking_destination` VARCHAR(32) NULL DEFAULT 'ga4',
		`tracking_measurement_id` VARCHAR(32) NULL DEFAULT '',
		`tracking_api_secret` VARCHAR(255) NULL DEFAULT '',
		`tracking_ga4_region` VARCHAR(8) NULL DEFAULT 'global',
		`tracking_server_url` VARCHAR(255) NULL DEFAULT '',
		`tracking_offline_purchase` VARCHAR(16) NULL DEFAULT 'paid',
		`tracking_log_enabled` VARCHAR(1) NULL DEFAULT '1',
		`tracking_log_days` INT UNSIGNED NULL DEFAULT 180,
		PRIMARY KEY (`config_id`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();
}

$configColumns = ConfigboxUpdateHelper::getColumnNames('#__configbox_config');
$hasOldSecret = ConfigboxUpdateHelper::tableExists('#__configbox_config_privacy') && ConfigboxUpdateHelper::tableFieldExists('#__configbox_config_privacy', 'ga_api_secret');

$db->setQuery("SELECT * FROM `#__configbox_config`");

foreach ((array) $db->loadObjectList() as $config) {

	$db->setPreparedQuery("SELECT COUNT(*) FROM `#__configbox_config_tracking` WHERE `config_id` = :id", array('id' => (int) $config->id));
	if ((int) $db->loadResult() > 0) {
		continue;
	}

	$reported = (isset($configColumns['use_ga_ecommerce']) && $config->use_ga_ecommerce == '1');
	$measurementId = isset($configColumns['ga_property_id']) ? trim((string) $config->ga_property_id) : '';
	// Universal Analytics is gone: its IDs lead nowhere
	if (stripos($measurementId, 'G-') !== 0) {
		$measurementId = '';
	}
	$offline = (isset($configColumns['ga_behavior_offline_psps']) && $config->ga_behavior_offline_psps == 'conversion_when_ordered') ? 'placed' : 'paid';

	$secret = '';
	if ($hasOldSecret) {
		$db->setPreparedQuery("SELECT `ga_api_secret` FROM `#__configbox_config_privacy` WHERE `config_id` = :id", array('id' => (int) $config->id));
		$secret = (string) $db->loadResult();
	}

	$db->setPreparedQuery("INSERT INTO `#__configbox_config_tracking` (`config_id`, `tracking_enabled`, `tracking_measurement_id`, `tracking_api_secret`, `tracking_offline_purchase`)
		VALUES (:id, :enabled, :measurement, :secret, :offline)", array(
			'id'          => (int) $config->id,
			'enabled'     => $reported ? '1' : '0',
			'measurement' => $measurementId,
			'secret'      => $secret,
			'offline'     => $offline,
		));
	$db->query();
}

// 2. Identifiers

$newColumns = array(
	'#__configbox_products' => array(
		'tracking_item_id'         => "VARCHAR(50) NULL DEFAULT NULL",
		'tracking_item_name'       => "VARCHAR(100) NULL DEFAULT NULL",
		'tracking_group_id'        => "VARCHAR(50) NULL DEFAULT NULL",
		'tracking_category'        => "VARCHAR(500) NULL DEFAULT NULL",
		'tracking_google_category' => "VARCHAR(16) NULL DEFAULT NULL",
		'tracking_linkedin_id'     => "VARCHAR(32) NULL DEFAULT NULL",
	),
	'#__configbox_lists' => array(
		'tracking_list_id'   => "VARCHAR(50) NULL DEFAULT NULL",
		'tracking_list_name' => "VARCHAR(100) NULL DEFAULT NULL",
		'tracking_category'  => "VARCHAR(500) NULL DEFAULT NULL",
	),
	'#__configbox_groups' => array(
		'tracking_name' => "VARCHAR(36) NULL DEFAULT NULL",
	),
);

foreach ($newColumns as $table => $columns) {
	if (ConfigboxUpdateHelper::tableExists($table) == false) {
		continue;
	}
	$existing = ConfigboxUpdateHelper::getColumnNames($table);
	$adds = array();
	foreach ($columns as $name => $definition) {
		if (isset($existing[$name]) == false) {
			$adds[] = "ADD `".$name."` ".$definition;
		}
	}
	if ($adds) {
		$db->setQuery("ALTER TABLE `".$table."` ".implode(', ', $adds));
		$db->query();
	}
}

// Titles live in #__configbox_strings (type 1 = product, 20 = product list). The store's own language first.
$languageTag = (string) KText::getLanguageTag();

$toFill = array(
	array('table' => '#__configbox_products', 'type' => 1, 'id' => 'tracking_item_id', 'name' => 'tracking_item_name', 'fallback' => 'product'),
	array('table' => '#__configbox_lists', 'type' => 20, 'id' => 'tracking_list_id', 'name' => 'tracking_list_name', 'fallback' => 'list'),
);

foreach ($toFill as $fill) {

	if (ConfigboxUpdateHelper::tableExists($fill['table']) == false) {
		continue;
	}

	$db->setPreparedQuery("SELECT `key`, `text` FROM `#__configbox_strings` WHERE `type` = :type AND `text` != '' ORDER BY (`language_tag` = :tag) ASC, `language_tag` DESC",
		array('type' => $fill['type'], 'tag' => $languageTag));

	// The last one wins: the store's language, else the first by tag
	$titles = array();
	foreach ((array) $db->loadObjectList() as $string) {
		$titles[(int) $string->key] = trim(strip_tags((string) $string->text));
	}

	$db->setQuery("SELECT `id`, `".$fill['id']."` AS tracking_id, `".$fill['name']."` AS tracking_name FROM `".$fill['table']."` WHERE `".$fill['id']."` IS NULL OR `".$fill['name']."` IS NULL");

	foreach ((array) $db->loadObjectList() as $row) {

		$title = isset($titles[(int) $row->id]) ? $titles[(int) $row->id] : '';
		$trackingId = ($row->tracking_id !== null) ? $row->tracking_id : ConfigboxTrackingIdentifiers::suggestId($title, (int) $row->id, $fill['fallback']);
		$trackingName = ($row->tracking_name !== null) ? $row->tracking_name : mb_substr(($title !== '') ? $title : $trackingId, 0, 100);

		$db->setPreparedQuery("UPDATE `".$fill['table']."` SET `".$fill['id']."` = :tid, `".$fill['name']."` = :tname WHERE `id` = :id",
			array('tid' => $trackingId, 'tname' => $trackingName, 'id' => (int) $row->id));
		$db->query();
	}
}

// 3. Events

if (ConfigboxUpdateHelper::tableExists('#__configbox_tracking_events') == false) {
	$db->setQuery("
	CREATE TABLE `#__configbox_tracking_events` (
		`id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
		`event_id` VARCHAR(64) NOT NULL,
		`event_name` VARCHAR(40) NOT NULL,
		`created_at` DATETIME NOT NULL,
		`origin` VARCHAR(8) NOT NULL DEFAULT 'browser',
		`page_url` VARCHAR(500) NULL DEFAULT NULL,
		`consent_statistics` TINYINT UNSIGNED NOT NULL DEFAULT 0,
		`consent_marketing` TINYINT UNSIGNED NOT NULL DEFAULT 0,
		`user_id` INT UNSIGNED NULL DEFAULT NULL,
		`client_id` VARCHAR(64) NULL DEFAULT NULL,
		`ga_session_id` VARCHAR(32) NULL DEFAULT NULL,
		`customer_group_id` INT UNSIGNED NULL DEFAULT NULL,
		`customer_group` VARCHAR(36) NULL DEFAULT NULL,
		`buyer_role` VARCHAR(16) NULL DEFAULT NULL,
		`buyer_type` VARCHAR(16) NULL DEFAULT NULL,
		`sales_channel` VARCHAR(16) NULL DEFAULT NULL,
		`product_id` INT UNSIGNED NULL DEFAULT NULL,
		`list_id` INT UNSIGNED NULL DEFAULT NULL,
		`document_type` VARCHAR(16) NULL DEFAULT NULL,
		`document_id` INT UNSIGNED NULL DEFAULT NULL,
		`transaction_id` VARCHAR(64) NULL DEFAULT NULL,
		`value` DECIMAL(20,4) NULL DEFAULT NULL,
		`currency` CHAR(3) NULL DEFAULT NULL,
		`event_data` LONGTEXT NULL,
		`send_status` VARCHAR(16) NOT NULL DEFAULT 'none',
		`send_attempts` TINYINT UNSIGNED NOT NULL DEFAULT 0,
		`send_message` VARCHAR(255) NULL DEFAULT NULL,
		`sent_at` DATETIME NULL DEFAULT NULL,
		PRIMARY KEY (`id`),
		UNIQUE KEY `event_id` (`event_id`),
		KEY `created_at` (`created_at`),
		KEY `name_created` (`event_name`, `created_at`),
		KEY `send_queue` (`send_status`, `created_at`),
		KEY `user_id` (`user_id`),
		KEY `product_id` (`product_id`),
		KEY `document` (`document_type`, `document_id`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();
}

// 4. The visitor behind an order or a quote: a payment provider's call has none, but the purchase belongs to somebody.
// Also what waits for that visitor's next page (pending_push).

if (ConfigboxUpdateHelper::tableExists('#__configbox_tracking_visitors') == false) {
	$db->setQuery("
	CREATE TABLE `#__configbox_tracking_visitors` (
		`document_type` VARCHAR(16) NOT NULL,
		`document_id` INT UNSIGNED NOT NULL,
		`created_at` DATETIME NOT NULL,
		`visitor_key` VARCHAR(64) NULL DEFAULT NULL,
		`context` TEXT NULL,
		`pending_push` LONGTEXT NULL,
		PRIMARY KEY (`document_type`, `document_id`),
		KEY `visitor_key` (`visitor_key`),
		KEY `created_at` (`created_at`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();
}

// 5. The store's own sign-in at Google for the automatic set-up (ConfigboxGoogleSetup). One row; secrets are encrypted.

if (ConfigboxUpdateHelper::tableExists('#__configbox_tracking_google') == false) {
	$db->setQuery("
	CREATE TABLE `#__configbox_tracking_google` (
		`id` INT UNSIGNED NOT NULL,
		`client_id` VARCHAR(255) NULL DEFAULT NULL,
		`client_secret` TEXT NULL,
		`refresh_token` TEXT NULL,
		`access_token` TEXT NULL,
		`access_expires` BIGINT NULL DEFAULT NULL,
		`connected_at` DATETIME NULL DEFAULT NULL,
		`oauth_state` CHAR(64) NULL DEFAULT NULL,
		`oauth_expires` BIGINT NULL DEFAULT NULL,
		`oauth_verifier` TEXT NULL,
		`return_url` TEXT NULL,
		`property` VARCHAR(64) NULL DEFAULT NULL,
		`property_name` VARCHAR(255) NULL DEFAULT NULL,
		`container` VARCHAR(190) NULL DEFAULT NULL,
		`container_name` VARCHAR(255) NULL DEFAULT NULL,
		`workspace` VARCHAR(190) NULL DEFAULT NULL,
		`trigger_ids` TEXT NULL,
		`entries_complete` TINYINT UNSIGNED NOT NULL DEFAULT 0,
		PRIMARY KEY (`id`)
	) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();
}

if (class_exists('CbSettings')) {
	CbSettings::reload();
}
