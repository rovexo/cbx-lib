<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Catalog\Models\PartsModel::getPropertyDefinitions()
 * Table:      #__cbx_bom_parts
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Catalog\Models\PartsModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_bom_parts record - the storage-data object
 * Rovexo\CbxCore\Catalog\Models\PartsModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordPart.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property string          $created_at       Created at — When the part was first recorded.
 * @property string          $description      Description — Longer text about the part, for the people reading a materials list.
 * @property string          $external_id      External id — The source system's own key for this part. Set by the import; empty for hand-made parts.
 * @property int|string      $id               Identifies the record on an update; empty or absent on a create.
 * @property float|string    $last_sync_run_id Last import run — The id of the import run that last delivered this part (see part-sync-run). Set by the import, empty for a hand-made part. A complete full run marks every part it did not deliver obsolete, using this id.
 * @property string          $last_synced_at   Last synced at — When an import last confirmed this part. Empty for hand-made parts.
 * @property float|string    $pack_size        Pack size — Units per pack, for rows that round up to whole packs. Empty when the part is not packed.
 * @property string          $part_number      Part number — The ERP's article number. Unique across the catalogue, and what product packages and imports match a part by. A string - leading zeros are kept.
 * @property string          $revision         Revision — The part's revision or version as the ERP tracks it, if it does. Frozen onto order lines.
 * @property int|string|null $source_id        Part source — The import this part came from, or empty for a part made by hand.
 * @property string          $status           Status — `active`, `provisional` (created by hand, adopted by the next import that delivers the same part number) or `obsolete` (no longer in its source; kept because rows may point at it).
 * @property string          $title            Title — The part's description as the ERP has it. A plain string, not translatable.
 * @property string          $unit             Unit of measure — The unit quantities of this part are counted in, as the ERP names it: pc, m, m2, kg, l. Free text.
 * @property float|string    $unit_cost        Cost per unit — Purchase cost of one unit in the base currency, for the cost roll-up. Optional; many shops leave it empty.
 * @property string          $updated_at       Updated at — When the part was last changed, by hand or by an import.
 * @property float|string    $weight           Weight per unit — Weight of one unit in the store's weight unit, for the weight roll-up of a materials list. Empty when unknown.
 */
class ConfigboxWritePart extends stdClass {}
