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
 * Shape of one #__cbx_calculation_codes record, as returned by
 * Rovexo\CbxCore\Configurator\Models\CalcCodesModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/calculation-code.json.
 *
 * @property string  $code                        Code — The PHP expression evaluated to produce the result. Runs on the server for every price calculation, so keep it side-effect free. [text NOT NULL]
 * @property int     $id                          ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property ?int    $question_id_a               Placeholder A — Question whose value is available in the code as placeholder A. [int unsigned NULL; references question]
 * @property ?string $question_id_a_display_value derived; display value of the referenced record, NULL when unset
 * @property ?int    $question_id_b               Placeholder B — Question whose value is available in the code as placeholder B. [int unsigned NULL; references question]
 * @property ?string $question_id_b_display_value derived; display value of the referenced record, NULL when unset
 * @property ?int    $question_id_c               Placeholder C — Question whose value is available in the code as placeholder C. [int unsigned NULL; references question]
 * @property ?string $question_id_c_display_value derived; display value of the referenced record, NULL when unset
 * @property ?int    $question_id_d               Placeholder D — Question whose value is available in the code as placeholder D. [int unsigned NULL; references question]
 * @property ?string $question_id_d_display_value derived; display value of the referenced record, NULL when unset
 */
class ConfigboxRecordCalculationCode extends stdClass {}
