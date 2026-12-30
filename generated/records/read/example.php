<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Catalog\Models\ExamplesModel::getPropertyDefinitions()
 * Table:      #__cbx_examples
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Catalog\Models\ExamplesModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__cbx_examples record, as returned by
 * Rovexo\CbxCore\Catalog\Models\ExamplesModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/example.json.
 *
 * @property ?string $description              Description — Explanatory text shown with the example. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB]
 * @property string  $description_de_DE        derived; de-DE text of `description`
 * @property string  $description_en_GB        derived; en-GB text of `description`
 * @property int     $id                       ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property int     $ordering                 Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int unsigned NOT NULL]
 * @property ?int    $product_id               Product — The product this example configuration belongs to. [int unsigned NULL; form-required; references product]
 * @property ?string $product_id_display_value derived; display value of the referenced record, NULL when unset
 * @property string  $published                Active — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront. [varchar(1) NOT NULL; logical: boolean]
 * @property string  $title                    Title — Name of the example, shown to customers as a starting point. [derived, not a column of this table; form-required; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB]
 * @property string  $title_de_DE              derived; de-DE text of `title`
 * @property string  $title_en_GB              derived; en-GB text of `title`
 */
class ConfigboxRecordExample extends stdClass {}
