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
 * Shape of one #__cbx_calculation_matrices record, as returned by
 * Rovexo\CbxCore\Configurator\Models\CalcMatricesModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/calculation-matrix.json.
 *
 * @property ?int    $calcmodel_id_multi               Calculated multiplier — Calculation producing the multiplier, used instead of the fixed `multiplicator` when set. [int unsigned NULL; references calculation]
 * @property ?string $calcmodel_id_multi_display_value derived; display value of the referenced record, NULL when unset
 * @property ?int    $column_calc_id                   Column calculation — Calculation supplying the column key instead of a question. [int unsigned NULL; references calculation]
 * @property ?string $column_calc_id_display_value     derived; display value of the referenced record, NULL when unset
 * @property ?int    $column_question_id               Column question — Question supplying the column key, on a two-dimensional matrix. Leave empty for a one-dimensional lookup. [int unsigned NULL; references question]
 * @property ?string $column_question_id_display_value derived; display value of the referenced record, NULL when unset
 * @property string  $column_type                      Column axis type — What the columns are keyed by: the answers of a question, or a numeric interval read from one. [varchar(255) NOT NULL]
 * @property int     $id                               ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property ?string $lookup_value                     Interval matching — How a value falling between two rows is resolved - to the row above or below. Only applies to interval axes. [varchar(50) NULL; logical: enum]
 * @property float   $multiplicator                    Multiplier — Fixed factor applied to the value looked up in the matrix. [decimal(20,5) NOT NULL]
 * @property ?int    $multiquestionid                  Quantity question — Question whose value multiplies the looked-up result, for matrices priced per unit. [int unsigned NULL; references question]
 * @property ?string $multiquestionid_display_value    derived; display value of the referenced record, NULL when unset
 * @property ?int    $round                            Rounding step — Rounds the customer's input up to the nearest step before the lookup. 1 rounds to whole units. [int unsigned NULL]
 * @property ?int    $row_calc_id                      Row calculation — Calculation supplying the row key instead of a question, when the axis is derived rather than chosen. [int unsigned NULL; references calculation]
 * @property ?string $row_calc_id_display_value        derived; display value of the referenced record, NULL when unset
 * @property ?int    $row_question_id                  Row question — Question supplying the row key. With answers, the row matches an answer id; without, the row is an interval matched against the customer's input. [int unsigned NULL; references question]
 * @property ?string $row_question_id_display_value    derived; display value of the referenced record, NULL when unset
 * @property string  $row_type                         Row axis type — What the rows are keyed by: the answers of a question, or a numeric interval read from one. [varchar(255) NOT NULL]
 */
class ConfigboxRecordCalculationMatrix extends stdClass {}
