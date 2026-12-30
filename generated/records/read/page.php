<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Catalog\Models\PagesModel::getPropertyDefinitions()
 * Table:      #__cbx_pages
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Catalog\Models\PagesModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__cbx_pages record, as returned by
 * Rovexo\CbxCore\Catalog\Models\PagesModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/page.json.
 *
 * @property string  $css_classes                                           CSS classes — Space-separated classes added to the page's wrapper element in the storefront. Presentation only. [varchar(255) NOT NULL]
 * @property ?string $description                                           Intro content — Rich text rendered above the page's questions. Accepts HTML. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB]
 * @property string  $description_de_DE                                     derived; de-DE text of `description`
 * @property string  $description_en_GB                                     derived; en-GB text of `description`
 * @property int     $id                                                    ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property ?string $label                                                 URL segment — The page's slug in configurator URLs. Generated from the title when left empty; must be unique within the product. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB; only where CBX shows the products (not in Magento)]
 * @property string  $label_de_DE                                           derived; de-DE text of `label`
 * @property string  $label_en_GB                                           derived; en-GB text of `label`
 * @property ?string $layoutname                                            Template — If you have custom templates for configurator pages set you can choose one here to display the page in a custom design. [varchar(100) NULL]
 * @property int     $ordering                                              Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int NOT NULL]
 * @property int     $product_id                                            Product — The product this page belongs to. Pages are the configurator's steps, in `ordering` sequence. [int unsigned NOT NULL; form-required; references product]
 * @property ?string $product_id_display_value                              derived; display value of the referenced record, NULL when unset
 * @property ?string $joinedby_product_id_to_products_use_recurring_pricing derived; selected by the `product_id` property, uncast, NULL when its join finds nothing
 * @property ?string $product_published                                     derived; selected by the `product_id` property, uncast, NULL when its join finds nothing
 * @property ?string $product_title                                         derived; selected by the `product_id` property, uncast, NULL when its join finds nothing
 * @property ?string $visualization_type                                    derived; selected by the `product_id` property, uncast, NULL when its join finds nothing
 * @property string  $published                                             Should the page be displayed? — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront. [varchar(1) NOT NULL; logical: boolean]
 * @property string  $title                                                 Title — The page heading, and its label in the configurator's step navigation. [derived, not a column of this table; form-required; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB]
 * @property string  $title_de_DE                                           derived; de-DE text of `title`
 * @property string  $title_en_GB                                           derived; en-GB text of `title`
 */
class ConfigboxRecordPage extends stdClass {}
