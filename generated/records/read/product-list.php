<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     ConfigboxModelLists::getPropertyDefinitions()
 * Table:      #__configbox_lists
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * ConfigboxModelLists, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__configbox_lists record, as returned by
 * ConfigboxModelLists::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/product-list.json.
 *
 * @property string  $description       Description — Rich text rendered above the products. Accepts HTML. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB]
 * @property string  $description_de_DE derived; de-DE text of `description`
 * @property string  $description_en_US derived; en-US text of `description`
 * @property int     $id                ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property ?string $layoutname        Template — If you created special templates for product overviews you can choose it here. [varchar(100) NULL]
 * @property string  $product_sorting   Product order — How products are ordered on the list page. `manual` uses the order set by the assignment records; the other values sort by the named field. [varchar(50) NOT NULL; logical: enum]
 * @property string  $published         Active — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront. [varchar(1) NOT NULL; logical: boolean]
 * @property string  $title             Title — The product list's name, shown as the heading of its storefront page. [derived, not a column of this table; form-required; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB]
 * @property string  $title_de_DE       derived; de-DE text of `title`
 * @property string  $title_en_US       derived; en-US text of `title`
 */
class ConfigboxRecordProductList extends stdClass {}
