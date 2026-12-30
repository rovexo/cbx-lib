<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Sales\Models\OrderLineModel::getPropertyDefinitions()
 * Table:      #__cbx_order_line
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Sales\Models\OrderLineModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__cbx_order_line record, as returned by
 * Rovexo\CbxCore\Sales\Models\OrderLineModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/order-line.json.
 *
 * @property ?string $created_at             Created — When this record was first written. Set once, on insert, and maintained automatically - never send it. [datetime NULL]
 * @property int     $id                     ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property ?float  $import_adjustment_net  Import adjustment — Correction applied when the line arrived through an import, reconciling it with the source system's total. Stored as a decimal, in the document's currency. [decimal(20,4) NULL]
 * @property float   $line_total_net         Line total — Unit price times quantity, before tax. Stored as a decimal, in the document's currency. [decimal(20,4) NOT NULL]
 * @property ?int    $order_id               Order — The order this line belongs to. [int unsigned NULL; form-required; references sales-order]
 * @property ?string $order_id_display_value derived; display value of the referenced record, NULL when unset
 * @property int     $ordering               Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int unsigned NOT NULL]
 * @property ?int    $origin_line_item_id    Originating quote line — The quote line this line was cloned from when the quote was converted. [int unsigned NULL]
 * @property ?int    $overridden_by_party_id Overridden by party — Internal reference, set programmatically rather than through a form. [int unsigned NULL]
 * @property ?string $override_reason        Override reason — Why the manual price was applied. Free text, for audit. [varchar(255) NULL]
 * @property ?float  $price_override_net     Manual price — Unit price set by hand, replacing the configured one. Empty means the configured price stands. [decimal(20,4) NULL]
 * @property ?int    $product_id             Product — The product this line sells. A reference for reporting only - the line carries its own frozen price and configuration, so changing the product does not alter it. [int unsigned NULL]
 * @property int     $quantity               Quantity — Units ordered on this line. [int unsigned NOT NULL]
 * @property float   $tax_amount             Tax amount — Tax charged on this line. Stored as a decimal, in the document's currency. [decimal(20,4) NOT NULL]
 * @property string  $tax_behavior           Tax behaviour — Whether the stored prices are net of tax or inclusive of it. [varchar(50) NOT NULL; logical: enum]
 * @property ?string $tax_category           Tax category — Category deciding which rate applies, as used by the tax engine. [varchar(255) NULL]
 * @property float   $tax_rate               Tax rate — Rate applied to this line, as a percentage. [decimal(7,4) NOT NULL]
 * @property string  $tax_status             Tax status — Whether the line is taxable, exempt or zero-rated. [varchar(50) NOT NULL; logical: enum]
 * @property ?string $taxability_reason      Taxability reason — Why the line was taxed as it was - the exemption or rule the tax engine applied. [varchar(255) NULL]
 * @property float   $taxable_amount         Taxable amount — Portion of the line the tax rate was applied to. Stored as a decimal, in the document's currency. [decimal(20,4) NOT NULL]
 * @property float   $unit_price_net         Unit price — Price of one unit before tax. Stored as a decimal, in the document's currency. [decimal(20,4) NOT NULL]
 * @property ?string $updated_at             Last changed — When this record was last written. Maintained automatically - never send it. [datetime NULL]
 */
class ConfigboxRecordOrderLine extends stdClass {}
