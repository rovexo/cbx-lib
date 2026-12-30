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
 * WRITE shape of one #__cbx_lists record - the storage-data object
 * Rovexo\CbxCore\Catalog\Models\ListsModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordProductList.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property string|null     $description_de_DE   de-DE text of `description`; NULL when the request did not carry it
 * @property string|null     $description_en_GB   en-GB text of `description`; NULL when the request did not carry it
 * @property int|string|null $featured_product_id Featured product — The product shown large above the cards of the unfiltered list. Null for none. Shown only while the product is published and assigned to this list.
 * @property int|string      $id                  Identifies the record on an update; empty or absent on a create.
 * @property string|null     $label_de_DE         de-DE text of `label`; NULL when the request did not carry it
 * @property string|null     $label_en_GB         en-GB text of `label`; NULL when the request did not carry it
 * @property string          $layoutname          Template — If you created special templates for product overviews you can choose it here.
 * @property int|string      $ordering            Ordering — The list's place among the product lists. The category chips of a product list follow it where the store setting `product_list_chip_order` is `ordering`.
 * @property string          $product_sorting     Product order — How products are ordered on the list page. `manual` uses the order set by the assignment records; the other values sort by the named field.
 * @property bool|string     $published           Active — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront.
 * @property string|null     $title_de_DE         de-DE text of `title`; NULL when the request did not carry it
 * @property string|null     $title_en_GB         en-GB text of `title`; NULL when the request did not carry it
 * @property string          $tracking_category   Tracking category — Category path for products without one of their own.
 * @property string          $tracking_list_id    Tracking ID — `item_list_id` in GA4. Generated from the title when empty.
 * @property string          $tracking_list_name  Tracking name — `item_list_name` in GA4.
 *
 * Not part of this object - these property types assemble no value of their own:
 *   - product_assignments (childentries)
 */
class ConfigboxWriteProductList extends stdClass {}
