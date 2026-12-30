<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Catalog\Models\ListsModel::getPropertyDefinitions()
 * Table:      #__cbx_lists
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Catalog\Models\ListsModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__cbx_lists record, as returned by
 * Rovexo\CbxCore\Catalog\Models\ListsModel::getRecord() and ::getRecords().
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
 * @property ?string $description                       Description — Rich text rendered above the products. Accepts HTML. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB]
 * @property string  $description_de_DE                 derived; de-DE text of `description`
 * @property string  $description_en_GB                 derived; en-GB text of `description`
 * @property ?int    $featured_product_id               Featured product — The product shown large above the cards of the unfiltered list. Null for none. Shown only while the product is published and assigned to this list. [int unsigned NULL; references product]
 * @property ?string $featured_product_id_display_value derived; display value of the referenced record, NULL when unset
 * @property int     $id                                ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property ?string $label                             URL segment — The list's slug in its storefront address. Generated from the title when left empty. A word that is taken (by another list, a product or a page of the shop) gets a number behind it; the returned record has the final one. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; only where CBX shows the products (not in Magento)]
 * @property string  $label_de_DE                       derived; de-DE text of `label`
 * @property string  $label_en_GB                       derived; en-GB text of `label`
 * @property ?string $layoutname                        Template — If you created special templates for product overviews you can choose it here. [varchar(100) NULL]
 * @property int     $ordering                          Ordering — The list's place among the product lists. The category chips of a product list follow it where the store setting `product_list_chip_order` is `ordering`. [int NOT NULL]
 * @property string  $product_sorting                   Product order — How products are ordered on the list page. `manual` uses the order set by the assignment records; the other values sort by the named field. [varchar(50) NOT NULL; logical: enum]
 * @property string  $published                         Active — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront. [varchar(1) NOT NULL; logical: boolean]
 * @property string  $title                             Title — The product list's name, shown as the heading of its storefront page. [derived, not a column of this table; form-required; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB]
 * @property string  $title_de_DE                       derived; de-DE text of `title`
 * @property string  $title_en_GB                       derived; en-GB text of `title`
 * @property ?string $tracking_category                 Tracking category — Category path for products without one of their own. [varchar(500) NULL]
 * @property ?string $tracking_list_id                  Tracking ID — `item_list_id` in GA4. Generated from the title when empty. [varchar(50) NULL]
 * @property ?string $tracking_list_name                Tracking name — `item_list_name` in GA4. [varchar(100) NULL]
 */
class ConfigboxRecordProductList extends stdClass {}
