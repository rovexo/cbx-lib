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
 * WRITE shape of one #__cbx_examples record - the storage-data object
 * Rovexo\CbxCore\Catalog\Models\ExamplesModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordExample.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property string|null     $description_de_DE de-DE text of `description`; NULL when the request did not carry it
 * @property string|null     $description_en_GB en-GB text of `description`; NULL when the request did not carry it
 * @property int|string      $id                Identifies the record on an update; empty or absent on a create.
 * @property int|string      $ordering          Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand.
 * @property int|string|null $product_id        Product — The product this example configuration belongs to.
 * @property bool|string     $published         Active — Whether this record is live. Unpublished records stay readable through the API but are hidden from the storefront.
 * @property string|null     $title_de_DE       de-DE text of `title`; NULL when the request did not carry it
 * @property string|null     $title_en_GB       en-GB text of `title`; NULL when the request did not carry it
 */
class ConfigboxWriteExample extends stdClass {}
