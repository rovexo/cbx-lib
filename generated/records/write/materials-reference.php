<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Catalog\Models\BomReferenceConfigsModel::getPropertyDefinitions()
 * Table:      #__cbx_bom_reference_configs
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Catalog\Models\BomReferenceConfigsModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_bom_reference_configs record - the storage-data object
 * Rovexo\CbxCore\Catalog\Models\BomReferenceConfigsModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordMaterialsReference.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property int|string      $id          Identifies the record on an update; empty or absent on a create.
 * @property string          $last_result Last result — Read-only. `pass`, `differs`, `error`, `stale`, or empty before the first run.
 * @property string          $last_run_at Last run at — Read-only. When the reference last ran.
 * @property int|string      $ordering    Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand.
 * @property int|string|null $product_id  Product — The product whose materials list this reference checks.
 * @property string          $title       Title — What this configuration stands for, in the admin's words.
 *
 * Not part of this object - these property types assemble no value of their own:
 *   - expected (json)
 *   - last_diff (json)
 *   - selections (json)
 */
class ConfigboxWriteMaterialsReference extends stdClass {}
