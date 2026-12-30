<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Store\Models\StatesModel::getPropertyDefinitions()
 * Table:      #__cbx_states
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Store\Models\StatesModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__cbx_states record, as returned by
 * Rovexo\CbxCore\Store\Models\StatesModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/state.json.
 *
 * @property ?int    $country_id               Country — The country this subdivision belongs to. [int unsigned NULL; form-required; references country]
 * @property ?string $country_id_display_value derived; display value of the referenced record, NULL when unset
 * @property ?string $country_name             derived; selected by the `country_id` property, uncast, NULL when its join finds nothing
 * @property ?string $custom_1                 Custom field 1 — Free-text slot for integrations. Not interpreted by ConfigBox. [varchar(255) NULL]
 * @property ?string $custom_2                 Custom field 2 — Free-text slot for integrations. Not interpreted by ConfigBox. [varchar(255) NULL]
 * @property ?string $custom_3                 Custom field 3 — Free-text slot for integrations. Not interpreted by ConfigBox. [varchar(255) NULL]
 * @property ?string $custom_4                 Custom field 4 — Free-text slot for integrations. Not interpreted by ConfigBox. [varchar(255) NULL]
 * @property string  $fips_number              FIPS code — Two-digit FIPS code of a US state or Canadian province: a visitor's state is preselected with it when visitor geolocation is on. Empty for all other countries. [varchar(5) NOT NULL]
 * @property int     $id                       ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property string  $iso_code                 ISO code — ISO 3166-2 subdivision code, e.g. `US-CA`. [varchar(50) NOT NULL]
 * @property string  $name                     Name — The state or province name as shown to customers. [varchar(255) NOT NULL; form-required]
 * @property int     $ordering                 Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int NOT NULL]
 * @property string  $published                Active — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront. [varchar(1) NOT NULL; logical: boolean]
 * @property ?string $tax2_compound_tcr_1      derived; selected by the `tax_class_rates` property, uncast, NULL when its join finds nothing
 * @property ?string $tax2_name_tcr_1          derived; selected by the `tax_class_rates` property, uncast, NULL when its join finds nothing
 * @property ?string $tax2_rate_tcr_1          derived; selected by the `tax_class_rates` property, uncast, NULL when its join finds nothing
 * @property ?string $tax_code_tcr_1           derived; selected by the `tax_class_rates` property, uncast, NULL when its join finds nothing
 * @property ?string $tax_name_tcr_1           derived; selected by the `tax_class_rates` property, uncast, NULL when its join finds nothing
 * @property ?string $tax_rate_tcr_1           derived; selected by the `tax_class_rates` property, uncast, NULL when its join finds nothing
 * @property ?string $timezone                 Time zone — IANA time zone name for customers whose address is in this state, unless they chose their own. Empty: the country's zone. Filled in for the states of countries with several zones (US, CA, AU, BR, MX, RU) when installed. [varchar(64) NULL; logical: enum]
 */
class ConfigboxRecordState extends stdClass {}
