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
 * Shape of one #__cbx_bom_changes record, as returned by
 * Rovexo\CbxCore\Catalog\Models\BomChangesModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/materials-change.json.
 *
 * @property string  $action                   Action — `create`, `update` or `delete`. [varchar(10) NOT NULL]
 * @property ?string $changed_at               Changed at — When the change was saved. [datetime NULL]
 * @property int     $id                       ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property ?int    $product_id               Product — The product whose materials list changed. [int unsigned NULL; form-required; references product]
 * @property ?string $product_id_display_value derived; display value of the referenced record, NULL when unset
 * @property ?string $product_title            derived; selected by the `product_id` property, uncast, NULL when its join finds nothing
 * @property int     $record_id                Record id — The changed record's id. Still recorded after the record is gone. [int NOT NULL]
 * @property string  $record_type              Record type — `row`, `group`, `reference` or `product` (a change to the list's status or the product's configuration code). [varchar(30) NOT NULL]
 * @property int     $revision                 Revision — The product's materials-list revision after this change. [int NOT NULL]
 * @property string  $summary                  Summary — One line saying what changed, in the admin's words. [varchar(500) NOT NULL]
 * @property ?int    $user_id                  User id — The platform user who saved the change, or empty for a change made by the system. [int NULL]
 */
class ConfigboxRecordMaterialsChange extends stdClass {}
