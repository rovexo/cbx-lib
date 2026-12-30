<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Sales\Models\DealStagesModel::getPropertyDefinitions()
 * Table:      #__cbx_deal_stage
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Sales\Models\DealStagesModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_deal_stage record - the storage-data object
 * Rovexo\CbxCore\Sales\Models\DealStagesModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordDealStage.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property int|string  $id          Identifies the record on an update; empty or absent on a create.
 * @property int|string  $ordering    Position — Where the stage stands in the pipeline - stages are shown from the lowest number to the highest.
 * @property int|string  $probability Default win probability — Percent, 0 to 100 - what a deal's probability becomes when it moves to this stage.
 * @property bool|string $published   Active — Whether sales partners can move deals to this stage. Deals already in a stage that is switched off stay there.
 * @property string      $stage_key   Key — The stage's stable identifier (lowercase letters, digits, underscores) - what an integration maps to its own pipeline, e.g. to a Salesforce StageName. Keep it once deals use the stage.
 * @property string|null $title_de_DE de-DE text of `title`; NULL when the request did not carry it
 * @property string|null $title_en_GB en-GB text of `title`; NULL when the request did not carry it
 */
class ConfigboxWriteDealStage extends stdClass {}
