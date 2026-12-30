<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.8.406 - the One-Stop Shop: where documents are taxed, the EUR 10,000 threshold, euro exchange rates
 * (ConfigboxOss, ConfigboxTaxReport, ConfigboxEcbRates).
 *
 *  - #__cbx_quote, #__cbx_order, #__cbcheckout_order_records: taxation_country (whose rate was charged),
 *    delivery_country, oss_scheme (1: taxed at another member state's rate - declared in the OSS return), eur_rate
 *    (EUR per unit of the document's currency on its day, for the threshold); orders also tax_reversed_at (when an
 *    order the returns counted was cancelled or refunded - the correction goes into that quarter's return).
 *    Backfilled for the documents there are: delivery country from the address, taxation country by the rule they
 *    were taxed with (all of them by the delivery country's rate as entered - the mode "not set up").
 *  - #__cbx_exchange_rate: the ECB's reference rates and the ones a store entered.
 *  - #__configbox_config: oss_mode ('off' - nothing changes until the store chooses), oss_keep_gross (0).
 *
 * Guarded; can run again.
 */

$db = KenedoPlatform::getDb();

$addColumns = function ($table, array $columns) use ($db) {
	if (ConfigboxUpdateHelper::tableExists($table) == false) {
		return;
	}
	foreach ($columns as $name => $definition) {
		if (ConfigboxUpdateHelper::tableFieldExists($table, $name) == false) {
			$db->setQuery("ALTER TABLE `".$table."` ADD `".$name."` ".$definition);
			$db->query();
		}
	}
};

$text = "CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci";

foreach (array('#__cbx_quote', '#__cbx_order', '#__cbcheckout_order_records') as $table) {
	$columns = array(
		'taxation_country' => "CHAR(2) ".$text." NULL DEFAULT NULL",
		'delivery_country' => "CHAR(2) ".$text." NULL DEFAULT NULL",
		'oss_scheme'       => "TINYINT UNSIGNED NOT NULL DEFAULT '0'",
		'eur_rate'         => "DECIMAL(20,10) NULL DEFAULT NULL",
	);
	if ($table !== '#__cbx_quote') {
		$columns['tax_reversed_at'] = "DATETIME NULL DEFAULT NULL";
	}
	$addColumns($table, $columns);
	if (ConfigboxUpdateHelper::tableExists($table) && ConfigboxUpdateHelper::keyExists($table, 'idx_oss_scheme') == false) {
		$db->setQuery("ALTER TABLE `".$table."` ADD KEY `idx_oss_scheme` (`oss_scheme`, `taxation_country`)");
		$db->query();
	}
}

if (ConfigboxUpdateHelper::tableExists('#__cbx_exchange_rate') == false) {
	$db->setQuery("
		CREATE TABLE `#__cbx_exchange_rate` (
			`id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
			`currency` CHAR(3) NOT NULL,
			`rate_date` DATE NOT NULL,
			`rate` DECIMAL(20,10) UNSIGNED NOT NULL,
			`source` VARCHAR(16) NOT NULL DEFAULT 'ecb',
			`created_at` DATETIME NULL DEFAULT NULL,
			PRIMARY KEY (`id`),
			UNIQUE KEY `uniq_currency_date` (`currency`, `rate_date`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	$db->query();
}

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_config', 'oss_mode') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_config` ADD `oss_mode` VARCHAR(16) ".$text." NOT NULL DEFAULT 'off'");
	$db->query();
}

if (ConfigboxUpdateHelper::tableFieldExists('#__configbox_config', 'oss_keep_gross') == false) {
	$db->setQuery("ALTER TABLE `#__configbox_config` ADD `oss_keep_gross` TINYINT UNSIGNED NOT NULL DEFAULT '0'");
	$db->query();
}

// Backfill the delivery and taxation country of the Commerce documents there are (from their address snapshots)
foreach (array('#__cbx_quote', '#__cbx_order') as $table) {
	if (ConfigboxUpdateHelper::tableExists($table) == false) {
		continue;
	}
	$db->setQuery("SELECT `id`, `tax_treatment`, `shipping_address_snapshot`, `billing_address_snapshot` FROM `".$table."` WHERE `delivery_country` IS NULL AND (`shipping_address_snapshot` IS NOT NULL OR `billing_address_snapshot` IS NOT NULL)");
	foreach ((array) $db->loadObjectList() as $doc) {
		$code = '';
		foreach (array('shipping_address_snapshot', 'billing_address_snapshot') as $column) {
			$snapshot = $doc->{$column} ? json_decode($doc->{$column}, true) : null;
			if (is_array($snapshot) && !empty($snapshot['country_code'])) {
				$code = strtoupper((string) $snapshot['country_code']);
				if ($code === 'GB' && isset($snapshot['postal_code']) && preg_match('/^\s*BT\d/i', (string) $snapshot['postal_code'])) {
					$code = 'XI';
				}
				break;
			}
		}
		if ($code === '' || strlen($code) !== 2) {
			continue;
		}
		$taxed = in_array((string) $doc->tax_treatment, array('domestic', 'standard'), true) ? $code : null;
		$db->setPreparedQuery("UPDATE `".$table."` SET `delivery_country` = :code, `taxation_country` = :taxed WHERE `id` = :id",
			array('code' => $code, 'taxed' => $taxed, 'id' => (int) $doc->id));
		$db->query();
	}
}
