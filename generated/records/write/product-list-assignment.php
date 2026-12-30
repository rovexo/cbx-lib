<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Catalog\Models\ProductListAssignmentsModel::getPropertyDefinitions()
 * Table:      #__cbx_xref_list_product
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Catalog\Models\ProductListAssignmentsModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_xref_list_product record - the storage-data object
 * Rovexo\CbxCore\Catalog\Models\ProductListAssignmentsModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordProductListAssignment.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property int|string      $id         Identifies the record on an update; empty or absent on a create.
 * @property int|string|null $list_id    Product list — The list the product appears on.
 * @property int|string      $ordering   Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand.
 * @property int|string|null $product_id Product — The product being placed on the list.
 */
class ConfigboxWriteProductListAssignment extends stdClass {}
