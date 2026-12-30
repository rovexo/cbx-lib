<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Customer\Models\SalesPartnerProductsModel::getPropertyDefinitions()
 * Table:      #__cbx_sales_partner_product
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Customer\Models\SalesPartnerProductsModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * Shape of one #__cbx_sales_partner_product record, as returned by
 * Rovexo\CbxCore\Customer\Models\SalesPartnerProductsModel::getRecord() and ::getRecords().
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
 * receives is generated/schemas/read/sales-partner-product.json.
 *
 * @property ?float  $commission_percent             Commission — This partner's commission on this product, as a percentage. Empty = no override. [decimal(5,2) NULL]
 * @property ?string $created_at                     Created at — When the record was created (UTC). [datetime NULL]
 * @property int     $id                             ID — Primary key. Assigned on create; send it only in the URL of a read, update or delete. [int unsigned NOT NULL]
 * @property ?float  $overage_percent                Overage share — This partner's share of the overage on this product, as a percentage. Empty = no override. [decimal(5,2) NULL]
 * @property ?int    $product_id                     Product — The product these percentages are for. One row per partner and product. [int unsigned NULL; form-required; references product]
 * @property ?string $product_id_display_value       derived; display value of the referenced record, NULL when unset
 * @property ?int    $sales_partner_id               Sales partner — The sales partner these percentages are for. [int unsigned NULL; form-required; references company]
 * @property ?string $sales_partner_id_display_value derived; display value of the referenced record, NULL when unset
 * @property ?string $updated_at                     Updated at — When the record was last changed (UTC). [datetime NULL]
 */
class ConfigboxRecordSalesPartnerProduct extends stdClass {}
