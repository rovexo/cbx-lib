<?php

declare(strict_types=1);

namespace Rovexo\CbxCore\Sales\Models;

use ConfigboxCommerceHelper;
use ConfigboxCommerceTouch;
use ConfigboxRecordOrderLineConfig;
use ConfigboxWriteOrderLineConfig;
use Rovexo\CbxCore\Framework\Compat\LegacyName;
use Rovexo\CbxCore\Framework\Mvc\Model as KenedoModel;
use Rovexo\CbxCore\Sales\Models\OrderLineConfigModel as ConfigboxModelOrderLineConfig;
use Rovexo\CbxCore\Sales\Models\QuoteLineConfigModel as ConfigboxModelQuoteLineConfig;
use stdClass;

/**
 * ConfigboxModelOrderLineConfig — one answered question on an order line (cbx_order_line_config).
 *
 * Identical shape to cbx_quote_line_config (reused from ConfigboxModelQuoteLineConfig::configProps()); only
 * the parent line model differs (cbx_order_line).
  * @method ConfigboxRecordOrderLineConfig|null getRecord($id, $languageTag = '')
 * @method ($countOnly is true ? int : ConfigboxRecordOrderLineConfig[]) getRecords($filters = [], $pagination = [], $sortSpecs = [], $languageTag = '', $countOnly = false)
 * @method ConfigboxWriteOrderLineConfig getDataFromRequest()
 */
#[LegacyName('ConfigboxModelOrderLineConfig')]
class OrderLineConfigModel extends KenedoModel
{
    /** The short name: in addresses, permissions, template folders. It does not change with the name of the class. */
    public const SLUG = 'orderlineconfig';

    /**
     * @return string
     */
    /**
     * Read-only as an entity: a Commerce document changes through its services - raised, priced,
     * accepted, converted, paid - never by writing its storage rows. The commerce resource
     * (/cbx-api/v1/commerce/orders) offers the writes and actions that exist.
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
        return 'commerce/orders';
    }

    public function getEntityName()
    {
        return 'order-line-config';
    }

    public function getTableName()
    {
        return '#__cbx_order_line_config';
    }

    public function getTableKey()
    {
        return 'id';
    }

    public function getPropertyDefinitions()
    {
        return ConfigboxModelQuoteLineConfig::configProps('ConfigboxModelOrderLine');
    }

    /**
     * @param stdClass $data
     * @return bool
     */
    public function prepareForStorage($data)
    {
        ConfigboxCommerceHelper::stampTimestamps($data);
        return parent::prepareForStorage($data);
    }

    /**
     * What the record belongs to (its line, its quote or order) changed with it.
     * @param int  $id
     * @param bool $wasInsert
     * @return bool
     */
    public function afterStore($id, $wasInsert)
    {
        ConfigboxCommerceTouch::child('#__cbx_order_line_config', $id);
        return true;
    }

    /**
     * Deleting it changes what it belonged to (its line, its quote or order).
     * @param int|int[] $ids
     * @return bool
     */
    public function delete($ids)
    {
        $touch = ConfigboxCommerceTouch::beforeChildDelete('#__cbx_order_line_config', $ids);
        $deleted = parent::delete($ids);
        if ($deleted) {
            $touch();
        }
        return $deleted;
    }

}
