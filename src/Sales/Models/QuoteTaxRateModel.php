<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Models;

use ConfigboxCommerceTouch;
use ConfigboxRecordQuoteTaxRate;
use ConfigboxWriteQuoteTaxRate;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Sales\Models\OrderTaxRateModel as ConfigboxModelOrderTaxRate;
use Rovexo\CbxCore\Sales\Models\QuoteTaxRateModel as ConfigboxModelQuoteTaxRate;

/**
 * ConfigboxModelQuoteTaxRate — a frozen per-jurisdiction tax rate row applied to a quote (cbx_quote_tax_rate).
 *
 * Identical shape to cbx_order_tax_rate (reused from ConfigboxModelOrderTaxRate::taxRateProps()); only the
 * parent document/line models differ (cbx_quote / cbx_quote_line).
  * @method ConfigboxRecordQuoteTaxRate|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordQuoteTaxRate[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteQuoteTaxRate getDataFromRequest()
 */
#[LegacyName('ConfigboxModelQuoteTaxRate')]
class QuoteTaxRateModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'quotetaxrate';

    /**
     * @return string
     */
    /**
     * Read-only as an entity: a Commerce document changes through its services - raised, priced,
     * accepted, converted, paid - never by writing its storage rows. The commerce resource
     * (/cbx-api/v1/commerce/quotes) offers the writes and actions that exist.
     *
     * @return string[]
     */
    public function getApiOperations()
    {
        return ['list', 'read'];
    }

    /**
     * @return string Where the resource lives, for the refusal of a write
     */
    public function getApiResourcePath()
    {
        return 'commerce/quotes';
    }

    public function getEntityName()
    {
        return 'quote-tax-rate';
    }

    public function getTableName()
    {
        return '#__cbx_quote_tax_rate';
    }

    public function getTableKey()
    {
        return 'id';
    }

    public function getPropertyDefinitions()
    {
        return ConfigboxModelOrderTaxRate::taxRateProps('quote_id', 'ConfigboxModelQuote', 'quote_number', 'ConfigboxModelQuoteLine');
    }

    /**
     * What the record belongs to (its line, its quote or order) changed with it.
     * @param int  $id
     * @param bool $wasInsert
     * @return bool
     */
    public function afterStore($id, $wasInsert)
    {
        ConfigboxCommerceTouch::child('#__cbx_quote_tax_rate', $id);
        return true;
    }

    /**
     * Deleting it changes what it belonged to (its line, its quote or order).
     * @param int|int[] $ids
     * @return bool
     */
    public function delete($ids)
    {
        $touch = ConfigboxCommerceTouch::beforeChildDelete('#__cbx_quote_tax_rate', $ids);
        $deleted = parent::delete($ids);
        if ($deleted) {
            $touch();
        }
        return $deleted;
    }

}
