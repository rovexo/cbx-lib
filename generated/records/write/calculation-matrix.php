<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Configurator\Models\CalcMatricesModel::getPropertyDefinitions()
 * Table:      #__cbx_calculation_matrices
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Configurator\Models\CalcMatricesModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_calculation_matrices record - the storage-data object
 * Rovexo\CbxCore\Configurator\Models\CalcMatricesModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordCalculationMatrix.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property int|string|null $calcmodel_id_multi Calculated multiplier — Calculation producing the multiplier, used instead of the fixed `multiplicator` when set.
 * @property int|string|null $column_calc_id     Column calculation — Calculation supplying the column key instead of a question.
 * @property int|string|null $column_question_id Column question — Question supplying the column key, on a two-dimensional matrix. Leave empty for a one-dimensional lookup.
 * @property string          $column_type        Column axis type — What the columns are keyed by: the answers of a question, or a numeric interval read from one.
 * @property int|string      $id                 Identifies the record on an update; empty or absent on a create.
 * @property string          $lookup_value       Interval matching — How a value falling between two rows is resolved - to the row above or below. Only applies to interval axes.
 * @property float|string    $multiplicator      Multiplier — Fixed factor applied to the value looked up in the matrix.
 * @property int|string|null $multiquestionid    Quantity question — Question whose value multiplies the looked-up result, for matrices priced per unit.
 * @property int|string      $round              Rounding step — Rounds the customer's input up to the nearest step before the lookup. 1 rounds to whole units.
 * @property int|string|null $row_calc_id        Row calculation — Calculation supplying the row key instead of a question, when the axis is derived rather than chosen.
 * @property int|string|null $row_question_id    Row question — Question supplying the row key. With answers, the row matches an answer id; without, the row is an interval matched against the customer's input.
 * @property string          $row_type           Row axis type — What the rows are keyed by: the answers of a question, or a numeric interval read from one.
 */
class ConfigboxWriteCalculationMatrix extends stdClass {}
