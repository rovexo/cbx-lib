<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Catalog\Models\BomItemAttributesModel::getPropertyDefinitions()
 * Table:      #__cbx_bom_item_attributes
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Catalog\Models\BomItemAttributesModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_bom_item_attributes record - the storage-data object
 * Rovexo\CbxCore\Catalog\Models\BomItemAttributesModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordMaterialsRowAttribute.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property int|string|null $bom_item_id    Materials row — The row this attribute belongs to.
 * @property int|string|null $calculation_id Calculation — The calculation evaluated, for source `calculation`.
 * @property int|string      $id             Identifies the record on an update; empty or absent on a create.
 * @property string          $name           Name — The attribute key as production or the ERP sees it.
 * @property int|string      $ordering       Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand.
 * @property int|string|null $question_id    Question — The question read, for sources `answer_code` and `entry`.
 * @property string          $source         Source — `text`, `answer_code`, `entry` or `calculation`.
 * @property string          $value          Fixed value — The value, for source `text`.
 */
class ConfigboxWriteMaterialsRowAttribute extends stdClass {}
