<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Pricing\Models\TaxClassesModel::getPropertyDefinitions()
 * Table:      #__cbx_tax_classes
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Pricing\Models\TaxClassesModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__cbx_tax_classes record, as returned by
 * Rovexo\CbxCore\Pricing\Models\TaxClassesModel::getRecord() and ::getRecords().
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
 * @property float   $default_tax_rate Default rate — The class's rate in percent, for addresses whose country, state, county and city have no rate of their own for it. The most specific place with a rate wins; rates are never added. [decimal(4,2) unsigned NOT NULL; form-required]
 * @property ?string $eu_rate_category EU VAT rate category — Which rate of an EU member state the class charges where no rate of its own is set for the country: `standard`, `reduced`, `reduced_low`, `super_reduced`, `zero`, `parking`; empty: the table is not used. [varchar(50) NULL; logical: enum]
 * @property int     $id               ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property string  $id_external      External id — Identifier used by an external tax or accounting system for this class. [varchar(255) NOT NULL]
 * @property string  $tax2_compound    Second tax: compounded — Whether the second tax is charged on the net plus the first tax instead of on the net. [varchar(1) NOT NULL; logical: boolean; applies when tax2_enabled in [1]]
 * @property int     $tax2_enabled     Second tax: on — Whether the class has a second tax (a name or a rate of the second tax is set). Writing false clears tax2_name, tax2_rate and tax2_compound. [derived, not a column of this table; logical: boolean]
 * @property ?string $tax2_name        Second tax: name — Name of a second tax the default rate carries (PST, QST, RST ...), shown on a line of its own. [varchar(255) NOT NULL; applies when tax2_enabled in [1]]
 * @property ?float  $tax2_rate        Second tax: rate — Rate of the second tax in percent; null for none. The rate charged is the default rate plus this (compounded: plus this on the net and the first tax). [decimal(20,4) NULL; applies when tax2_enabled in [1]]
 * @property ?string $tax_name         Name of the tax — How documents call the tax of the default rate (GST, HST, VAT ...). Empty: the store's usual name. [varchar(255) NOT NULL]
 * @property string  $title            Name — Identifies the tax class where products and methods select one. [varchar(255) NOT NULL; form-required]
 */
class ConfigboxRecordTaxClass extends stdClass {}
