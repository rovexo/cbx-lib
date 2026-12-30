<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * Companies: where a company sits is chosen from the store's countries, states and counties, and a
 * company's own commission and overage share are switched on explicitly.
 *
 *    `cbx_company.country_id` / `state_id` / `county_id` - references into the store's own lists,
 *    like a customer's address. `country_code` stays: it is what the application form, the map and the
 *    matching of accounts to companies read, and the model keeps it in step with `country_id`.
 *
 *    `cbx_company.override_commission` / `override_overage` - whether the company has a percentage of
 *    its own. Off, the store's percentage applies and the company's column is not read.
 *
 * Existing data: the country reference is filled from the code; a company that has a percentage of
 * its own gets the switch for it turned on, so nothing a company earns changes.
 */

$db = KenedoPlatform::getDb();

if (ConfigboxUpdateHelper::tableExists('#__cbx_company') == false) {
	return;
}

$columns = array(
	'country_id'          => "ADD `country_id` INT UNSIGNED NULL DEFAULT NULL AFTER `country_code`",
	'state_id'            => "ADD `state_id` INT UNSIGNED NULL DEFAULT NULL AFTER `country_id`",
	'county_id'           => "ADD `county_id` INT UNSIGNED NULL DEFAULT NULL AFTER `state_id`",
	'override_commission' => "ADD `override_commission` TINYINT(1) NOT NULL DEFAULT 0 AFTER `customer_disclosure`",
	'override_overage'    => "ADD `override_overage` TINYINT(1) NOT NULL DEFAULT 0 AFTER `commission_percent`",
);

$existing = ConfigboxUpdateHelper::getColumnNames('#__cbx_company');
$adds = array();

foreach ($columns as $name => $add) {
	if (!isset($existing[$name])) {
		$adds[$name] = $add;
	}
}

if ($adds) {
	$db->setQuery("ALTER TABLE `#__cbx_company` ".implode(', ', $adds));
	$db->query();
}

// Only when the column is new: later, "no country chosen" is a state the store may have set.
if (isset($adds['country_id'])) {
	$db->setQuery("UPDATE `#__cbx_company` AS c
		JOIN `#__configbox_countries` AS co ON co.`country_2_code` = c.`country_code`
		SET c.`country_id` = co.`id`
		WHERE c.`country_id` IS NULL AND c.`country_code` IS NOT NULL AND c.`country_code` != ''");
	$db->query();
}

if (isset($adds['override_commission'])) {
	$db->setQuery("UPDATE `#__cbx_company` SET `override_commission` = 1 WHERE `commission_percent` IS NOT NULL");
	$db->query();
}

if (isset($adds['override_overage'])) {
	$db->setQuery("UPDATE `#__cbx_company` SET `override_overage` = 1 WHERE `overage_percent` IS NOT NULL");
	$db->query();
}

// A country, state or county the store removes takes the reference with it, not the company.
$references = array(
	'country_id' => '#__configbox_countries',
	'state_id'   => '#__configbox_states',
	'county_id'  => '#__configbox_counties',
);

foreach ($references as $column => $table) {

	if (ConfigboxUpdateHelper::tableExists($table) == false || ConfigboxUpdateHelper::getFkConstraintName('#__cbx_company', $column) != '') {
		continue;
	}

	$db->setQuery("ALTER TABLE `#__cbx_company` ADD FOREIGN KEY (`".$column."`) REFERENCES `".$table."` (`id`) ON DELETE SET NULL ON UPDATE CASCADE");
	$db->query();
}
