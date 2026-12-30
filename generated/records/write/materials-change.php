<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Catalog\Models\BomChangesModel::getPropertyDefinitions()
 * Table:      #__cbx_bom_changes
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Catalog\Models\BomChangesModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_bom_changes record - the storage-data object
 * Rovexo\CbxCore\Catalog\Models\BomChangesModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordMaterialsChange.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property string          $action      Action — `create`, `update` or `delete`.
 * @property string          $changed_at  Changed at — When the change was saved.
 * @property int|string      $id          Identifies the record on an update; empty or absent on a create.
 * @property int|string|null $product_id  Product — The product whose materials list changed.
 * @property int|string      $record_id   Record id — The changed record's id. Still recorded after the record is gone.
 * @property string          $record_type Record type — `row`, `group`, `reference` or `product` (a change to the list's status or the product's configuration code).
 * @property int|string      $revision    Revision — The product's materials-list revision after this change.
 * @property string          $summary     Summary — One line saying what changed, in the admin's words.
 * @property int|string      $user_id     User id — The platform user who saved the change, or empty for a change made by the system.
 */
class ConfigboxWriteMaterialsChange extends stdClass {}
