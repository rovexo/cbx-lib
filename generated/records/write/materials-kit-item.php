<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Catalog\Models\BomKitItemsModel::getPropertyDefinitions()
 * Table:      #__cbx_bom_kit_items
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Catalog\Models\BomKitItemsModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_bom_kit_items record - the storage-data object
 * Rovexo\CbxCore\Catalog\Models\BomKitItemsModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordMaterialsKitItem.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property int|string      $id       Identifies the record on an update; empty or absent on a create.
 * @property int|string|null $kit_id   Kit — The kit this part belongs to.
 * @property int|string      $ordering Ordering — Sort position within the kit.
 * @property int|string|null $part_id  Part — The part, by its catalogue id.
 * @property float|string    $quantity Quantity per kit — How many of the part one kit holds, in the part's unit. Must be positive.
 */
class ConfigboxWriteMaterialsKitItem extends stdClass {}
