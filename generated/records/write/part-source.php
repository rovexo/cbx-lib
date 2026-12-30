<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Catalog\Models\PartSourcesModel::getPropertyDefinitions()
 * Table:      #__cbx_part_sources
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Catalog\Models\PartSourcesModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_part_sources record - the storage-data object
 * Rovexo\CbxCore\Catalog\Models\PartSourcesModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordPartSource.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property int|string  $id                Identifies the record on an update; empty or absent on a create.
 * @property bool|string $is_active         Active — Whether the scheduled sync includes this source.
 * @property string      $last_sync_at      Last sync at — When the last sync finished, whatever its outcome.
 * @property string      $last_sync_message Last sync message — What the last run reported - the counts, or the error.
 * @property string      $last_sync_status  Last sync status — `ok`, `failed`, or empty before the first run.
 * @property int|string  $ordering          Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand.
 * @property string      $source_key        Adapter key — The adapter that reads this source: `csv`, `rest`, `push` (filled from outside through POST /materials/parts), or a customization-added key. The adapter's own settings are posted as `ssetting_<adapter>_<field>`.
 * @property string      $title             Title — How the source is named in the admin, e.g. "Business Central, live".
 *
 * Not part of this object - these property types assemble no value of their own:
 *   - runs (childentries)
 *   - settings (partsourcesettings)
 */
class ConfigboxWritePartSource extends stdClass {}
