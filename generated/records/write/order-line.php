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
 * WRITE shape of one #__cbx_order_line record - the storage-data object
 * Rovexo\CbxCore\Sales\Models\OrderLineModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordOrderLine.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property string          $created_at             Created — When this record was first written. Set once, on insert, and maintained automatically - never send it.
 * @property int|string      $id                     Identifies the record on an update; empty or absent on a create.
 * @property float|string    $import_adjustment_net  Import adjustment — Correction applied when the line arrived through an import, reconciling it with the source system's total. Stored as a decimal, in the document's currency.
 * @property float|string    $line_total_net         Line total — Unit price times quantity, before tax. Stored as a decimal, in the document's currency.
 * @property int|string|null $order_id               Order — The order this line belongs to.
 * @property int|string      $ordering               Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand.
 * @property int|string      $origin_line_item_id    Originating quote line — The quote line this line was cloned from when the quote was converted.
 * @property int|string      $overridden_by_party_id Overridden by party — Internal reference, set programmatically rather than through a form.
 * @property string          $override_reason        Override reason — Why the manual price was applied. Free text, for audit.
 * @property float|string    $price_override_net     Manual price — Unit price set by hand, replacing the configured one. Empty means the configured price stands.
 * @property int|string      $product_id             Product — The product this line sells. A reference for reporting only - the line carries its own frozen price and configuration, so changing the product does not alter it.
 * @property int|string      $quantity               Quantity — Units ordered on this line.
 * @property float|string    $tax_amount             Tax amount — Tax charged on this line. Stored as a decimal, in the document's currency.
 * @property string          $tax_behavior           Tax behaviour — Whether the stored prices are net of tax or inclusive of it.
 * @property string          $tax_category           Tax category — Category deciding which rate applies, as used by the tax engine.
 * @property float|string    $tax_rate               Tax rate — Rate applied to this line, as a percentage.
 * @property string          $tax_status             Tax status — Whether the line is taxable, exempt or zero-rated.
 * @property string          $taxability_reason      Taxability reason — Why the line was taxed as it was - the exemption or rule the tax engine applied.
 * @property float|string    $taxable_amount         Taxable amount — Portion of the line the tax rate was applied to. Stored as a decimal, in the document's currency.
 * @property float|string    $unit_price_net         Unit price — Price of one unit before tax. Stored as a decimal, in the document's currency.
 * @property string          $updated_at             Last changed — When this record was last written. Maintained automatically - never send it.
 */
class ConfigboxWriteOrderLine extends stdClass {}
