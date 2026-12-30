<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Pricing\Models\EuVatRatesModel::getPropertyDefinitions()
 * Table:      #__cbx_eu_vat_rate
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Pricing\Models\EuVatRatesModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__cbx_eu_vat_rate record, as returned by
 * Rovexo\CbxCore\Pricing\Models\EuVatRatesModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/eu-vat-rate.json.
 *
 * @property string  $category     Rate category — Which of the country's rates: `standard`, `reduced`, `reduced_low` (the lower of two reduced rates), `super_reduced`, `zero` or `parking`. Tax classes name one (their EU rate category). [varchar(50) NOT NULL; form-required; logical: enum]
 * @property string  $country_code Country — The member state, as its ISO 3166 code (GR for Greece). [varchar(50) NOT NULL; form-required; logical: enum]
 * @property int     $id           ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property string  $is_seed      Supplied with ConfigBox — Whether updates keep the row up to date (true) or the store changed it (false). Writing a row makes it the store's. [varchar(1) NOT NULL; logical: boolean]
 * @property ?string $note         Note — What the rate applies to (basic foods, a region of its own ...). [varchar(255) NULL]
 * @property float   $rate         Rate — The rate in percent. [decimal(20,4) NOT NULL; form-required]
 * @property ?string $source       Source — Where the rate comes from, with the day it was read. [varchar(255) NOT NULL]
 * @property ?string $valid_from   Valid from — The day (Y-m-d) the rate takes effect; the latest row on or before a day is the rate of that day. [date NULL; form-required]
 */
class ConfigboxRecordEuVatRate extends stdClass {}
