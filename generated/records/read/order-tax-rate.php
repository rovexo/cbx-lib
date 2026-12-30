<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Sales\Models\OrderTaxRateModel::getPropertyDefinitions()
 * Table:      #__cbx_order_tax_rate
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Sales\Models\OrderTaxRateModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__cbx_order_tax_rate record, as returned by
 * Rovexo\CbxCore\Sales\Models\OrderTaxRateModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/order-tax-rate.json.
 *
 * @property int     $id                     ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property string  $jurisdiction           Jurisdiction — Taxing authority the rate belongs to, e.g. a country or state. [varchar(255) NOT NULL]
 * @property ?int    $line_id                Line — The line this rate applies to. Empty when it applies to the document as a whole. [int unsigned NULL; references order-line]
 * @property ?string $line_id_display_value  derived; display value of the referenced record, NULL when unset
 * @property ?int    $order_id               Order — The order (a `sales-order` id) this tax rate belongs to - one row per rate the order charges, frozen when it was placed. [int unsigned NULL; form-required; references sales-order]
 * @property ?string $order_id_display_value derived; display value of the referenced record, NULL when unset
 * @property float   $rate                   Rate — The rate in percent, e.g. 20.0000 for 20 %. [decimal(7,4) NOT NULL]
 * @property float   $tax_amount             Tax amount — Amount charged at this rate. Stored as a decimal, in the document's currency. [decimal(20,4) NOT NULL]
 * @property string  $tax_name               Tax name — Name of the tax as it appears on the document, e.g. `VAT`. [varchar(255) NOT NULL]
 * @property float   $taxable_amount         Taxable amount — Amount the rate was applied to. Stored as a decimal, in the document's currency. [decimal(20,4) NOT NULL]
 */
class ConfigboxRecordOrderTaxRate extends stdClass {}
