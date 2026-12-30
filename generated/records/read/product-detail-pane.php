<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Catalog\Models\ProductDetailPanesModel::getPropertyDefinitions()
 * Table:      #__cbx_product_detail_panes
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Catalog\Models\ProductDetailPanesModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__cbx_product_detail_panes record, as returned by
 * Rovexo\CbxCore\Catalog\Models\ProductDetailPanesModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/product-detail-pane.json.
 *
 * @property ?string $content                    Content — Rich text shown in the pane. Accepts HTML. [derived, not a column of this table; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB]
 * @property string  $content_de_DE              derived; de-DE text of `content`
 * @property string  $content_en_GB              derived; en-GB text of `content`
 * @property string  $css_classes                CSS classes — Space-separated classes added to the pane's wrapper element. Presentation only. [varchar(255) NOT NULL]
 * @property string  $heading                    Heading — The pane's title, shown as its tab or accordion label. [derived, not a column of this table; form-required; translatable; records also carry one <name>_<languageTag> key per active language, e.g. title_en_GB]
 * @property string  $heading_de_DE              derived; de-DE text of `heading`
 * @property string  $heading_en_GB              derived; en-GB text of `heading`
 * @property string  $heading_icon_filename      Heading Icon — The symbol is decorative and will be displayed next to the heading. [varchar(255) NOT NULL]
 * @property string  $heading_icon_filename_href derived; URL of `heading_icon_filename`, '' when unset
 * @property string  $heading_icon_filename_path derived; filesystem path of `heading_icon_filename`, '' when unset
 * @property int     $id                         ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property int     $ordering                   Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int NOT NULL]
 * @property ?int    $product_id                 Product — The product whose detail page this pane appears on. [int unsigned NULL; form-required; references product]
 * @property ?string $product_id_display_value   derived; display value of the referenced record, NULL when unset
 * @property ?string $product_published          derived; selected by the `product_id` property, uncast, NULL when its join finds nothing
 * @property ?string $product_title              derived; selected by the `product_id` property, uncast, NULL when its join finds nothing
 */
class ConfigboxRecordProductDetailPane extends stdClass {}
