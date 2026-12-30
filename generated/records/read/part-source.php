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
 * Shape of one #__cbx_part_sources record, as returned by
 * Rovexo\CbxCore\Catalog\Models\PartSourcesModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/part-source.json.
 *
 * @property int     $id                ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property string  $is_active         Active — Whether the scheduled sync includes this source. [varchar(1) NOT NULL; logical: boolean]
 * @property ?string $last_sync_at      Last sync at — When the last sync finished, whatever its outcome. [datetime NULL]
 * @property string  $last_sync_message Last sync message — What the last run reported - the counts, or the error. [varchar(500) NOT NULL]
 * @property string  $last_sync_status  Last sync status — `ok`, `failed`, or empty before the first run. [varchar(20) NOT NULL]
 * @property int     $ordering          Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int NOT NULL]
 * @property ?string $settings          Settings — The adapter's settings blob. Write-only: post the adapter's fields as `ssetting_<adapter>_<field>` instead of this. [mediumtext NULL; sensitive - on this server-side record, but stripped from every API read]
 * @property string  $source_key        Adapter key — The adapter that reads this source: `csv`, `rest`, `push` (filled from outside through POST /materials/parts), or a customization-added key. The adapter's own settings are posted as `ssetting_<adapter>_<field>`. [varchar(60) NOT NULL; form-required; logical: enum]
 * @property string  $title             Title — How the source is named in the admin, e.g. "Business Central, live". [varchar(200) NOT NULL; form-required]
 */
class ConfigboxRecordPartSource extends stdClass {}
