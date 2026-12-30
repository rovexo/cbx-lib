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
 * Shape of one #__cbx_bom_reference_configs record, as returned by
 * Rovexo\CbxCore\Catalog\Models\BomReferenceConfigsModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/materials-reference.json.
 *
 * @property ?string $expected                 Expected result — The accepted purchasing list and problems: `{"parts": [{"partNumber", "unit", "quantity"}], "problems": []}`. Empty on create means the first run adopts its own result as the baseline. [text NULL]
 * @property int     $id                       ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property ?string $last_diff                Last difference — Read-only. `{"actual": {...}, "added": [], "removed": [], "changed": [], "problems": []}` from the last run. [text NULL]
 * @property string  $last_result              Last result — Read-only. `pass`, `differs`, `error`, `stale`, or empty before the first run. [varchar(20) NOT NULL; logical: enum]
 * @property ?string $last_run_at              Last run at — Read-only. When the reference last ran. [datetime NULL]
 * @property int     $ordering                 Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int NOT NULL]
 * @property ?int    $product_id               Product — The product whose materials list this reference checks. [int unsigned NULL; form-required; references product]
 * @property ?string $product_id_display_value derived; display value of the referenced record, NULL when unset
 * @property ?string $product_title            derived; selected by the `product_id` property, uncast, NULL when its join finds nothing
 * @property ?string $selections               Selections — The configuration, as an object of question id => selection (an answer id for a question with answers, the entered value otherwise). [text NULL; form-required]
 * @property string  $title                    Title — What this configuration stands for, in the admin's words. [varchar(255) NOT NULL; form-required]
 */
class ConfigboxRecordMaterialsReference extends stdClass {}
