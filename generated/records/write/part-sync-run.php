<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Catalog\Models\PartSyncRunsModel::getPropertyDefinitions()
 * Table:      #__cbx_part_sync_log
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Catalog\Models\PartSyncRunsModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_part_sync_log record - the storage-data object
 * Rovexo\CbxCore\Catalog\Models\PartSyncRunsModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordPartSyncRun.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property int|string      $adopted_count   Adopted — How many parts the run adopted.
 * @property int|string      $created_count   Created — How many parts the run created.
 * @property string          $finished_at     Finished at — When the run finished, empty while it runs.
 * @property int|string      $id              Identifies the record on an update; empty or absent on a create.
 * @property string          $message         Message — The counts of a finished run, or the error of a failed one.
 * @property string          $mode            Mode — `full` (the whole catalogue, and what was not seen goes obsolete) or `incremental` (what changed since the last successful run).
 * @property int|string      $obsoleted_count Obsoleted — How many parts the run obsoleted.
 * @property int|string      $seen_count      Seen — How many parts the run seen.
 * @property int|string|null $source_id       Part source — The source this run imported from.
 * @property string          $started_at      Started at — When the run started.
 * @property string          $status          Status — `running`, `ok` or `failed`.
 * @property int|string      $updated_count   Updated — How many parts the run updated.
 */
class ConfigboxWritePartSyncRun extends stdClass {}
