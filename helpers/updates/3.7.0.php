<?php
require __DIR__.'/guard/older_cbx.php';
defined('CB_VALID_ENTRY') or die();

/**
 * 3.7.0 — Customer field rename.
 *
 * The customer record's columns get consistent snake_case names: the glued-together billing*
 * columns become billing_*, the UN-prefixed delivery/shipping columns become shipping_*,
 * references get the _id suffix (country -> shipping_country_id), zipcode becomes postal_code,
 * address1/2 become address_line_1/2, vatin becomes vat_number and samedelivery becomes
 * shipping_same_as_billing. Applied identically to the live customer table and the frozen
 * per-order snapshot (precedent: the 3.5.2 element->question rename also renamed frozen order
 * history). The long-dead gender/billinggender columns (replaced by salutation_id in 2.6.0)
 * are dropped. The #__configbox_user_field_definitions rows are data, keyed by field_name, and
 * are rewritten in lockstep. Stored notification texts get their {placeholder} tokens rewritten.
 *
 * See docs/migration-to-cb4/customer-field-rename.md for the full before -> after reference.
 */

$db = KenedoPlatform::getDb();

/**
 * Rename a column only if the old name still exists and the new one does not yet.
 * $definition is the full column definition MySQL needs for CHANGE (type + null + default).
 */
$renameColumn = function($table, $old, $new, $definition) use ($db) {
	if (ConfigboxUpdateHelper::tableExists($table) == false) {
		return;
	}
	$hasOld = ConfigboxUpdateHelper::tableFieldExists($table, $old);
	$hasNew = ConfigboxUpdateHelper::tableFieldExists($table, $new);
	if ($hasOld && !$hasNew) {
		$db->setQuery("ALTER TABLE `".$table."` CHANGE `".$old."` `".$new."` ".$definition);
		$db->query();
	}
};

// Rename an index if the old-named index exists and the new one doesn't.
$renameIndex = function($table, $old, $new) use ($db) {
	if (ConfigboxUpdateHelper::tableExists($table) == false) {
		return;
	}
	$hasOld = ConfigboxUpdateHelper::keyExists($table, $old);
	$hasNew = ConfigboxUpdateHelper::keyExists($table, $new);
	if ($hasOld && !$hasNew) {
		$db->setQuery("ALTER TABLE `".$table."` RENAME INDEX `".$old."` TO `".$new."`");
		$db->query();
	}
};

// Drop a column if it still exists.
$dropColumn = function($table, $column) use ($db) {
	if (ConfigboxUpdateHelper::tableExists($table) == false) {
		return;
	}
	if (ConfigboxUpdateHelper::tableFieldExists($table, $column)) {
		$db->setQuery("ALTER TABLE `".$table."` DROP COLUMN `".$column."`");
		$db->query();
	}
};

// ---------------------------------------------------------------------------------------------------
// A) Column renames. old name => new name. Definitions differ per table (the frozen order snapshot
//    kept varchar(15) zip codes, int samedelivery and text custom fields), so each table carries its
//    own definition map. NB: 3.6.5 normalized most #__configbox_users text columns to varchar(255).
// ---------------------------------------------------------------------------------------------------

$renames = array(
	// billing address
	'billingcompanyname'   => 'billing_company_name',
	'billingsalutation_id' => 'billing_salutation_id',
	'billingfirstname'     => 'billing_first_name',
	'billinglastname'      => 'billing_last_name',
	'billingaddress1'      => 'billing_address_line_1',
	'billingaddress2'      => 'billing_address_line_2',
	'billingzipcode'       => 'billing_postal_code',
	'billingcity'          => 'billing_city',
	'billingcountry'       => 'billing_country_id',
	'billingstate'         => 'billing_state_id',
	'billingcounty_id'     => 'billing_county_id',
	'billingcity_id'       => 'billing_city_id',
	'billingemail'         => 'billing_email',
	'billingphone'         => 'billing_phone',
	// shipping address (was the UN-prefixed twin set, labelled "Delivery" in the UI)
	'companyname'          => 'shipping_company_name',
	'salutation_id'        => 'shipping_salutation_id',
	'firstname'            => 'shipping_first_name',
	'lastname'             => 'shipping_last_name',
	'address1'             => 'shipping_address_line_1',
	'address2'             => 'shipping_address_line_2',
	'zipcode'              => 'shipping_postal_code',
	'city'                 => 'shipping_city',
	'country'              => 'shipping_country_id',
	'state'                => 'shipping_state_id',
	'county_id'            => 'shipping_county_id',
	'city_id'              => 'shipping_city_id',
	'email'                => 'shipping_email',
	'phone'                => 'shipping_phone',
	// other
	'vatin'                => 'vat_number',
	'samedelivery'         => 'shipping_same_as_billing',
);

// #__configbox_users definitions (post-3.6.5 state)
$userDefs = array(
	'billingcompanyname'   => "VARCHAR(255) NOT NULL",
	'billingsalutation_id' => "INT UNSIGNED NULL",
	'billingfirstname'     => "VARCHAR(255) NOT NULL",
	'billinglastname'      => "VARCHAR(255) NOT NULL",
	'billingaddress1'      => "VARCHAR(255) NOT NULL",
	'billingaddress2'      => "VARCHAR(255) NOT NULL",
	'billingzipcode'       => "VARCHAR(255) NOT NULL",
	'billingcity'          => "VARCHAR(255) NOT NULL",
	'billingcountry'       => "INT UNSIGNED NULL",
	'billingstate'         => "INT UNSIGNED NULL",
	'billingcounty_id'     => "INT UNSIGNED NULL",
	'billingcity_id'       => "INT UNSIGNED NULL",
	'billingemail'         => "VARCHAR(255) NOT NULL",
	'billingphone'         => "VARCHAR(255) NOT NULL",
	'companyname'          => "VARCHAR(255) NOT NULL",
	'salutation_id'        => "INT UNSIGNED NULL",
	'firstname'            => "VARCHAR(255) NOT NULL",
	'lastname'             => "VARCHAR(255) NOT NULL",
	'address1'             => "VARCHAR(255) NOT NULL",
	'address2'             => "VARCHAR(255) NOT NULL",
	'zipcode'              => "VARCHAR(255) NOT NULL",
	'city'                 => "VARCHAR(255) NOT NULL",
	'country'              => "INT UNSIGNED NULL",
	'state'                => "INT UNSIGNED NULL",
	'county_id'            => "INT UNSIGNED NULL",
	'city_id'              => "INT UNSIGNED NULL",
	'email'                => "VARCHAR(255) NOT NULL",
	'phone'                => "VARCHAR(255) NOT NULL",
	'vatin'                => "VARCHAR(255) NOT NULL",
	'samedelivery'         => "VARCHAR(1) NOT NULL DEFAULT '1'",
);

// #__cbcheckout_order_users deltas (everything else matches $userDefs)
$orderDefs = array_merge($userDefs, array(
	'billingzipcode' => "VARCHAR(15) NOT NULL",
	'zipcode'        => "VARCHAR(15) NOT NULL",
	'vatin'          => "VARCHAR(200) NOT NULL DEFAULT ''",
	'samedelivery'   => "INT NULL DEFAULT 1",
));

foreach ($renames as $old => $new) {
	$renameColumn('#__configbox_users', $old, $new, $userDefs[$old]);
	$renameColumn('#__cbcheckout_order_users', $old, $new, $orderDefs[$old]);
}

// ---------------------------------------------------------------------------------------------------
// B) Drop the dead gender columns (both tables). The customer model lost them to salutation_id in
//    2.6.0; since then nothing could write anything but their column default.
// ---------------------------------------------------------------------------------------------------

$dropColumn('#__configbox_users', 'gender');
$dropColumn('#__configbox_users', 'billinggender');
$dropColumn('#__cbcheckout_order_users', 'gender');
$dropColumn('#__cbcheckout_order_users', 'billinggender');

// ---------------------------------------------------------------------------------------------------
// C) Indexes named after renamed columns follow the rename (a CHANGE keeps the index but not its name).
// ---------------------------------------------------------------------------------------------------

$indexRenames = array(
	'country'              => 'shipping_country_id',
	'state'                => 'shipping_state_id',
	'county_id'            => 'shipping_county_id',
	'city_id'              => 'shipping_city_id',
	'salutation_id'        => 'shipping_salutation_id',
	'billingcountry'       => 'billing_country_id',
	'billingstate'         => 'billing_state_id',
	'billingcounty_id'     => 'billing_county_id',
	'billingcity_id'       => 'billing_city_id',
	'billingsalutation_id' => 'billing_salutation_id',
);

foreach ($indexRenames as $old => $new) {
	$renameIndex('#__configbox_users', $old, $new);
	$renameIndex('#__cbcheckout_order_users', $old, $new);
}

// ---------------------------------------------------------------------------------------------------
// D) The field-configuration rows in #__configbox_user_field_definitions hold the old names as DATA
//    (column field_name). Row ids are not stable (the admin save reassigns them), so key on the name.
//    newsletter and language_tag keep their names. The synthesized city_id/billingcity_id defs are
//    created at runtime from the billingcity/city rows and are not table rows.
// ---------------------------------------------------------------------------------------------------

if (ConfigboxUpdateHelper::tableExists('#__configbox_user_field_definitions')) {
	foreach ($renames as $old => $new) {
		$db->setQuery("
		UPDATE `#__configbox_user_field_definitions`
		SET `field_name` = '".$db->getEscaped($new)."'
		WHERE `field_name` = '".$db->getEscaped($old)."'");
		$db->query();
	}
}

// ---------------------------------------------------------------------------------------------------
// E) Rewrite {placeholder} tokens in stored translatable texts (#__configbox_strings holds the
//    notification subjects/bodies, where operators use customer placeholders). Placeholder names are
//    the record keys, so the column renames above change the vocabulary; the augmented (computed)
//    keys like billingcountryname rename alongside in the code. Tokens are brace-delimited, so the
//    replacement set is prefix-free and order does not matter.
// ---------------------------------------------------------------------------------------------------

$placeholderRenames = array_merge($renames, array(
	// computed keys added by ConfigboxUserHelper::augmentUserRecord()
	'countryname'            => 'shipping_country_name',
	'country_2_code'         => 'shipping_country_2_code',
	'country_3_code'         => 'shipping_country_3_code',
	'statename'              => 'shipping_state_name',
	'statecode'              => 'shipping_state_code',
	'statefips'              => 'shipping_state_fips',
	'county'                 => 'shipping_county',
	'salutation'             => 'shipping_salutation',
	'billingcountryname'     => 'billing_country_name',
	'billingcountry_2_code'  => 'billing_country_2_code',
	'billingcountry_3_code'  => 'billing_country_3_code',
	'billingstatename'       => 'billing_state_name',
	'billingstatecode'       => 'billing_state_code',
	'billingstatefips'       => 'billing_state_fips',
	'billingcounty'          => 'billing_county',
	'billingsalutation'      => 'billing_salutation',
));

// The legacy alias tokens {country}, {billingcountry}, {state} and {billingstate} resolved to the
// NAME of the place (not the id), so they map to the *_name tokens, overriding the column mapping.
$placeholderRenames['country'] = 'shipping_country_name';
$placeholderRenames['billingcountry'] = 'billing_country_name';
$placeholderRenames['state'] = 'shipping_state_name';
$placeholderRenames['billingstate'] = 'billing_state_name';

if (ConfigboxUpdateHelper::tableExists('#__configbox_strings')) {
	foreach ($placeholderRenames as $old => $new) {
		$db->setQuery("
		UPDATE `#__configbox_strings`
		SET `text` = REPLACE(`text`, '{".$db->getEscaped($old)."}', '{".$db->getEscaped($new)."}')
		WHERE `text` LIKE '%{".$db->getEscaped($old)."}%'");
		$db->query();
	}
}
