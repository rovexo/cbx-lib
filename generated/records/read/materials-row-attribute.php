<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Catalog\Models\BomItemAttributesModel::getPropertyDefinitions()
 * Table:      #__cbx_bom_item_attributes
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Catalog\Models\BomItemAttributesModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__cbx_bom_item_attributes record, as returned by
 * Rovexo\CbxCore\Catalog\Models\BomItemAttributesModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/materials-row-attribute.json.
 *
 * @property ?int    $bom_item_id                  Materials row — The row this attribute belongs to. [int unsigned NULL; form-required; references materials-row]
 * @property ?string $bom_item_id_display_value    derived; display value of the referenced record, NULL when unset
 * @property ?int    $calculation_id               Calculation — The calculation evaluated, for source `calculation`. [int unsigned NULL; references calculation; applies when source in [calculation]]
 * @property ?string $calculation_id_display_value derived; display value of the referenced record, NULL when unset
 * @property int     $id                           ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property string  $name                         Name — The attribute key as production or the ERP sees it. [varchar(60) NOT NULL; form-required]
 * @property int     $ordering                     Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int NOT NULL]
 * @property ?int    $question_id                  Question — The question read, for sources `answer_code` and `entry`. [int unsigned NULL; references question; applies when source in [answer_code, entry]]
 * @property ?string $question_id_display_value    derived; display value of the referenced record, NULL when unset
 * @property string  $source                       Source — `text`, `answer_code`, `entry` or `calculation`. [varchar(20) NOT NULL; form-required; logical: enum]
 * @property string  $value                        Fixed value — The value, for source `text`. [varchar(255) NOT NULL; applies when source in [text]]
 */
class ConfigboxRecordMaterialsRowAttribute extends stdClass {}
