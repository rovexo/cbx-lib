<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Configurator\Models\CalcCodesModel::getPropertyDefinitions()
 * Table:      #__cbx_calculation_codes
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Configurator\Models\CalcCodesModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_calculation_codes record - the storage-data object
 * Rovexo\CbxCore\Configurator\Models\CalcCodesModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordCalculationCode.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property string          $code          Code — The PHP expression evaluated to produce the result. Runs on the server for every price calculation, so keep it side-effect free.
 * @property int|string      $id            Identifies the record on an update; empty or absent on a create.
 * @property int|string|null $question_id_a Placeholder A — Question whose value is available in the code as placeholder A.
 * @property int|string|null $question_id_b Placeholder B — Question whose value is available in the code as placeholder B.
 * @property int|string|null $question_id_c Placeholder C — Question whose value is available in the code as placeholder C.
 * @property int|string|null $question_id_d Placeholder D — Question whose value is available in the code as placeholder D.
 */
class ConfigboxWriteCalculationCode extends stdClass {}
