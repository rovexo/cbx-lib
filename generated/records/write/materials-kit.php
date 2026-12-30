<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Catalog\Models\BomKitsModel::getPropertyDefinitions()
 * Table:      #__cbx_bom_kits
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Catalog\Models\BomKitsModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_bom_kits record - the storage-data object
 * Rovexo\CbxCore\Catalog\Models\BomKitsModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordMaterialsKit.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property int|string $id       Identifies the record on an update; empty or absent on a create.
 * @property string     $name     Name — What the bundle is. A product transfer matches a kit by this name on the target install.
 * @property string     $note     Note — A remark for the people maintaining the kit.
 * @property int|string $ordering Ordering — Sort position in the kits list.
 *
 * Not part of this object - these property types assemble no value of their own:
 *   - items (childentries)
 */
class ConfigboxWriteMaterialsKit extends stdClass {}
