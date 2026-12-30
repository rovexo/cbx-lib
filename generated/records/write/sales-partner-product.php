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
 * WRITE shape of one #__cbx_sales_partner_product record - the storage-data object
 * Rovexo\CbxCore\Customer\Models\SalesPartnerProductsModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordSalesPartnerProduct.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property float|string    $commission_percent Commission — This partner's commission on this product, as a percentage. Empty = no override.
 * @property string          $created_at         Created at — When the record was created (UTC).
 * @property int|string      $id                 Identifies the record on an update; empty or absent on a create.
 * @property float|string    $overage_percent    Overage share — This partner's share of the overage on this product, as a percentage. Empty = no override.
 * @property int|string|null $product_id         Product — The product these percentages are for. One row per partner and product.
 * @property int|string|null $sales_partner_id   Sales partner — The sales partner these percentages are for.
 * @property string          $updated_at         Updated at — When the record was last changed (UTC).
 */
class ConfigboxWriteSalesPartnerProduct extends stdClass {}
