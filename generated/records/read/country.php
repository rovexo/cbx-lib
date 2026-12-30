<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Store\Models\CountriesModel::getPropertyDefinitions()
 * Table:      #__cbx_countries
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Store\Models\CountriesModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__cbx_countries record, as returned by
 * Rovexo\CbxCore\Store\Models\CountriesModel::getRecord() and ::getRecords().
 *
 * getRecord() and getRecords() HYDRATE into this class (KenedoModel::hydrateRecord()); it
 * extends stdClass so dynamic properties stay allowed and consumers keep their loose ways.
 * It holds shape only - no methods, no logic, ever (see the type-generation docs).
 * Numeric columns arrive as real ints and floats - KenedoModel::castRecordValues() converts
 * them on read. Everything else is a string; the column type each field maps to is noted.
 *
 * THIS IS THE IN-PROCESS SHAPE, NOT THE API RESPONSE. The API projects a record before
 * answering (ConfigboxApiRecord::project): translatables become a language map and lose the
 * flat <field>_<languageTag> keys below, and writeOnly fields are dropped. What a client
 * receives is generated/schemas/read/country.json.
 *
 * @property string  $country_2_code              ISO alpha-2 — ISO 3166-1 alpha-2 code, e.g. `DE`. What addresses store. [varchar(2) NOT NULL; form-required]
 * @property string  $country_3_code              ISO alpha-3 — ISO 3166-1 alpha-3 code, e.g. `DEU`. [varchar(255) NOT NULL; form-required]
 * @property string  $country_name                Name — The country's name as shown to customers. [varchar(64) NOT NULL; form-required]
 * @property string  $custom_1                    Custom field 1 — Free-text slot for integrations. Not interpreted by ConfigBox. [text NOT NULL]
 * @property string  $custom_2                    Custom field 2 — Free-text slot for integrations. Not interpreted by ConfigBox. [text NOT NULL]
 * @property string  $custom_3                    Custom field 3 — Free-text slot for integrations. Not interpreted by ConfigBox. [text NOT NULL]
 * @property string  $custom_4                    Custom field 4 — Free-text slot for integrations. Not interpreted by ConfigBox. [text NOT NULL]
 * @property ?string $custom_translatable_1       Custom translatable field 1 — Free-text slot carrying one value per active language. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB]
 * @property string  $custom_translatable_1_de_DE derived; de-DE text of `custom_translatable_1`
 * @property string  $custom_translatable_1_en_GB derived; en-GB text of `custom_translatable_1`
 * @property ?string $custom_translatable_2       Custom translatable field 2 — Free-text slot carrying one value per active language. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB]
 * @property string  $custom_translatable_2_de_DE derived; de-DE text of `custom_translatable_2`
 * @property string  $custom_translatable_2_en_GB derived; en-GB text of `custom_translatable_2`
 * @property int     $id                          ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property string  $in_eu_vat_area              In EU VAT area — Whether the country is inside the EU VAT area. Drives reverse-charge determination, which is why it does not simply follow EU membership - some territories differ. [varchar(1) NOT NULL; logical: boolean]
 * @property int     $ordering                    Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int NOT NULL]
 * @property string  $published                   Active — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront. [varchar(1) NOT NULL; logical: boolean]
 * @property ?string $tax2_compound_tcr_1         derived; selected by the `tax_class_rates` property, uncast, NULL when its join finds nothing
 * @property ?string $tax2_name_tcr_1             derived; selected by the `tax_class_rates` property, uncast, NULL when its join finds nothing
 * @property ?string $tax2_rate_tcr_1             derived; selected by the `tax_class_rates` property, uncast, NULL when its join finds nothing
 * @property ?string $tax_code_tcr_1              derived; selected by the `tax_class_rates` property, uncast, NULL when its join finds nothing
 * @property ?string $tax_name_tcr_1              derived; selected by the `tax_class_rates` property, uncast, NULL when its join finds nothing
 * @property ?string $tax_rate_tcr_1              derived; selected by the `tax_class_rates` property, uncast, NULL when its join finds nothing
 * @property ?string $timezone                    Time zone — IANA time zone name for customers whose address is in this country (unless their state has one, or they chose their own). Empty: the country's only zone, if it has exactly one. [varchar(64) NULL; logical: enum]
 * @property string  $vat_free                    VAT free — Whether sales to this country are exempt from VAT. [varchar(1) NOT NULL; logical: boolean]
 * @property int[]   $zones                       Zones — The zones this country belongs to, as `zone` ids. [derived array of assigned ids, from the xref table; references zone]
 */
class ConfigboxRecordCountry extends stdClass {}
