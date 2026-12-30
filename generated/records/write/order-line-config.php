<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Sales\Models\OrderLineConfigModel::getPropertyDefinitions()
 * Table:      #__cbx_order_line_config
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Sales\Models\OrderLineConfigModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_order_line_config record - the storage-data object
 * Rovexo\CbxCore\Sales\Models\OrderLineConfigModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordOrderLineConfig.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property int|string      $answer_id         Answer — The answer chosen, for answer-based questions. Empty for free input.
 * @property string          $created_at        Created — When this record was first written. Set once, on insert, and maintained automatically - never send it.
 * @property int|string      $id                Identifies the record on an update; empty or absent on a create.
 * @property int|string|null $line_id           Line — The document line this selection belongs to.
 * @property int|string      $ordering          Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand.
 * @property string          $output_value      Displayed value — The selection as it read to the customer at the time, frozen for reprinting the document.
 * @property float|string    $price_net         Price contribution — What this selection added to the line, before tax. Stored as a decimal, in the document's currency.
 * @property int|string      $question_id       Question — The question that was answered. A frozen reference: renaming or deleting the question does not alter this record.
 * @property bool|string     $show_in_overviews Shown in summaries — Whether this selection appeared in customer-facing summaries, frozen from the question's setting at the time.
 * @property string          $updated_at        Last changed — When this record was last written. Maintained automatically - never send it.
 * @property string          $value             Stored value — The raw selection as the engine recorded it - an answer id, or the literal input.
 * @property float|string    $weight            Weight contribution — What this selection added to the line's weight.
 */
class ConfigboxWriteOrderLineConfig extends stdClass {}
