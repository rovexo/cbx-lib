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
 * WRITE shape of one #__cbx_product_detail_panes record - the storage-data object
 * Rovexo\CbxCore\Catalog\Models\ProductDetailPanesModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordProductDetailPane.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property string|null     $content_de_DE         de-DE text of `content`; NULL when the request did not carry it
 * @property string|null     $content_en_GB         en-GB text of `content`; NULL when the request did not carry it
 * @property string          $css_classes           CSS classes — Space-separated classes added to the pane's wrapper element. Presentation only.
 * @property string|null     $heading_de_DE         de-DE text of `heading`; NULL when the request did not carry it
 * @property string|null     $heading_en_GB         en-GB text of `heading`; NULL when the request did not carry it
 * @property string          $heading_icon_filename Heading Icon — The symbol is decorative and will be displayed next to the heading. Server-set: replaced with the stored filename, or with the uploaded file's name on save.
 * @property int|string      $id                    Identifies the record on an update; empty or absent on a create.
 * @property int|string      $ordering              Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand.
 * @property int|string|null $product_id            Product — The product whose detail page this pane appears on.
 */
class ConfigboxWriteProductDetailPane extends stdClass {}
