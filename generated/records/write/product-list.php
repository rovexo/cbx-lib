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
 * WRITE shape of one #__configbox_lists record - the storage-data object
 * ConfigboxModelLists::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordProductList.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property string|null $description_de_DE de-DE text of `description`; NULL when the request did not carry it
 * @property string|null $description_en_US en-US text of `description`; NULL when the request did not carry it
 * @property int|string  $id                Identifies the record on an update; empty or absent on a create.
 * @property string      $layoutname        Template — If you created special templates for product overviews you can choose it here.
 * @property string      $product_sorting   Product order — How products are ordered on the list page. `manual` uses the order set by the assignment records; the other values sort by the named field.
 * @property bool|string $published         Active — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront.
 * @property string|null $title_de_DE       de-DE text of `title`; NULL when the request did not carry it
 * @property string|null $title_en_US       en-US text of `title`; NULL when the request did not carry it
 *
 * Not part of this object - these property types assemble no value of their own:
 *   - product_assignments (childentries)
 */
class ConfigboxWriteProductList extends stdClass {}
