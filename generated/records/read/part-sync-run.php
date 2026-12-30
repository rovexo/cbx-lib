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
 * Shape of one #__cbx_part_sync_log record, as returned by
 * Rovexo\CbxCore\Catalog\Models\PartSyncRunsModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/part-sync-run.json.
 *
 * @property int     $adopted_count           Adopted — How many parts the run adopted. [int NOT NULL]
 * @property int     $created_count           Created — How many parts the run created. [int NOT NULL]
 * @property ?string $finished_at             Finished at — When the run finished, empty while it runs. [datetime NULL]
 * @property int     $id                      ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property ?string $message                 Message — The counts of a finished run, or the error of a failed one. [text NOT NULL]
 * @property string  $mode                    Mode — `full` (the whole catalogue, and what was not seen goes obsolete) or `incremental` (what changed since the last successful run). [varchar(20) NOT NULL; logical: enum]
 * @property int     $obsoleted_count         Obsoleted — How many parts the run obsoleted. [int NOT NULL]
 * @property int     $seen_count              Seen — How many parts the run seen. [int NOT NULL]
 * @property ?int    $source_id               Part source — The source this run imported from. [int unsigned NULL; form-required; references part-source]
 * @property ?string $source_id_display_value derived; display value of the referenced record, NULL when unset
 * @property ?string $started_at              Started at — When the run started. [datetime NULL]
 * @property string  $status                  Status — `running`, `ok` or `failed`. [varchar(20) NOT NULL; logical: enum]
 * @property int     $updated_count           Updated — How many parts the run updated. [int NOT NULL]
 */
class ConfigboxRecordPartSyncRun extends stdClass {}
