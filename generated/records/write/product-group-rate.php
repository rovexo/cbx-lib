<?php
/**
 * GENERATED FILE - DO NOT EDIT.
 *
 * Source:     Rovexo\CbxCore\Pricing\Models\ProductGroupRatesModel::getPropertyDefinitions()
 * Table:      #__cbx_product_group_rate
 * Regenerate: php cli/joomla.php configbox:generate-types
 *
 * Hand edits are lost on the next run. Logic that belongs to this entity belongs in
 * Rovexo\CbxCore\Pricing\Models\ProductGroupRatesModel, not here.
 */
defined('CB_VALID_ENTRY') or die();

/**
 * WRITE shape of one #__cbx_product_group_rate record - the storage-data object
 * Rovexo\CbxCore\Pricing\Models\ProductGroupRatesModel::getDataFromRequest() assembles and prepareForStorage(),
 * validateData() and store() consume. The read-side twin is ConfigboxRecordProductGroupRate.
 *
 * Nothing hydrates into this class - the pipeline builds plain objects. It exists so code
 * that builds or hands around storage data can say what it is, and it holds shape only.
 * Values arrive as strings from a form post and as real ints and floats from the entity
 * API; validateData() accepts both, which is what the type unions state.
 *
 * @property float|string    $commission_percent Commission — The commission sales partners of this customer group earn on this product, as a percentage. Empty = no override.
 * @property string          $created_at         Created at — When the record was created (UTC).
 * @property int|string|null $group_id           Customer group — The customer group these percentages are for - the group of the sales partner's company, not of the customer it sells to. One row per product and group.
 * @property int|string      $id                 Identifies the record on an update; empty or absent on a create.
 * @property float|string    $overage_percent    Overage share — The share of the overage sales partners of this customer group keep on this product, as a percentage. Empty = no override.
 * @property int|string|null $product_id         Product — The product these percentages are for.
 * @property string          $updated_at         Updated at — When the record was last changed (UTC).
 */
class ConfigboxWriteProductGroupRate extends stdClass {}
