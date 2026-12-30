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
 * WRITE shape of one #__cbx_order_tax_rate record - the storage-data object
 * Rovexo\CbxCore\Sales\Models\OrderTaxRateModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordOrderTaxRate.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property int|string      $id             Identifies the record on an update; empty or absent on a create.
 * @property string          $jurisdiction   Jurisdiction — Taxing authority the rate belongs to, e.g. a country or state.
 * @property int|string|null $line_id        Line — The line this rate applies to. Empty when it applies to the document as a whole.
 * @property int|string|null $order_id       Order — The order (a `sales-order` id) this tax rate belongs to - one row per rate the order charges, frozen when it was placed.
 * @property float|string    $rate           Rate — The rate in percent, e.g. 20.0000 for 20 %.
 * @property float|string    $tax_amount     Tax amount — Amount charged at this rate. Stored as a decimal, in the document's currency.
 * @property string          $tax_name       Tax name — Name of the tax as it appears on the document, e.g. `VAT`.
 * @property float|string    $taxable_amount Taxable amount — Amount the rate was applied to. Stored as a decimal, in the document's currency.
 */
class ConfigboxWriteOrderTaxRate extends stdClass {}
