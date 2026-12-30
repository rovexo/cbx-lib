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
 * Shape of one #__cbx_xref_list_product record, as returned by
 * Rovexo\CbxCore\Catalog\Models\ProductListAssignmentsModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/product-list-assignment.json.
 *
 * @property int     $id                       ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property int     $list_id                  Product list — The list the product appears on. [int unsigned NOT NULL; form-required; references product-list]
 * @property ?string $list_id_display_value    derived; display value of the referenced record, NULL when unset
 * @property int     $ordering                 Ordering — Sort position among sibling records. Lower sorts first. Managed by the reordering endpoint rather than set by hand. [int NOT NULL]
 * @property int     $product_id               Product — The product being placed on the list. [int unsigned NOT NULL; form-required; references product]
 * @property ?string $product_id_display_value derived; display value of the referenced record, NULL when unset
 */
class ConfigboxRecordProductListAssignment extends stdClass {}
