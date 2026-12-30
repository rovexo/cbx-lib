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
 * Shape of one #__cbx_bom_parts record, as returned by
 * Rovexo\CbxCore\Catalog\Models\PartsModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/part.json.
 *
 * @property ?string $created_at              Created at — When the part was first recorded. [datetime NULL]
 * @property ?string $description             Description — Longer text about the part, for the people reading a materials list. [text NOT NULL]
 * @property ?string $external_id             External id — The source system's own key for this part. Set by the import; empty for hand-made parts. [varchar(190) NULL]
 * @property int     $id                      ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property ?float  $last_sync_run_id        Last import run — The id of the import run that last delivered this part (see part-sync-run). Set by the import, empty for a hand-made part. A complete full run marks every part it did not deliver obsolete, using this id. [decimal(20,4) NULL]
 * @property ?string $last_synced_at          Last synced at — When an import last confirmed this part. Empty for hand-made parts. [datetime NULL]
 * @property ?float  $pack_size               Pack size — Units per pack, for rows that round up to whole packs. Empty when the part is not packed. [decimal(20,4) NULL]
 * @property string  $part_number             Part number — The ERP's article number. Unique across the catalogue, and what product packages and imports match a part by. A string - leading zeros are kept. [varchar(100) NOT NULL; form-required]
 * @property string  $revision                Revision — The part's revision or version as the ERP tracks it, if it does. Frozen onto order lines. [varchar(40) NOT NULL]
 * @property ?int    $source_id               Part source — The import this part came from, or empty for a part made by hand. [int unsigned NULL; references part-source]
 * @property ?string $source_id_display_value derived; display value of the referenced record, NULL when unset
 * @property string  $status                  Status — `active`, `provisional` (created by hand, adopted by the next import that delivers the same part number) or `obsolete` (no longer in its source; kept because rows may point at it). [varchar(20) NOT NULL; form-required; logical: enum]
 * @property string  $title                   Title — The part's description as the ERP has it. A plain string, not translatable. [varchar(255) NOT NULL; form-required]
 * @property string  $unit                    Unit of measure — The unit quantities of this part are counted in, as the ERP names it: pc, m, m2, kg, l. Free text. [varchar(20) NOT NULL; form-required]
 * @property ?float  $unit_cost               Cost per unit — Purchase cost of one unit in the base currency, for the cost roll-up. Optional; many shops leave it empty. [decimal(20,4) NULL]
 * @property ?string $updated_at              Updated at — When the part was last changed, by hand or by an import. [datetime NULL]
 * @property ?float  $weight                  Weight per unit — Weight of one unit in the store's weight unit, for the weight roll-up of a materials list. Empty when unknown. [decimal(20,4) NULL]
 */
class ConfigboxRecordPart extends stdClass {}
