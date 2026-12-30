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
 * WRITE shape of one #__cbx_pages record - the storage-data object
 * Rovexo\CbxCore\Catalog\Models\PagesModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordPage.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property string          $css_classes       CSS classes — Space-separated classes added to the page's wrapper element in the storefront. Presentation only.
 * @property string|null     $description_de_DE de-DE text of `description`; NULL when the request did not carry it
 * @property string|null     $description_en_GB en-GB text of `description`; NULL when the request did not carry it
 * @property int|string      $id                Identifies the record on an update; empty or absent on a create.
 * @property string|null     $label_de_DE       de-DE text of `label`; NULL when the request did not carry it
 * @property string|null     $label_en_GB       en-GB text of `label`; NULL when the request did not carry it
 * @property string          $layoutname        Template — If you have custom templates for configurator pages set you can choose one here to display the page in a custom design.
 * @property int|string      $ordering          Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand.
 * @property int|string|null $product_id        Product — The product this page belongs to. Pages are the configurator's steps, in `ordering` sequence.
 * @property bool|string     $published         Should the page be displayed? — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront.
 * @property string|null     $title_de_DE       de-DE text of `title`; NULL when the request did not carry it
 * @property string|null     $title_en_GB       en-GB text of `title`; NULL when the request did not carry it
 */
class ConfigboxWritePage extends stdClass {}
