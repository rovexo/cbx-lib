<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     ConfigboxModelTaxClasses::getPropertyDefinitions()
 * Table:      #__configbox_tax_classes
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * ConfigboxModelTaxClasses, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__configbox_tax_classes record, as returned by
 * ConfigboxModelTaxClasses::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/tax-class.json.
 *
 * @property float  $default_tax_rate Default rate — The class's rate in percent, for addresses whose country, state, county and city have no rate of their own for it. The most specific place with a rate wins; rates are never added. [decimal(4,2) unsigned NOT NULL; form-required]
 * @property int    $id               ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property string $id_external      External id — Identifier used by an external tax or accounting system for this class. [varchar(255) NOT NULL]
 * @property string $title            Name — Identifies the tax class where products and methods select one. [varchar(255) NOT NULL; form-required]
 */
class ConfigboxRecordTaxClass extends stdClass {}
