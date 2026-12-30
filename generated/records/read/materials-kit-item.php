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
 * Shape of one #__cbx_bom_kit_items record, as returned by
 * Rovexo\CbxCore\Catalog\Models\BomKitItemsModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/materials-kit-item.json.
 *
 * @property int     $id                    ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property ?int    $kit_id                Kit — The kit this part belongs to. [int unsigned NULL; form-required; references materials-kit]
 * @property ?string $kit_id_display_value  derived; display value of the referenced record, NULL when unset
 * @property ?string $kit_name              derived; selected by the `kit_id` property, uncast, NULL when its join finds nothing
 * @property int     $ordering              Ordering — Sort position within the kit. [int unsigned NOT NULL]
 * @property ?int    $part_id               Part — The part, by its catalogue id. [int unsigned NULL; form-required; references part]
 * @property ?string $part_id_display_value derived; display value of the referenced record, NULL when unset
 * @property ?string $part_number           derived; selected by the `part_id` property, uncast, NULL when its join finds nothing
 * @property ?string $part_status           derived; selected by the `part_id` property, uncast, NULL when its join finds nothing
 * @property ?string $part_title            derived; selected by the `part_id` property, uncast, NULL when its join finds nothing
 * @property ?string $part_unit             derived; selected by the `part_id` property, uncast, NULL when its join finds nothing
 * @property float   $quantity              Quantity per kit — How many of the part one kit holds, in the part's unit. Must be positive. [decimal(20,4) NOT NULL; form-required]
 */
class ConfigboxRecordMaterialsKitItem extends stdClass {}
